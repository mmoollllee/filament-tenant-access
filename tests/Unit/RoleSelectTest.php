<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\UserTenantsTable;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * Where a membership is handed out, an empty role field stands for the default
 * role: it is the field's placeholder, never a value filled in. The role is
 * stored all the same, so a later change of `default_role` changes nobody's
 * rights. Where a membership exists already, the default says nothing about it.
 */
beforeEach(function (): void {
    Mail::fake();

    Gate::define('inviteMembers', fn (): bool => true);
    Gate::define('manageMembers', fn (): bool => true);
    Gate::define('assignMembers', fn (): bool => true);

    $this->owner = User::create(['email' => 'owner@example.test', 'name' => 'Olga Owner']);
    $this->person = User::create(['email' => 'person@example.test', 'name' => 'Petra Person']);
    $this->tenant = Tenant::create(['name' => 'Acme', 'user_id' => $this->owner->getKey()]);

    $this->actingAs($this->owner);
});

dataset('dialogs that hand out a membership', [
    'invite into a tenant',
    'assign to a tenant directly',
    'assign a tenant to a user directly',
    'invite a user into a tenant',
]);

/** The dialog, open and filled in except for the role. */
function membershipDialog(string $dialog, Tenant $tenant, User $person): Testable
{
    [$table, $action, $data] = match ($dialog) {
        'invite into a tenant' => [
            Livewire::test(TenantAccessTable::class, ['tenant' => $tenant]), 'invite', ['email' => $person->email],
        ],
        'assign to a tenant directly' => [
            Livewire::test(TenantAccessTable::class, ['tenant' => $tenant]), 'assignDirectly', ['user_ids' => [$person->getKey()]],
        ],
        'assign a tenant to a user directly' => [
            Livewire::test(UserTenantsTable::class, ['record' => $person]), 'assign', ['tenant_ids' => [$tenant->getKey()], 'mode' => 'direct'],
        ],
        'invite a user into a tenant' => [
            Livewire::test(UserTenantsTable::class, ['record' => $person]), 'assign', ['tenant_ids' => [$tenant->getKey()], 'mode' => 'invite'],
        ],
    };

    return $table->mountAction(TestAction::make($action)->table())->fillForm($data);
}

/** The role as it is stored for the person, with the membership or with the invitation. */
function storedRole(Tenant $tenant, User $person): ?string
{
    return $tenant->users()->whereKey($person->getKey())->first()?->membership->role
        ?? $tenant->tenantInvitations()->where('email', $person->email)->first()?->role;
}

it('shows the default role as the placeholder of an empty field, with its description', function (string $dialog): void {
    membershipDialog($dialog, $this->tenant, $this->person)
        ->assertSchemaStateSet(['role' => null])
        ->assertFormFieldExists('role', function (Select $field): bool {
            expect($field->getPlaceholder())->toBe('Editor')
                ->and($field->isRequired())->toBeFalse()
                // A chosen role can be taken back, and the default shows again.
                ->and($field->canSelectPlaceholder())->toBeTrue()
                // The browser's own select shows a placeholder like a chosen option.
                ->and($field->isNative())->toBeFalse();

            return true;
        })
        ->assertMountedActionModalSee('Beschreibung für Editor');
})->with('dialogs that hand out a membership');

it('stores the default role where the field stayed empty', function (string $dialog): void {
    membershipDialog($dialog, $this->tenant, $this->person)
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(storedRole($this->tenant, $this->person))->toBe('editor');
})->with('dialogs that hand out a membership');

it('describes the role that applies, and stores the chosen one', function (string $dialog): void {
    membershipDialog($dialog, $this->tenant, $this->person)
        ->fillForm(['role' => 'viewer'])
        ->assertMountedActionModalSee('Beschreibung für Viewer')
        ->fillForm(['role' => null])
        ->assertMountedActionModalSee('Beschreibung für Editor')
        ->fillForm(['role' => 'viewer'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(storedRole($this->tenant, $this->person))->toBe('viewer');
})->with('dialogs that hand out a membership');

it('asks for a role where no default can apply', function (?string $default, string $dialog): void {
    config()->set('tenant-access.default_role', $default);

    membershipDialog($dialog, $this->tenant, $this->person)
        ->assertFormFieldExists('role', function (Select $field): bool {
            expect($field->isRequired())->toBeTrue()
                ->and($field->getPlaceholder())->not->toBe('Retired');

            return true;
        })
        ->callMountedAction()
        ->assertHasFormErrors(['role' => 'required']);

    expect(storedRole($this->tenant, $this->person))->toBeNull();
})->with([
    'none is configured' => null,
    'it is no role of the application' => 'gone',
    // assignable() leaves it out: readable where it is stored, but not handed out anymore.
    'it is not handed out anymore' => 'retired',
])->with('dialogs that hand out a membership');

it('asks for the role of a membership that exists, whatever the default is', function (string $table, ?string $stored): void {
    $this->tenant->users()->attach($this->person, ['role' => $stored]);

    [$component, $row] = $table === 'members of a tenant'
        ? [Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant]), 'member-'.$this->person->getKey()]
        : [Livewire::test(UserTenantsTable::class, ['record' => $this->person]), (string) $this->tenant->getKey()];

    $component->mountAction(TestAction::make('changeRole')->table($row))
        ->assertFormFieldExists('role', function (Select $field): bool {
            expect($field->getPlaceholder())->not->toBe('Editor')
                ->and($field->isRequired())->toBeTrue()
                ->and($field->canSelectPlaceholder())->toBeFalse();

            return true;
        })
        ->fillForm(['role' => null])
        ->callMountedAction()
        ->assertHasFormErrors(['role' => 'required']);

    expect(storedRole($this->tenant, $this->person))->toBe($stored);
})->with(['members of a tenant', 'tenants of a user'])->with([
    'a role' => TestRole::Viewer->value,
    'a role that is gone' => 'gone',
]);
