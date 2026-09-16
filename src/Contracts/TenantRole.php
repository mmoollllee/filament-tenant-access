<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Contracts;

use BackedEnum;

/**
 * A role a member can hold inside one tenant.
 *
 * Implemented by a **string-backed enum** in the host application, so the
 * stored pivot value and the role object are the same thing and a role can
 * never be persisted that the application does not know about.
 *
 * The package cares about how a role *presents* itself (label, colour, icon)
 * and whether it grants a permission. What the permissions are, and how many
 * roles exist, stays with the application — see {@see IsTenantRole} for the
 * defaults an enum gets for free.
 */
interface TenantRole
{
    /** The value stored in the `role` pivot column. */
    public function key(): string;

    public function label(): string;

    /** One sentence, shown as the helper text under the role select. */
    public function description(): string;

    /** A Filament colour name — the same vocabulary as `TextColumn::badge()->color()`. */
    public function color(): string;

    public function icon(): string|BackedEnum|null;

    /**
     * Permissions this role grants. `'*'` is a wildcard for all of them, and a
     * trailing `':*'` covers one namespace (`scene:*` implies `scene:update`).
     *
     * @return array<int, string>
     */
    public function permissions(): array;

    public function can(string $permission): bool;
}
