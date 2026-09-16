<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Concerns;

use BackedEnum;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;

/**
 * Everything a role enum can derive from its own cases, so an application
 * implementing {@see TenantRole} only has to write the parts that differ:
 * `label()`, `description()`, `color()` and `permissions()`.
 *
 * @mixin BackedEnum
 */
trait IsTenantRole
{
    public function key(): string
    {
        return (string) $this->value;
    }

    public function icon(): string|BackedEnum|null
    {
        return null;
    }

    /**
     * Wildcard-aware permission check over `subject:verb` strings.
     *
     * - `'*'` grants everything.
     * - `'scene:*'` grants every verb on one subject.
     * - `'*:view'` grants one verb on every subject.
     *
     * Both halves are supported because role sets are written from both ends:
     * an administrator is described by subject ("everything about scenes"), a
     * viewer by verb ("may view anything").
     */
    public function can(string $permission): bool
    {
        foreach ($this->permissions() as $granted) {
            if ($granted === '*' || $granted === $permission) {
                return true;
            }

            if (str_ends_with($granted, ':*')
                && str_starts_with($permission, substr($granted, 0, -1))) {
                return true;
            }

            if (str_starts_with($granted, '*:')
                && str_ends_with($permission, substr($granted, 1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Roles an administrator may hand out. Override to hide a case from every
     * role select at once — a legacy role kept readable but no longer granted.
     *
     * @return array<int, static>
     */
    public static function assignable(): array
    {
        return static::cases();
    }

    /**
     * Options for a Filament select: `['admin' => 'Administrator', …]`.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (static::assignable() as $role) {
            $options[$role->key()] = $role->label();
        }

        return $options;
    }
}
