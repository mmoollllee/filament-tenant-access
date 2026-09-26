<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The user side of a membership. Mirror trait: {@see HasTenantMembers}.
 *
 * Host-model expectations: a `current_tenant_id` column, the owner column on
 * tenants (`tenant-access.owner_column`), and — if the application has super
 * administrators — an `isSuperAdmin(): bool` method, which every ownership
 * check here honours.
 *
 * @mixin Model
 */
trait BelongsToTenants
{
    public function currentTenant(): BelongsTo
    {
        return $this->belongsTo(TenantAccess::tenantModel(), 'current_tenant_id');
    }

    public function ownedTenants(): HasMany
    {
        return $this->hasMany(TenantAccess::tenantModel(), TenantAccess::ownerColumn() ?? 'user_id');
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(TenantAccess::tenantModel(), TenantAccess::pivotTable(), 'user_id', 'tenant_id')
            // Only the role: every membership check loads this relation, so
            // it must not depend on a further column (one a deploy adds, say).
            // The tables load the membership attributes where they show them.
            ->withPivot('role')
            ->withTimestamps()
            ->as('membership');
    }

    /**
     * Owned and joined tenants as one list, which is what a tenant switcher
     * and every "where do I belong" question want.
     *
     * @return Collection<int, Model>
     */
    public function allTenants(): Collection
    {
        $owned = TenantAccess::ownerColumn() !== null ? $this->ownedTenants : collect();

        return $owned
            ->merge($this->tenants)
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    public function hasAnyTenants(): bool
    {
        return $this->allTenants()->isNotEmpty();
    }

    /** Somewhere to land: an owned tenant if there is one, else a membership. */
    public function firstAccessibleTenant(): ?Model
    {
        $owned = TenantAccess::ownerColumn() !== null ? $this->ownedTenants()->first() : null;

        return $owned ?? $this->tenants()->first();
    }

    public function switchTenant(Model $tenant): bool
    {
        if (! $this->belongsToTenant($tenant)) {
            return false;
        }

        $this->forceFill(['current_tenant_id' => $tenant->getKey()])->save();
        $this->setRelation('currentTenant', $tenant);

        return true;
    }

    public function isCurrentTenant(?Model $tenant): bool
    {
        return $tenant !== null
            && $this->currentTenant !== null
            && TenantAccess::sameKey($this->currentTenant->getKey(), $tenant->getKey());
    }

    public function ownsTenant(?Model $tenant): bool
    {
        if ($tenant === null) {
            return false;
        }

        if (TenantAccess::isSuperAdmin($this)) {
            return true;
        }

        $ownerColumn = TenantAccess::ownerColumn();

        return $ownerColumn !== null
            && TenantAccess::sameKey($this->getKey(), $tenant->getAttribute($ownerColumn));
    }

    public function belongsToTenant(?Model $tenant): bool
    {
        if ($tenant === null) {
            return false;
        }

        return $this->ownsTenant($tenant)
            || $this->tenants->contains(fn (Model $joined): bool => TenantAccess::sameKey($joined->getKey(), $tenant->getKey()));
    }

    /**
     * The user's role in this tenant, or null for the owner — ownership is not
     * a role, it outranks all of them ({@see hasTenantPermission()}).
     */
    public function tenantRole(?Model $tenant): ?TenantRole
    {
        if ($tenant === null || $this->ownsTenant($tenant)) {
            return null;
        }

        // Read from the loaded relation when there is one: resolving it per
        // call costs a query per row in any list of tenants.
        $membership = $this->relationLoaded('tenants')
            ? $this->tenants->first(fn (Model $joined): bool => TenantAccess::sameKey($joined->getKey(), $tenant->getKey()))?->membership
            : $this->tenants()->whereKey($tenant->getKey())->first()?->membership;

        return TenantAccess::role($membership?->role);
    }

    public function hasTenantRole(?Model $tenant, TenantRole|string|null $role): bool
    {
        $expected = TenantAccess::role($role);

        return $expected !== null && $this->tenantRole($tenant) === $expected;
    }

    /**
     * Administrator of this tenant: its owner (super administrators included),
     * or a member whose role may manage members.
     */
    public function isTenantAdmin(?Model $tenant): bool
    {
        if ($tenant === null) {
            return false;
        }

        return $this->ownsTenant($tenant)
            || $this->hasTenantPermission($tenant, 'tenant:manage-members');
    }

    /**
     * The permission check every policy in the host application funnels into.
     * Owners and super administrators pass unconditionally; everyone else is
     * answered by their role.
     */
    public function hasTenantPermission(?Model $tenant, string $permission): bool
    {
        if ($tenant === null) {
            return false;
        }

        if ($this->ownsTenant($tenant)) {
            return true;
        }

        return $this->tenantRole($tenant)?->can($permission) ?? false;
    }
}
