<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Mmoollllee\FilamentTenantAccess\Concerns\HasTenantMembers;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantOwner;

class Tenant extends Model implements TenantOwner
{
    use HasTenantMembers;

    protected $table = 'tenants';

    protected $guarded = [];
}
