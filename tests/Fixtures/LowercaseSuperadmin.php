<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

/** The super admin check, spelled isSuperadmin(). */
class LowercaseSuperadmin extends User
{
    public function isSuperadmin(): bool
    {
        return true;
    }
}
