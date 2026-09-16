<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Filament\Forms;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The form building blocks both membership tables share, so the role options,
 * the default and the description cannot drift apart between "invite",
 * "assign directly" and "change role".
 */
class MembershipFields
{
    /**
     * The role select.
     *
     * `$describe` shows the selected role's description as live helper text —
     * wanted where a role is being handed out for the first time, noise in a
     * plain "change role" dialog where the reader already knows the ladder.
     */
    public static function roleSelect(
        ?string $label = null,
        bool $useDefault = true,
        bool $describe = true,
    ): Select {
        $select = Select::make('role')
            ->label($label ?? TenantAccess::trans('fields.role'))
            ->options(TenantAccess::roleOptions())
            ->selectablePlaceholder(false)
            ->required()
            ->native(false);

        if ($useDefault && ($default = TenantAccess::defaultRole()) !== null) {
            $select->default($default->key());
        }

        if ($describe) {
            $select
                ->live()
                ->helperText(fn (Get $get): string => TenantAccess::role((string) $get('role'))?->description() ?? '');
        }

        return $select;
    }
}
