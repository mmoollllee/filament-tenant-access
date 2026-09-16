<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Mmoollllee\FilamentTenantAccess\Concerns\BelongsToTenants;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantMember;

class User extends Authenticatable implements TenantMember
{
    use BelongsToTenants;

    protected $table = 'users';

    protected $guarded = [];

    public bool $superAdmin = false;

    public function isSuperAdmin(): bool
    {
        return $this->superAdmin;
    }
}
