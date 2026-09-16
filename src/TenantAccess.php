<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess;

use Closure;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;
use Mmoollllee\FilamentTenantAccess\Enums\DefaultTenantRole;
use Mmoollllee\FilamentTenantAccess\Mail\TenantInvitationMail;

/**
 * The one place the package asks the application "what are your models, your
 * roles, and where do people land after accepting an invitation?".
 *
 * Everything here is either read from `config/tenant-access.php` or registered
 * at boot — there is no other coupling between the package and its host.
 */
class TenantAccess
{
    /**
     * Livewire event dispatched after a membership table changed who has
     * access — members, roles or invitations. Other components on the page
     * that list the same people or tenants listen for it to render again.
     */
    public const ACCESS_CHANGED_EVENT = 'tenant-access-changed';

    /**
     * Where a user goes once an invitation has been accepted. Receives the
     * invitation and the accepting user, returns a URL.
     */
    protected static ?Closure $acceptRedirect = null;

    /** Resolves the display name of a user, e.g. for the "added X, Y" notification. */
    protected static ?Closure $userNameResolver = null;

    /** Resolves the display name of a tenant, e.g. for the invitation mail. */
    protected static ?Closure $tenantNameResolver = null;

    /**
     * Lazy model resolvers, for hosts that register their models at boot in a
     * registry of their own rather than in configuration. Evaluated on every
     * call, so registration order between service providers does not matter.
     */
    protected static ?Closure $tenantModelResolver = null;

    protected static ?Closure $userModelResolver = null;

    public static function resolveTenantModelUsing(Closure $callback): void
    {
        static::$tenantModelResolver = $callback;
    }

    public static function resolveUserModelUsing(Closure $callback): void
    {
        static::$userModelResolver = $callback;
    }

    /** @return class-string<Model> */
    public static function tenantModel(): string
    {
        /** @var class-string<Model> $model */
        $model = static::$tenantModelResolver !== null
            ? (static::$tenantModelResolver)()
            : config('tenant-access.models.tenant');

        return $model;
    }

    /** @return class-string<Model> */
    public static function userModel(): string
    {
        /** @var class-string<Model> $model */
        $model = static::$userModelResolver !== null
            ? (static::$userModelResolver)()
            : config('tenant-access.models.user');

        return $model;
    }

    /**
     * The tenant column naming its owner, or null for applications whose
     * tenants have members only. Without an owner there is no owner row in the
     * access list and nobody owns a tenant — except a super administrator.
     */
    public static function ownerColumn(): ?string
    {
        $column = config('tenant-access.owner_column', 'user_id');

        return filled($column) ? (string) $column : null;
    }

    /**
     * Whether the user is a super administrator. Method names are
     * case-insensitive in PHP, so an `isSuperadmin()` counts as well.
     */
    public static function isSuperAdmin(?Model $user): bool
    {
        return $user !== null
            && method_exists($user, 'isSuperAdmin')
            && (bool) $user->isSuperAdmin();
    }

    /** The panel that owns login and registration: the configured one, else the default. */
    public static function authPanel(): Panel
    {
        $id = config('tenant-access.panels.auth');

        return filled($id)
            ? Filament::getPanel((string) $id)
            : Filament::getDefaultPanel();
    }

    /**
     * The invitation mailable — the package's own or a subclass of it, which
     * is what guarantees it takes the invitation in its constructor.
     *
     * @return class-string<TenantInvitationMail>
     */
    public static function mailable(): string
    {
        /** @var class-string<TenantInvitationMail> $mailable */
        $mailable = config('tenant-access.invitations.mailable') ?: TenantInvitationMail::class;

        return $mailable;
    }

    public static function resolveTenantNameUsing(Closure $callback): void
    {
        static::$tenantNameResolver = $callback;
    }

    /**
     * What a tenant is called where a person reads it: a `displayName()` if the
     * model brands itself, a `display_name` attribute, else its `name`.
     */
    public static function tenantName(Model $tenant): string
    {
        if (static::$tenantNameResolver !== null) {
            return (string) (static::$tenantNameResolver)($tenant);
        }

        if (method_exists($tenant, 'displayName')) {
            return (string) $tenant->displayName();
        }

        return (string) ($tenant->getAttribute('display_name') ?: $tenant->getAttribute('name'));
    }

    /** @return class-string<Model> */
    public static function invitationModel(): string
    {
        /** @var class-string<Model> $model */
        $model = config('tenant-access.models.invitation', Models\TenantInvitation::class);

        return $model;
    }

    /**
     * The enum implementing {@see TenantRole} that this application uses.
     *
     * @return class-string<TenantRole>
     */
    public static function roleEnum(): string
    {
        /** @var class-string<TenantRole> $enum */
        $enum = config('tenant-access.role', DefaultTenantRole::class);

        return $enum;
    }

    /**
     * Resolve a stored pivot value back into a role. Returns null for a value
     * no longer in the enum, which is what a removed role leaves behind in old
     * rows — callers render that as "—" rather than failing the whole table.
     */
    public static function role(string|TenantRole|null $value): ?TenantRole
    {
        if ($value instanceof TenantRole) {
            return $value;
        }

        if ($value === null || $value === '') {
            return null;
        }

        /** @var class-string<\BackedEnum&TenantRole> $enum */
        $enum = static::roleEnum();

        return $enum::tryFrom($value);
    }

    public static function defaultRole(): ?TenantRole
    {
        return static::role(config('tenant-access.default_role'));
    }

    /**
     * Role options for a select, as `[key => label]`.
     *
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        /** @var class-string<TenantRole> $enum */
        $enum = static::roleEnum();

        /** @phpstan-ignore-next-line the contract's implementers carry IsTenantRole */
        return $enum::options();
    }

    /**
     * Columns the user picker searches.
     *
     * @return array<int, string>
     */
    public static function userSearchColumns(): array
    {
        return array_values((array) config('tenant-access.users.search_columns', ['name', 'email']));
    }

    /**
     * Columns the user picker orders by.
     *
     * @return array<int, string>
     */
    public static function userOrderColumns(): array
    {
        return array_values((array) config('tenant-access.users.order_by', ['name']));
    }

    public static function pivotTable(): string
    {
        return (string) config('tenant-access.tables.pivot', 'tenant_user');
    }

    public static function invitationsTable(): string
    {
        return (string) config('tenant-access.tables.invitations', 'tenant_invitations');
    }

    /**
     * The noun this application uses for a tenant, e.g. "Team" or "Company" —
     * or the shipped translation when it names none.
     */
    public static function term(string $key): string
    {
        return (string) (config('tenant-access.terms.'.$key) ?? __('tenant-access::default.terms.'.$key));
    }

    /**
     * Translation helper that always has `:tenant` / `:tenants` available, so
     * every package string can name the host's own noun.
     *
     * @param  array<string, string|int>  $replace
     */
    public static function trans(string $key, array $replace = []): string
    {
        return __('tenant-access::default.'.$key, array_merge([
            'tenant' => static::term('singular'),
            'tenants' => static::term('plural'),
        ], $replace));
    }

    public static function redirectAcceptedUsing(Closure $callback): void
    {
        static::$acceptRedirect = $callback;
    }

    /**
     * The URL an accept request ends on. The user is null when a signed-out
     * reader opens an invitation that has already been accepted.
     */
    public static function acceptRedirectUrl(Model $invitation, ?Model $user): ?string
    {
        if (static::$acceptRedirect === null) {
            return null;
        }

        return (static::$acceptRedirect)($invitation, $user);
    }

    public static function resolveUserNameUsing(Closure $callback): void
    {
        static::$userNameResolver = $callback;
    }

    /**
     * A user's display name. Falls back through the conventions Filament and
     * Laravel already establish before giving up on the e-mail address, so an
     * application only registers a resolver when it has none of them.
     */
    public static function userName(Model $user): string
    {
        if (static::$userNameResolver !== null) {
            return (string) (static::$userNameResolver)($user);
        }

        if (method_exists($user, 'getFilamentName')) {
            return (string) $user->getFilamentName();
        }

        return (string) ($user->getAttribute('name') ?: $user->getAttribute('email'));
    }

    /**
     * Whether two model keys name the same row.
     *
     * Foreign keys are not cast, so depending on the PDO driver and its
     * emulate-prepares setting `tenants.user_id` arrives as `5` or `"5"` while
     * the user's own key is always cast. A strict comparison would then deny a
     * tenant's owner their own tenant on one server and not another.
     */
    public static function sameKey(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }

        return (string) $a === (string) $b;
    }

    /** Reset every registered hook. Tests call this; applications do not. */
    public static function flush(): void
    {
        static::$acceptRedirect = null;
        static::$userNameResolver = null;
        static::$tenantNameResolver = null;
        static::$tenantModelResolver = null;
        static::$userModelResolver = null;
    }
}
