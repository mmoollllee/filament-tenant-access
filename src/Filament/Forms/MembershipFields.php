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
     * The default role is the placeholder of the empty field, never a value
     * filled in: a role that stands in the field was chosen by somebody. Left
     * empty, the field still hands over the default role, and it is stored like
     * a chosen one — a later change of `default_role` must change nobody's
     * rights.
     *
     * `$useDefault` is for a membership being handed out. A form that changes
     * an existing one passes false and asks for a role: what applies there is
     * the role the member has, not the default.
     *
     * `$describe` shows the description of the role that applies as live
     * helper text — wanted where a role is being handed out for the first time,
     * noise in a plain "change role" dialog where the reader already knows the
     * ladder.
     */
    public static function roleSelect(
        ?string $label = null,
        bool $useDefault = true,
        bool $describe = true,
    ): Select {
        $options = TenantAccess::roleOptions();
        $default = $useDefault ? TenantAccess::defaultRole() : null;

        // A role that is not handed out anymore is not handed out by default either.
        if ($default !== null && ! array_key_exists($default->key(), $options)) {
            $default = null;
        }

        $select = Select::make('role')
            ->label($label ?? TenantAccess::trans('fields.role'))
            ->options($options)
            ->native(false);

        if ($default !== null) {
            $select
                ->placeholder($default->label())
                ->dehydrateStateUsing(fn (mixed $state): mixed => filled($state) ? $state : $default->key());
        } else {
            $select
                ->selectablePlaceholder(false)
                ->required();
        }

        if ($describe) {
            $select
                ->live()
                ->helperText(function (Get $get) use ($default): string {
                    $role = filled($get('role')) ? TenantAccess::role((string) $get('role')) : $default;

                    return $role?->description() ?? '';
                });
        }

        return $select;
    }
}
