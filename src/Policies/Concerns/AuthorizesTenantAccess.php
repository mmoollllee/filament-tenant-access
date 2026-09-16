<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Policies\Concerns;

use Illuminate\Database\Eloquent\Model;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The three abilities both membership tables ask for, as sensible defaults a
 * host's `TenantPolicy` can mix in and then override one at a time.
 *
 * `assignMembers` deliberately does NOT fall back to the tenant administrator:
 * the direct assignment presupposes a picker over the whole user directory, so
 * granting it to every tenant administrator would let one customer's admin
 * browse every account on the install. Applications that want it wider say so
 * explicitly by overriding this one method.
 */
trait AuthorizesTenantAccess
{
    /** Who may send invitations: the owner and any role granted `tenant:invite-members`. */
    public function inviteMembers(Model $user, Model $tenant): bool
    {
        return $user->ownsTenant($tenant)
            || $user->hasTenantPermission($tenant, 'tenant:invite-members');
    }

    /** Who may change a member's role or remove them. */
    public function manageMembers(Model $user, Model $tenant): bool
    {
        return $user->ownsTenant($tenant)
            || $user->hasTenantPermission($tenant, 'tenant:manage-members');
    }

    /** Who may attach existing accounts without an invitation — super administrators only. */
    public function assignMembers(Model $user, Model $tenant): bool
    {
        return TenantAccess::isSuperAdmin($user);
    }
}
