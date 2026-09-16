<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests\Fixtures;

use Mmoollllee\FilamentTenantAccess\Concerns\IsTenantRole;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;

enum TestRole: string implements TenantRole
{
    use IsTenantRole;

    case Admin = 'admin';

    case Editor = 'editor';

    case Viewer = 'viewer';

    /** Kept out of assignable() on purpose — the "legacy role" case. */
    case Retired = 'retired';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function description(): string
    {
        return 'Beschreibung für '.$this->label();
    }

    public function color(): string
    {
        return match ($this) {
            self::Admin => 'primary',
            self::Editor => 'info',
            default => 'gray',
        };
    }

    /**
     * @return array<int, string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => ['*'],
            self::Editor => ['tenant:update', 'document:*', '*:view'],
            self::Viewer => ['*:view'],
            self::Retired => [],
        };
    }

    /**
     * @return array<int, self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Editor, self::Viewer];
    }
}
