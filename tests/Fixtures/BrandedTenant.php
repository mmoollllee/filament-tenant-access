<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

/** A tenant that names itself. */
class BrandedTenant extends Tenant
{
    public function displayName(): string
    {
        return 'Marke '.$this->getAttribute('name');
    }
}
