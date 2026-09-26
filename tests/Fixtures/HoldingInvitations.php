<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Illuminate\Mail\Mailable;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\Support\TenantInvitations;

/**
 * An application that holds invitations back: nothing goes out on invite, a
 * resend goes out, and the mail is its own.
 */
class HoldingInvitations extends TenantInvitations
{
    /** @var array<int, bool> */
    public array $prepared = [];

    protected function preparing(TenantInvitation $invitation, bool $resending): void
    {
        $this->prepared[] = $resending;
        $invitation->forceFill(['receives_digest' => $resending]);
    }

    protected function shouldSend(TenantInvitation $invitation, bool $resending): bool
    {
        return $resending;
    }

    protected function mailFor(TenantInvitation $invitation): Mailable
    {
        return new BrandedInvitationMail($invitation);
    }
}
