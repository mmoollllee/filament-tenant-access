<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Filament\Forms;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The form building blocks both membership tables share, so the role options,
 * the default and the description cannot drift apart between "invite",
 * "assign directly" and "change role" — nor the invited address's rules between
 * the package's invite form and an application's own.
 */
class MembershipFields
{
    /**
     * The address an invitation goes to, with the rules every invite form needs:
     * a valid address of at most 255 characters, and no markup. Laravel's `email`
     * rule lets markup through in a quoted local part; the address shows in
     * notifications, where a link stays a link, and becomes the account's on
     * acceptance.
     *
     * An invite form of the application's own takes this field. What a form does
     * on top — a live check for a member with that address — stays with the form.
     */
    public static function emailInput(?string $label = null): TextInput
    {
        return TextInput::make('email')
            ->label($label ?? TenantAccess::trans('fields.email'))
            ->email()
            ->notRegex('/[<>]/')
            ->required()
            ->maxLength(255);
    }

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
