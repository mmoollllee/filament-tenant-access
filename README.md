# Filament Tenant Access

Tenant membership and invitations for Filament v5 — the "who has access here?"
half of multi-tenancy.

- **One access list per tenant.** Owner, members and open invitations in a
  single Filament table, because they are one question for an administrator.
- **Invitations with a real lifetime.** A signed accept link bounded by the
  invitation's own expiry, resendable, withdrawable.
- **Assign existing accounts directly.** No mail, no acceptance step — for the
  case where the person already has a login.
- **Membership from the other end.** A second table on the user form: every
  tenant this account owns or belongs to, assignable and revocable there.
- **Roles are yours.** The package defines what a role *is*; the application
  defines what each one may do.

## Installation

```bash
composer require mmoollllee/filament-tenant-access
php artisan vendor:publish --tag=tenant-access-config
php artisan vendor:publish --tag=tenant-access-migrations
php artisan migrate
```

The migration creates `tenant_invitations` if it is missing, and only adds the
columns that are missing if it is not — existing installs with a plain
`(tenant_id, email, role)` table are upgraded in place, tokens backfilled.

## Wiring

### 1. A role enum

```php
use Mmoollllee\FilamentTenantAccess\Concerns\IsTenantRole;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantRole;

enum AppTenantRole: string implements TenantRole
{
    use IsTenantRole;

    case Admin = 'admin';
    case Editor = 'editor';
    case Viewer = 'viewer';

    public function label(): string { /* … */ }
    public function description(): string { /* … */ }
    public function color(): string { /* … */ }

    public function permissions(): array
    {
        return match ($this) {
            self::Admin  => ['*'],
            self::Editor => ['tenant:update', 'document:*', '*:view'],
            self::Viewer => ['*:view'],
        };
    }
}
```

Point `tenant-access.role` at it. Permission strings are `subject:verb`;
`'*'`, `'document:*'` and `'*:view'` are all understood.

### 2. The model traits

```php
class Tenant extends Model
{
    use \Mmoollllee\FilamentTenantAccess\Concerns\HasTenantMembers;
}

class User extends Authenticatable
{
    use \Mmoollllee\FilamentTenantAccess\Concerns\BelongsToTenants;
}
```

`Tenant` needs a `tenant_user` pivot with a `role` column and, unless
`owner_column` is set to `null`, an owner column (`user_id`); `User` needs
`current_tenant_id`. An `isSuperAdmin(): bool` on the user is honoured
everywhere ownership is checked, but is not required.

Declare `Contracts\TenantOwner` on the tenant and `Contracts\TenantMember` on
the user — the traits fulfil both.

### 3. The policy

```php
class TenantPolicy
{
    use \Mmoollllee\FilamentTenantAccess\Policies\Concerns\AuthorizesTenantAccess;
}
```

Three abilities drive the UI: `inviteMembers`, `manageMembers`, and
`assignMembers` for the direct assignment. The last one defaults to super
administrators only, because it presupposes a picker over the whole user
directory — override it if your install should be wider.

### 4. The tables

```php
use Filament\Schemas\Components\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\UserTenantsTable;

// On the tenant profile page:
Livewire::make(TenantAccessTable::class, fn (?Model $record) => ['tenant' => $record])
    ->key(fn (?Model $record) => 'tenant-access-'.($record?->getKey() ?? 'new'));

// On the user edit form:
Livewire::make(UserTenantsTable::class, fn (?Model $record) => ['record' => $record])
    ->key(fn (?Model $record) => 'user-tenants-'.($record?->getKey() ?? 'guest'));
```

The access list is also available as a concern, for a page that *is* the list
(a resource index, say) rather than a form embedding it:

```php
class ListMembers extends ListRecords
{
    use InteractsWithTenantAccessTable;

    public function table(Table $table): Table
    {
        return $this->configureTenantAccessTable($table);
    }

    protected function getHeaderActions(): array
    {
        return [$this->makeInviteAction(), $this->makeAssignDirectlyAction()];
    }

    protected function getAccessTenant(): (Model&TenantOwner)|null
    {
        return Filament::getTenant();
    }
}
```

Override `getTenantAccessRecordActions()` to group the row actions or add your
own, and `canManageAccessMember()` to tighten who may be demoted or removed.

Every change a table makes — invite, assign, change role, remove, resend,
withdraw — dispatches the Livewire event `TenantAccess::ACCESS_CHANGED_EVENT`
(`tenant-access-changed`). A component elsewhere on the page that lists the same
people or tenants listens for it to render again:

```php
#[On('tenant-access-changed')]
public function refreshAfterAccessChange(): void {}
```

### 5. Where an accepted invitation lands

```php
TenantAccess::redirectAcceptedUsing(
    // $user is null when a signed-out reader opens an already accepted link.
    fn (Model $invitation, ?Model $user): string => route('filament.app.pages.dashboard', [
        'tenant' => $invitation->tenant,
    ]),
);
```

And in the panel's registration response, so somebody who registered *because*
of an invitation is let straight in:

```php
$invitation = PendingInvitation::acceptFor($user);

return redirect()->to($invitation
    ? route('filament.app.pages.dashboard', ['tenant' => $invitation->tenant])
    : route('filament.app.tenant.registration'));
```

## Fitting an existing application

| Situation | Setting |
|---|---|
| Tenants have members but no owner | `owner_column => null` |
| Invitation links already sent under another path | `invitations.path => 'invitations/{token}'` |
| Links built on a tenant's own domain | `invitations.middleware => ['web', 'signed:relative', 'throttle:30,1']`, and override `TenantInvitation::acceptUrl()` in a subclass |
| Branded mail | a subclass of `Mail\TenantInvitationMail` overriding `content()`, set as `invitations.mailable` |
| No queue worker in production | `invitations.queue => false` — otherwise invitations are stored but never mailed |
| Users stored as `firstname` / `lastname` | `users.search_columns`, `users.order_by` |
| Models registered in a runtime registry | `TenantAccess::resolveTenantModelUsing(fn () => …)` and `resolveUserModelUsing()` |
| Tenants that name themselves | a `displayName()` method, or `TenantAccess::resolveTenantNameUsing()` |

Configuration read while booting — the accept path and its middleware — has to be
in place before the package's provider boots: set it in a provider's `register()`,
and set whole sub-arrays, because the package merges its defaults over the top
level only.

## Security notes

- The token is the credential; the signature bounds its lifetime to the
  invitation's expiry, and the accept route is rate limited by default.
- Accepting after registration needs the token from the mail — or a *verified*
  address. On an install with open registration and no e-mail verification, an
  address alone proves nothing.
- Every table action authorizes itself; none of them is reachable by name
  outside its table.
- "Change role" and "remove" are never offered on the acting user's own row.

## Terminology

Set what this application calls a tenant:

```php
'terms' => ['singular' => 'Firma', 'plural' => 'Firmen'],
```

Left unset, the shipped translations name it: "Tenant" in English, "Mandant" in
German.

Every shipped string is phrased to use the noun in the nominative only, so no
German case table is needed. To change the wording itself, publish the language
files with `--tag=tenant-access-lang`.

## Testing

```bash
composer test
```

## License

MIT. See [LICENSE.md](LICENSE.md).
