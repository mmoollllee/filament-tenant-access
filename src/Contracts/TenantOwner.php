<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Mmoollllee\FilamentTenantAccess\Concerns\HasTenantMembers;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;

/**
 * What the package needs from a tenant model. Satisfied in full by
 * {@see HasTenantMembers} — a host
 * adds the trait and declares the interface, and never has to write a method.
 *
 * It exists so the tables can say which model they are holding: everything
 * here is called on a value the package receives as a bare Eloquent model, and
 * without the contract that is unverifiable.
 *
 * Deliberately only what the package itself calls. Ownership, `hasUser()` and
 * `purge()` come with the trait but stay out of the contract, so an application
 * with its own notion of them — no owner, a super-admin-aware `hasUser()` — can
 * still implement it.
 *
 * @property-read Model|null $owner
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Model> $users
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TenantInvitation> $tenantInvitations
 */
interface TenantOwner
{
    public function users(): BelongsToMany;

    public function tenantInvitations(): HasMany;

    /** @return Collection<int, Model> */
    public function allUsers(): Collection;

    public function hasUserWithEmail(string $email): bool;

    /** @param  array<string, mixed>  $attributes  further pivot columns, see `membership.attributes` */
    public function addUser(Model $user, TenantRole $role, array $attributes = []): void;

    public function removeUser(Model $user): void;
}
