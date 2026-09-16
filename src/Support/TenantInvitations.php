<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\TenantAccess;
use RuntimeException;

/**
 * Creates and re-sends invitations.
 *
 * Authorization happens BEFORE the call — the table actions check the policy —
 * so this class only builds the invitation and puts the mail on its way.
 */
class TenantInvitations
{
    /**
     * Invite an address to a tenant, or refresh the invitation it already has.
     *
     * Re-using the row is what the (tenant, email) unique index requires, and
     * it is also the behaviour wanted: someone re-invited after leaving gets a
     * fresh token and expiry rather than a duplicate row in the access list.
     */
    public function invite(Model $tenant, string $email, TenantRole $role, ?Model $invitedBy = null): TenantInvitation
    {
        $invitation = DB::transaction(function () use ($tenant, $email, $role, $invitedBy): TenantInvitation {
            /** @var class-string<TenantInvitation> $model */
            $model = TenantAccess::invitationModel();

            $invitation = $model::query()->firstOrNew([
                'tenant_id' => $tenant->getKey(),
                'email' => trim($email),
            ]);

            $invitation->forceFill([
                'role' => $role->key(),
                'token' => $model::generateToken(),
                'expires_at' => $model::defaultExpiry(),
                'accepted_at' => null,
                'invited_by_user_id' => $invitedBy?->getKey(),
            ]);

            $this->store($invitation);

            return $invitation;
        });

        $this->dispatchInvitationMail($invitation);

        return $invitation;
    }

    /** Fresh token, fresh expiry, same recipient — the "resend" action. */
    public function resend(TenantInvitation $invitation, ?Model $by = null): void
    {
        DB::transaction(function () use ($invitation, $by): void {
            $invitation->forceFill([
                'token' => $invitation::generateToken(),
                'expires_at' => $invitation::defaultExpiry(),
                'accepted_at' => null,
                'invited_by_user_id' => $by?->getKey() ?? $invitation->getAttribute('invited_by_user_id'),
            ]);

            $this->store($invitation);
        });

        $this->dispatchInvitationMail($invitation);
    }

    /**
     * A save a model listener refused returns false instead of throwing, and
     * would otherwise go on to mail a token that is not in the database.
     */
    protected function store(TenantInvitation $invitation): void
    {
        if (! $invitation->save()) {
            throw new RuntimeException('The invitation to '.$invitation->email.' could not be stored.');
        }
    }

    /**
     * Sent once the row is committed, so the link in the mail can never point
     * at a token that is not in the database yet.
     *
     * Queued by default; `tenant-access.invitations.queue => false` sends it
     * right away, for installs without a queue worker — there a queued
     * invitation would simply never leave the server.
     */
    protected function dispatchInvitationMail(TenantInvitation $invitation): void
    {
        $mailable = TenantAccess::mailable();
        $pending = Mail::to($invitation->email);

        if (config('tenant-access.invitations.queue', true)) {
            $pending->send(new $mailable($invitation));

            return;
        }

        $pending->sendNow(new $mailable($invitation));
    }
}
