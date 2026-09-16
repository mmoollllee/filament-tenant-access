<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Mmoollllee\FilamentTenantAccess\Concerns\BelongsToTenants;

/**
 * What the package needs from a user model. Satisfied in full by
 * {@see BelongsToTenants}.
 *
 * `isSuperAdmin()` is deliberately absent: an application without super
 * administrators should not be forced to invent one, and every place the
 * package consults it does so through `method_exists()`.
 *
 * @property-read Model|null $currentTenant
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Model> $ownedTenants
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Model> $tenants
 */
interface TenantMember
{
    public function currentTenant(): BelongsTo;

    public function ownedTenants(): HasMany;

    public function tenants(): BelongsToMany;

    /** @return Collection<int, Model> */
    public function allTenants(): Collection;

    public function hasAnyTenants(): bool;

    public function firstAccessibleTenant(): ?Model;

    public function switchTenant(Model $tenant): bool;

    public function isCurrentTenant(?Model $tenant): bool;

    public function ownsTenant(?Model $tenant): bool;

    public function belongsToTenant(?Model $tenant): bool;

    public function tenantRole(?Model $tenant): ?TenantRole;

    public function hasTenantRole(?Model $tenant, TenantRole|string|null $role): bool;

    public function isTenantAdmin(?Model $tenant): bool;

    public function hasTenantPermission(?Model $tenant, string $permission): bool;
}
