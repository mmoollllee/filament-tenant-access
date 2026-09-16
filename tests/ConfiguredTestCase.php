<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests;

use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\BrandedInvitationMail;

/**
 * Booted the way an application with its own conventions would configure the
 * package: an existing accept path kept alive, relative signatures, no owner
 * column, a branded mail.
 */
abstract class ConfiguredTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('tenant-access.owner_column', null);
        $app['config']->set('tenant-access.invitations.path', 'invitations/{token}');
        $app['config']->set('tenant-access.invitations.middleware', ['web', 'signed:relative', 'throttle:30,1']);
        $app['config']->set('tenant-access.invitations.mailable', BrandedInvitationMail::class);
    }
}
