<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\UserTenantsTable;
use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\CastingInvitation;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * These mount the real Livewire components. Besides the row contents, that is
 * what proves the intersection-typed properties (`Model&TenantOwner`) survive
 * Livewire hydration — a plain unit test would never touch that path.
 */
beforeEach(function (): void {
    $this->owner = User::create(['email' => 'owner@example.test', 'name' => 'Olga Owner']);
    $this->member = User::create(['email' => 'member@example.test', 'name' => 'Mira Member']);
    $this->tenant = Tenant::create(['name' => 'Acme', 'user_id' => $this->owner->getKey()]);
    $this->tenant->addUser($this->member, TestRole::Editor);

    $this->actingAs($this->owner);
});

it('lists the owner, the members and the open invitations as one table', function (): void {
    $this->tenant->tenantInvitations()->create([
        'email' => 'eingeladen@example.test',
        'role' => TestRole::Viewer->value,
    ]);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertOk()
        ->assertSee('Olga Owner')
        ->assertSee('Eigentümer')
        ->assertSee('Mira Member')
        ->assertSee('Editor')
        ->assertSee('eingeladen@example.test')
        ->assertSee('Eingeladen', escape: false);
});

it('marks an invitation past its expiry as expired', function (): void {
    $this->tenant->tenantInvitations()->create([
        'email' => 'alt@example.test',
        'expires_at' => Carbon::now()->subDay(),
    ]);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertSee('Einladung abgelaufen');
});

it('leaves an accepted invitation out of the access list', function (): void {
    $this->tenant->tenantInvitations()->create([
        'email' => 'angenommen@example.test',
        'accepted_at' => Carbon::now(),
    ]);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertDontSee('angenommen@example.test');
});

/**
 * A role dropped from the enum leaves its value behind in the pivot. The table
 * is the first place that shows up, and it must render rather than fatal.
 */
it('renders a member whose stored role no longer exists', function (): void {
    $this->tenant->users()->updateExistingPivot($this->member->getKey(), ['role' => 'gone']);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant->fresh()])
        ->assertOk()
        ->assertSee('Mira Member');
});

it('renders an invitation whose stored role no longer exists, also when the model casts it', function (): void {
    config()->set('tenant-access.models.invitation', CastingInvitation::class);

    $this->tenant->tenantInvitations()->create(['email' => 'eingeladen@example.test', 'role' => TestRole::Viewer])
        ->newQuery()->toBase()->update(['role' => 'gone']);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertOk()
        ->assertSee('eingeladen@example.test')
        ->assertSee('Mira Member');
});

function denyEverything(): void
{
    Gate::define('inviteMembers', fn (): bool => false);
    Gate::define('manageMembers', fn (): bool => false);
    Gate::define('assignMembers', fn (): bool => false);
}

function allowEverything(): void
{
    Gate::define('inviteMembers', fn (): bool => true);
    Gate::define('manageMembers', fn (): bool => true);
    Gate::define('assignMembers', fn (): bool => true);
}

it('hides every action from somebody with no rights on the tenant', function (): void {
    denyEverything();
    $this->actingAs($this->member);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertOk()
        ->assertActionHidden(TestAction::make('invite')->table())
        ->assertActionHidden(TestAction::make('assignDirectly')->table())
        ->assertActionHidden(TestAction::make('changeRole')->table('member-'.$this->member->getKey()))
        ->assertActionHidden(TestAction::make('remove')->table('member-'.$this->member->getKey()));
});

it('shows invite and direct assignment to somebody who may use them', function (): void {
    allowEverything();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertActionVisible(TestAction::make('invite')->table())
        ->assertActionVisible(TestAction::make('assignDirectly')->table())
        ->assertActionVisible(TestAction::make('changeRole')->table('member-'.$this->member->getKey()));
});

/**
 * Filament resolves an action by name through the component as well as through
 * the table — `mountAction('invite')` looks for an `inviteAction()` method.
 * An action whose authorization sat outside its builder would be reachable
 * that way with a crafted Livewire call. None of them may resolve like that,
 * and none may run for somebody the policy refuses, whichever way it is asked.
 */
it('cannot be reached by name outside the table', function (string $name): void {
    allowEverything();

    $component = Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant]);

    expect($component->instance()->getAction($name))->toBeNull();
})->with(['invite', 'assignDirectly', 'changeRole', 'remove', 'resend', 'cancelInvitation']);

/**
 * The request a crafted client would send: mount the table action by hand,
 * fill its form, submit. Filament's own test helpers refuse a hidden action
 * before sending anything, so they cannot prove the server refuses it too.
 */
it('refuses a hand-crafted direct assignment for somebody the policy refuses', function (): void {
    denyEverything();
    $this->actingAs($this->member);

    $stranger = User::create(['email' => 'fremd@example.test']);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->call('mountAction', 'assignDirectly', [], ['table' => true])
        ->set('mountedActions.0.data.user_ids', [$stranger->getKey()])
        ->set('mountedActions.0.data.role', TestRole::Admin->value)
        ->call('callMountedAction');

    expect($this->tenant->fresh()->hasUser($stranger))->toBeFalse();
});

it('refuses a hand-crafted invitation for somebody the policy refuses', function (): void {
    denyEverything();
    $this->actingAs($this->member);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->call('mountAction', 'invite', [], ['table' => true])
        ->set('mountedActions.0.data.email', 'eindringling@example.test')
        ->set('mountedActions.0.data.role', TestRole::Admin->value)
        ->call('callMountedAction');

    expect($this->tenant->tenantInvitations()->count())->toBe(0);
});

/** Same request, but for the name-convention route instead of the table. */
it('refuses a hand-crafted mount by bare name', function (): void {
    allowEverything();
    Gate::define('assignMembers', fn (): bool => false);
    $this->actingAs($this->member);

    $stranger = User::create(['email' => 'fremd@example.test']);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->call('mountAction', 'assignDirectly')
        ->set('mountedActions.0.data.user_ids', [$stranger->getKey()])
        ->set('mountedActions.0.data.role', TestRole::Admin->value)
        ->call('callMountedAction');

    expect($this->tenant->fresh()->hasUser($stranger))->toBeFalse();
});

it('adds an existing account directly, with no invitation', function (): void {
    Gate::define('assignMembers', fn (): bool => true);

    $existing = User::create(['email' => 'schon-da@example.test', 'name' => 'Sven Schon']);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->callAction(TestAction::make('assignDirectly')->table(), [
            'user_ids' => [$existing->getKey()],
            'role' => TestRole::Viewer->value,
        ])
        ->assertHasNoFormErrors()
        ->assertSee('Sven Schon')
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);

    expect($this->tenant->fresh()->memberRole($existing))->toBe(TestRole::Viewer)
        // The point of the feature: access without a mail in anyone's inbox.
        ->and($this->tenant->tenantInvitations()->count())->toBe(0);
});

it('lists every tenant a user owns or belongs to', function (): void {
    $other = Tenant::create(['name' => 'Globex']);
    $other->addUser($this->member, TestRole::Viewer);

    Livewire::test(UserTenantsTable::class, ['record' => $this->member])
        ->assertOk()
        ->assertSee('Acme')
        ->assertSee('Globex')
        ->assertSee('Editor')
        ->assertSee('Viewer');
});

it('separates the tenants a user owns from the ones they joined', function (): void {
    Livewire::test(UserTenantsTable::class, ['record' => $this->owner])
        ->assertOk()
        ->assertSee('Acme')
        ->assertSee('Eigentümer');
});

/**
 * The table shows a change in the response that made it. A row action resolves
 * its record through the table's rows, and Filament keeps those rows for the
 * rest of the request — so the rows from before the change used to be rendered
 * again, and a new role, a removed member or a withdrawn invitation only
 * showed after a reload.
 */
it('changes a member role from the access table', function (): void {
    allowEverything();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertDontSee(TestRole::Admin->label())
        ->callAction(TestAction::make('changeRole')->table('member-'.$this->member->getKey()), [
            'role' => TestRole::Admin->value,
        ])
        ->assertSee(TestRole::Admin->label())
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);

    expect($this->tenant->fresh()->memberRole($this->member))->toBe(TestRole::Admin);
});

it('removes a member from the access table', function (): void {
    allowEverything();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertSee('Mira Member')
        ->callAction(TestAction::make('remove')->table('member-'.$this->member->getKey()))
        ->assertDontSee('Mira Member')
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);

    expect($this->tenant->fresh()->hasUser($this->member))->toBeFalse();
});

it('withdraws an invitation from the access table', function (): void {
    allowEverything();

    $invitation = $this->tenant->tenantInvitations()->create(['email' => 'weg@example.test']);

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertSee('weg@example.test')
        ->callAction(TestAction::make('cancelInvitation')->table('invitation-'.$invitation->getKey()))
        ->assertDontSee('weg@example.test')
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);

    expect($this->tenant->tenantInvitations()->count())->toBe(0);
});

it('shows a new invitation and tells the page', function (): void {
    allowEverything();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->callAction(TestAction::make('invite')->table(), [
            'email' => 'neu@example.test',
            'role' => TestRole::Viewer->value,
        ])
        ->assertSee('neu@example.test')
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);
});

it('refuses an address with markup, which the email rule lets through quoted', function (): void {
    allowEverything();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->callAction(TestAction::make('invite')->table(), [
            'email' => '"<a href=https://evil.example/login>Sign in again</a>"@example.test',
            'role' => TestRole::Viewer->value,
        ])
        ->assertHasActionErrors(['email' => 'not_regex']);

    expect($this->tenant->tenantInvitations()->count())->toBe(0);
});

it('tells the page when a user joins, changes role in or leaves a tenant', function (): void {
    allowEverything();

    $other = Tenant::create(['name' => 'Globex']);

    Livewire::test(UserTenantsTable::class, ['record' => $this->member])
        ->callAction(TestAction::make('assign')->table(), [
            'tenant_ids' => [$other->getKey()],
            'role' => TestRole::Viewer->value,
            'mode' => 'direct',
        ])
        ->assertSee('Globex')
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);

    Livewire::test(UserTenantsTable::class, ['record' => $this->member])
        ->callAction(TestAction::make('changeRole')->table((string) $other->getKey()), [
            'role' => TestRole::Admin->value,
        ])
        ->assertSee(TestRole::Admin->label())
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);

    Livewire::test(UserTenantsTable::class, ['record' => $this->member])
        ->callAction(TestAction::make('remove')->table((string) $other->getKey()))
        ->assertDontSee('Globex')
        ->assertDispatched(TenantAccess::ACCESS_CHANGED_EVENT);
});

it('offers no role change or removal on the owner row', function (): void {
    allowEverything();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertActionHidden(TestAction::make('changeRole')->table('owner-'.$this->owner->getKey()))
        ->assertActionHidden(TestAction::make('remove')->table('owner-'.$this->owner->getKey()));
});

it('assigns a user to another tenant from the user form', function (): void {
    allowEverything();

    $other = Tenant::create(['name' => 'Globex']);

    Livewire::test(UserTenantsTable::class, ['record' => $this->member])
        ->callAction(TestAction::make('assign')->table(), [
            'tenant_ids' => [$other->getKey()],
            'role' => TestRole::Viewer->value,
            'mode' => 'direct',
        ]);

    expect($other->fresh()->memberRole($this->member))->toBe(TestRole::Viewer);
});

it('refuses a hand-crafted user-form assignment for somebody the policy refuses', function (): void {
    denyEverything();
    $this->actingAs($this->member);

    $other = Tenant::create(['name' => 'Globex']);

    Livewire::test(UserTenantsTable::class, ['record' => $this->member])
        ->assertActionHidden(TestAction::make('assign')->table())
        ->call('mountAction', 'assign', [], ['table' => true])
        ->set('mountedActions.0.data.tenant_ids', [$other->getKey()])
        ->set('mountedActions.0.data.role', TestRole::Admin->value)
        ->set('mountedActions.0.data.mode', 'direct')
        ->call('callMountedAction');

    expect($other->fresh()->hasUser($this->member))->toBeFalse();
});

it('cannot reach the user-form actions by name outside the table', function (string $name): void {
    allowEverything();

    $component = Livewire::test(UserTenantsTable::class, ['record' => $this->member]);

    expect($component->instance()->getAction($name))->toBeNull();
})->with(['assign', 'changeRole', 'remove']);

/**
 * The picker searches whatever columns the application names. An install that
 * stores `firstname`/`lastname` instead of `name` must not hit a missing column
 * the moment somebody types — and must still find people by either part.
 */
it('searches the user picker on the configured columns only', function (): void {
    config()->set('tenant-access.users.search_columns', ['email']);
    config()->set('tenant-access.users.order_by', ['email']);

    User::create(['email' => 'zora@example.test', 'name' => 'Zora']);
    User::create(['email' => 'anton@example.test', 'name' => 'Anton']);

    $component = Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])->instance();

    $search = fn (?string $term, array $ids = []): array => (fn () => $this->assignableUserOptions($term, $ids))
        ->call($component);

    expect(array_values($search('zora')))->toBe(['Zora (zora@example.test)'])
        // Owner and existing members are never offered again.
        ->and($search('example.test'))->not->toContain('Olga Owner (owner@example.test)')
        ->and($search('example.test'))->not->toContain('Mira Member (member@example.test)')
        ->and(array_values($search('example.test')))->toBe([
            'Anton (anton@example.test)',
            'Zora (zora@example.test)',
        ]);
});
