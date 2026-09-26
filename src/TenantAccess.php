<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess;

use Closure;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;
use Mmoollllee\FilamentTenantAccess\Enums\DefaultTenantRole;
use Mmoollllee\FilamentTenantAccess\Mail\TenantInvitationMail;
use ReflectionMethod;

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

    /**
     * Where a signed-out reader of an accept link goes to sign in or register.
     * Receives the invitation and the account its address already has (null
     * when there is none), returns `['login' => …, 'registration' => …]` —
     * either key may be missing — or null for the auth panel's pages.
     */
    protected static ?Closure $authUrlResolver = null;

    /** Form components for the membership attributes, see {@see membershipAttributes()}. */
    protected static ?Closure $membershipFieldsResolver = null;

    /** Table columns for the membership attributes, see {@see membershipColumns()}. */
    protected static ?Closure $membershipColumnsResolver = null;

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

        // Only a public displayName() names the tenant: a model may well have a
        // protected `displayName(): Attribute` accessor, which method_exists()
        // sees too but nobody outside may call — the attribute below reads it.
        if (method_exists($tenant, 'displayName') && (new ReflectionMethod($tenant, 'displayName'))->isPublic()) {
            $name = $tenant->displayName();

            if (is_string($name)) {
                return $name;
            }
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

    /**
     * Columns a membership carries beside its role (`membership.attributes`) —
     * a per-member switch, say. They live under the same name on the pivot and
     * on the invitation, so an accepted invitation hands them over as it
     * hands over the role.
     *
     * @return array<int, string>
     */
    public static function membershipAttributes(): array
    {
        return array_values((array) config('tenant-access.membership.attributes', []));
    }

    /**
     * The membership attributes out of a form's data — only the configured
     * ones, and only those the form actually filled.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function membershipAttributesFrom(array $data): array
    {
        return array_filter(
            Arr::only($data, static::membershipAttributes()),
            fn (mixed $value): bool => $value !== null,
        );
    }

    /**
     * A membership relation with the membership attributes on its pivot. The
     * relations themselves carry only the role — membership checks must not
     * depend on further columns —, so a table loads them through this.
     *
     * @template TRelation of BelongsToMany
     *
     * @param  TRelation  $relation
     * @return TRelation
     */
    public static function withMembershipAttributes(BelongsToMany $relation): BelongsToMany
    {
        $attributes = static::membershipAttributes();

        return $attributes === [] ? $relation : $relation->withPivot($attributes);
    }

    /**
     * Form components for the membership attributes, added to every dialog
     * that hands out or changes a membership: invite, assign, change role.
     */
    public static function membershipFieldsUsing(Closure $callback): void
    {
        static::$membershipFieldsResolver = $callback;
    }

    /**
     * Fresh components on every call: a Filament component belongs to the
     * one schema it was added to.
     *
     * @return array<int, mixed>
     */
    public static function membershipFields(): array
    {
        return static::$membershipFieldsResolver !== null
            ? array_values((array) (static::$membershipFieldsResolver)())
            : [];
    }

    /**
     * Table columns for the membership attributes. The callback receives
     * `$valueOf(mixed $record, string $attribute): mixed`, which reads an
     * attribute off a row of either table — null for an owner, who has no
     * membership.
     */
    public static function membershipColumnsUsing(Closure $callback): void
    {
        static::$membershipColumnsResolver = $callback;
    }

    /**
     * @param  Closure(mixed, string): mixed  $valueOf
     * @return array<int, Column>
     */
    public static function membershipColumns(Closure $valueOf): array
    {
        return static::$membershipColumnsResolver !== null
            ? array_values((array) (static::$membershipColumnsResolver)($valueOf))
            : [];
    }

    public static function resolveAuthUrlsUsing(Closure $callback): void
    {
        static::$authUrlResolver = $callback;
    }

    /**
     * The sign-in and registration pages for a signed-out reader of this
     * invitation, if the application names its own.
     *
     * @return array{login?: string, registration?: string}|null
     */
    public static function authUrls(Model $invitation, ?Model $account): ?array
    {
        if (static::$authUrlResolver === null) {
            return null;
        }

        $urls = (static::$authUrlResolver)($invitation, $account);

        return is_array($urls) ? $urls : null;
    }

    /**
     * Whether a tenant sits in the trash. Nobody joins such a tenant: no
     * invitation or assignment goes out for it, and an older link reads as
     * missing — its members could not reach it anyway.
     */
    public static function isTrashed(?Model $tenant): bool
    {
        // SoftDeletes is what provides trashed().
        return $tenant !== null
            && method_exists($tenant, 'trashed')
            && $tenant->trashed();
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
        static::$authUrlResolver = null;
        static::$membershipFieldsResolver = null;
        static::$membershipColumnsResolver = null;
    }
}
