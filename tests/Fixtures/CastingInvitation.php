<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;

/** The invitation model of an application that casts the role to its enum. */
class CastingInvitation extends TenantInvitation
{
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'role' => TestRole::class,
        ];
    }
}
