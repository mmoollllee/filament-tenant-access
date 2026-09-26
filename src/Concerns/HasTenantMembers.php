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
 * The tenant side of a membership. Mirror trait: {@see BelongsToTenants}.
 *
 * Host-model expectations: a pivot table (`tenant_user` by default) carrying a
 * `role` column, and — unless `tenant-access.owner_column` is null — a column
 * naming the owner.
 *
 * @mixin Model
 */
trait HasTenantMembers
{
    /**
     * Only meaningful when the application has an owner column; see
     * {@see TenantAccess::ownerColumn()}.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(TenantAccess::userModel(), TenantAccess::ownerColumn() ?? 'user_id');
    }

    public function users(): BelongsToMany
    {
        // Keys named rather than derived: derived from the class name, a
        // tenant model called anything but `Tenant` — or a subclass of it —
        // would look for a column the tables do not have.
        return $this->belongsToMany(TenantAccess::userModel(), TenantAccess::pivotTable(), 'tenant_id', 'user_id')
            // Only the role: every membership check loads this relation, so
            // it must not depend on a further column (one a deploy adds, say).
            // The tables load the membership attributes where they show them.
            ->withPivot('role')
            ->withTimestamps()
            ->as('membership');
    }

    public function tenantInvitations(): HasMany
    {
        return $this->hasMany(TenantAccess::invitationModel(), 'tenant_id');
    }

    /**
     * Owner plus members, de-duplicated — "everyone who can get in here".
     *
     * @return Collection<int, Model>
     */
    public function allUsers(): Collection
    {
        $members = $this->users;

        if (TenantAccess::ownerColumn() === null || $this->owner === null) {
            return $members;
        }

        return $members->merge([$this->owner])->unique('id')->values();
    }

    public function hasUser(?Model $user): bool
    {
        if ($user === null) {
            return false;
        }

        $ownerColumn = TenantAccess::ownerColumn();

        if ($ownerColumn !== null && TenantAccess::sameKey($user->getKey(), $this->getAttribute($ownerColumn))) {
            return true;
        }

        return $this->users->contains(fn (Model $member): bool => TenantAccess::sameKey($member->getKey(), $user->getKey()));
    }

    /**
     * Whether this address already has access. Case-insensitive on purpose —
     * it guards the invite form, where the address is typed by hand.
     *
     * Asked of the database, not of a loaded relation: the guard runs on a
     * tenant instance that can outlive a membership change made through another
     * instance — the panel's current tenant does — and must not wave through a
     * second invitation because a cached member list is stale.
     */
    public function hasUserWithEmail(string $email): bool
    {
        $needle = mb_strtolower(trim($email));
        $userModel = TenantAccess::userModel();
        $emailColumn = (new $userModel)->qualifyColumn('email');

        if ($this->users()->whereRaw("LOWER({$emailColumn}) = ?", [$needle])->exists()) {
            return true;
        }

        $ownerColumn = TenantAccess::ownerColumn();
        $ownerId = $ownerColumn !== null ? $this->getAttribute($ownerColumn) : null;

        return $ownerId !== null
            && $userModel::query()->whereKey($ownerId)->whereRaw('LOWER(email) = ?', [$needle])->exists();
    }

    /**
     * The member's role. The owner has none — ownership outranks every role
     * and is answered by {@see BelongsToTenants::ownsTenant()}.
     */
    public function memberRole(Model $user): ?TenantRole
    {
        $membership = $this->relationLoaded('users')
            ? $this->users->first(fn (Model $member): bool => TenantAccess::sameKey($member->getKey(), $user->getKey()))?->membership
            : $this->users()->whereKey($user->getKey())->first()?->membership;

        return TenantAccess::role($membership?->role);
    }

    /**
     * Grant membership with a role — the direct assignment, no invitation.
     *
     * Idempotent: an existing member has their role updated rather than
     * gaining a second pivot row, which is what both this and an accepted
     * invitation need. Mirror of {@see removeUser()}.
     *
     * `$attributes` are further pivot columns (`membership.attributes`). Only
     * those given are written — a null counts as not given —, so re-adding a
     * member keeps what they have, and a new member gets the column defaults.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function addUser(Model $user, TenantRole $role, array $attributes = []): void
    {
        $attributes = array_filter($attributes, fn (mixed $value): bool => $value !== null);

        $this->users()->syncWithoutDetaching([
            $user->getKey() => [...$attributes, 'role' => $role->key()],
        ]);

        $this->unsetRelation('users');
    }

    /**
     * Revoke membership. The account itself is untouched and keeps every other
     * tenant; only a current-tenant pointer at *this* tenant is cleared, or the
     * user would land on a tenant they can no longer see.
     */
    public function removeUser(Model $user): void
    {
        if (TenantAccess::sameKey($user->getAttribute('current_tenant_id'), $this->getKey())) {
            $user->forceFill(['current_tenant_id' => null])->save();
        }

        $this->users()->detach($user->getKey());

        $this->unsetRelation('users');
    }

    /**
     * Tear the tenant down: release every current-tenant pointer at it, drop
     * the memberships, then delete the tenant itself. Requires the user model
     * to carry `current_tenant_id`.
     */
    public function purge(): void
    {
        TenantAccess::userModel()::query()
            ->where('current_tenant_id', $this->getKey())
            ->update(['current_tenant_id' => null]);

        $this->users()->detach();

        $this->delete();
    }
}
