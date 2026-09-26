<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Illuminate\Database\Eloquent\Casts\Attribute;

/** A tenant whose display name is an Eloquent accessor — a protected method. */
class AccessorNamedTenant extends Tenant
{
    protected function displayName(): Attribute
    {
        return Attribute::make(get: fn (): string => 'Anzeige '.$this->getAttribute('name'));
    }
}
