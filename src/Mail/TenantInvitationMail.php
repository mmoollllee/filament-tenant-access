<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The invitation mail. Applications that brand their mails subclass it and
 * override `content()` (and `envelope()` if the subject differs), then point
 * `tenant-access.invitations.mailable` at the subclass.
 */
class TenantInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public TenantInvitation $invitation,
    ) {
        // Queue only AFTER the transaction commits — otherwise a worker can
        // pick the job up before the invitation row (or, on a resend, the new
        // token) is visible, and the link in the mail is already stale. A typed
        // property declaration collides with the Queueable trait, hence the call.
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $envelope = new Envelope(
            subject: TenantAccess::trans('mail.subject', ['name' => $this->tenantName()]),
        );

        $address = config('tenant-access.invitations.from.address');
        $name = config('tenant-access.invitations.from.name');

        if (filled($address)) {
            $envelope->from = new Address((string) $address, (string) ($name ?: $this->tenantName()));
        }

        return $envelope;
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'tenant-access::mail.invitation',
            with: $this->viewData(),
        );
    }

    /**
     * Everything a mail view needs, in one place so a subclass with its own
     * view receives exactly the same variables.
     *
     * @return array<string, mixed>
     */
    protected function viewData(): array
    {
        return [
            'invitation' => $this->invitation,
            'tenant' => $this->invitation->tenant,
            'tenantName' => $this->tenantName(),
            'invitedBy' => $this->invitation->invitedBy,
            'role' => $this->invitation->role(),
            'acceptUrl' => $this->invitation->acceptUrl(),
            'expiresAt' => $this->invitation->expires_at,
        ];
    }

    /** What the recipient is being invited to; an orphaned invitation falls back to the app. */
    protected function tenantName(): string
    {
        $tenant = $this->invitation->tenant;

        return $tenant !== null
            ? TenantAccess::tenantName($tenant)
            : (string) config('app.name');
    }
}
