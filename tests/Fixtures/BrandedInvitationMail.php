<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Illuminate\Mail\Mailables\Content;
use Mmoollllee\FilamentTenantAccess\Mail\TenantInvitationMail;

class BrandedInvitationMail extends TenantInvitationMail
{
    public function content(): Content
    {
        return new Content(htmlString: '<p>Branded: '.e($this->viewData()['acceptUrl']).'</p>');
    }
}
