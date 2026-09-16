<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Enums;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Mmoollllee\FilamentTenantAccess\Concerns\IsTenantRole;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;

/**
 * The fallback role set, used when an application has not configured one of
 * its own under `tenant-access.role`.
 *
 * Its permissions are deliberately coarse — `tenant:*` for the administrator,
 * read-only for the viewer — because the package cannot know what resources an
 * application has. A real application writes its own enum with its own
 * permission strings and keeps this one only as a reference.
 */
enum DefaultTenantRole: string implements TenantRole
{
    use IsTenantRole;

    case Admin = 'admin';

    case Editor = 'editor';

    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('tenant-access::default.roles.admin.label'),
            self::Editor => __('tenant-access::default.roles.editor.label'),
            self::Viewer => __('tenant-access::default.roles.viewer.label'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => __('tenant-access::default.roles.admin.description'),
            self::Editor => __('tenant-access::default.roles.editor.description'),
            self::Viewer => __('tenant-access::default.roles.viewer.description'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Admin => 'primary',
            self::Editor => 'info',
            self::Viewer => 'gray',
        };
    }

    public function icon(): BackedEnum
    {
        return match ($this) {
            self::Admin => Heroicon::OutlinedShieldCheck,
            self::Editor => Heroicon::OutlinedPencilSquare,
            self::Viewer => Heroicon::OutlinedEye,
        };
    }

    /**
     * @return array<int, string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => ['*'],
            self::Editor => ['tenant:update', '*:view', '*:create', '*:update'],
            self::Viewer => ['*:view'],
        };
    }
}
