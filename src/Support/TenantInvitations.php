<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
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
 *
 * Resolved from the container everywhere the package needs it, so an
 * application binds a subclass to change how invitations go out: the
 * {@see preparing()}, {@see shouldSend()} and {@see mailFor()} hooks cover
 * holding a mail back and choosing another one.
 */
class TenantInvitations
{
    /**
     * Invite an address to a tenant, or refresh the invitation it already has.
     *
     * Re-using the row is what the (tenant, email) unique index requires, and
     * it is also the behaviour wanted: someone re-invited after leaving gets a
     * fresh token and expiry rather than a duplicate row in the access list.
     *
     * `$attributes` are further invitation columns — the membership attributes
     * it hands over on acceptance, typically.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function invite(Model $tenant, string $email, TenantRole $role, ?Model $invitedBy = null, array $attributes = []): TenantInvitation
    {
        $invitation = DB::transaction(function () use ($tenant, $email, $role, $invitedBy, $attributes): TenantInvitation {
            /** @var class-string<TenantInvitation> $model */
            $model = TenantAccess::invitationModel();

            $invitation = $model::query()->firstOrNew([
                'tenant_id' => $tenant->getKey(),
                'email' => trim($email),
            ]);

            $invitation->forceFill([
                ...$attributes,
                'role' => $role->key(),
                'token' => $model::generateToken(),
                'expires_at' => $model::defaultExpiry(),
                'accepted_at' => null,
                'invited_by_user_id' => $invitedBy?->getKey(),
            ]);

            $this->preparing($invitation, resending: false);
            $this->store($invitation);

            return $invitation;
        });

        if ($this->shouldSend($invitation, resending: false)) {
            $this->dispatchInvitationMail($invitation);
        }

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

            $this->preparing($invitation, resending: true);
            $this->store($invitation);
        });

        if ($this->shouldSend($invitation, resending: true)) {
            $this->dispatchInvitationMail($invitation);
        }
    }

    /**
     * Last changes before the invitation is stored — inside the transaction,
     * after the package has filled token, expiry and role.
     */
    protected function preparing(TenantInvitation $invitation, bool $resending): void {}

    /**
     * Whether the mail goes out now: unless the invitation is held
     * ({@see TenantInvitation::isHeld()}). An application holding invitations
     * back sends them later through {@see dispatchInvitationMail()}.
     */
    protected function shouldSend(TenantInvitation $invitation, bool $resending): bool
    {
        return ! $invitation->isHeld();
    }

    /** The mail for this invitation: the configured mailable by default. */
    protected function mailFor(TenantInvitation $invitation): Mailable
    {
        $mailable = TenantAccess::mailable();

        return new $mailable($invitation);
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
        $pending = Mail::to($invitation->email);

        if (config('tenant-access.invitations.queue', true)) {
            $pending->send($this->mailFor($invitation));

            return;
        }

        $pending->sendNow($this->mailFor($invitation));
    }
}
