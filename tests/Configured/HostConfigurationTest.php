<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Support\TenantInvitations;
use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\BrandedInvitationMail;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * An application that already had invitations before this package: its links
 * live at `/invitations/{token}`, are signed relative to the host, its tenants
 * have members but no owner, and its mail is branded.
 */
it('serves the accept endpoint on the configured path', function (): void {
    expect(Route::getRoutes()->getByName('tenant-access.invitations.accept')?->uri())
        ->toBe('invitations/{token}');
});

/**
 * Links already sitting in inboxes were signed over `/invitations/{token}`.
 * Keeping the path is what keeps them valid.
 */
it('accepts a link signed over the relative path on any host', function (): void {
    $tenant = Tenant::create(['name' => 'Acme']);
    $user = User::create(['email' => 'neu@example.test']);
    $invitation = $tenant->tenantInvitations()->create(['email' => 'neu@example.test', 'role' => 'editor']);

    $path = URL::signedRoute('tenant-access.invitations.accept', ['token' => $invitation->token], $invitation->expires_at, absolute: false);

    $this->actingAs($user)
        ->get('https://kunde.test'.$path)
        ->assertRedirect();

    expect($tenant->fresh()->hasUser($user))->toBeTrue();
});

it('sends the configured mailable', function (): void {
    Mail::fake();

    app(TenantInvitations::class)->invite(Tenant::create(['name' => 'Acme']), 'neu@example.test', TestRole::Editor);

    Mail::assertQueued(BrandedInvitationMail::class);
});

it('lists members without an owner row when tenants have no owner', function (): void {
    Gate::define('manageMembers', fn (): bool => true);

    $admin = User::create(['email' => 'admin@example.test', 'name' => 'Ada Admin']);
    $member = User::create(['email' => 'member@example.test', 'name' => 'Mira Member']);
    // user_id is set, but with no owner column configured it means nothing.
    $tenant = Tenant::create(['name' => 'Acme', 'user_id' => $admin->getKey()]);
    $tenant->addUser($admin, TestRole::Admin);
    $tenant->addUser($member, TestRole::Editor);

    $this->actingAs($admin);

    Livewire::test(TenantAccessTable::class, ['tenant' => $tenant])
        ->assertOk()
        ->assertDontSee('Eigentümer')
        ->assertSee('Ada Admin')
        ->assertSee('Mira Member');

    expect($admin->ownsTenant($tenant))->toBeFalse()
        ->and($tenant->fresh()->allUsers())->toHaveCount(2);
});

/**
 * An administrator who removes or demotes themselves locks themselves out
 * halfway through the click — their own row offers neither.
 */
it('offers no role change or removal on the acting user own row', function (): void {
    Gate::define('manageMembers', fn (): bool => true);

    $admin = User::create(['email' => 'admin@example.test', 'name' => 'Ada Admin']);
    $member = User::create(['email' => 'member@example.test', 'name' => 'Mira Member']);
    $tenant = Tenant::create(['name' => 'Acme']);
    $tenant->addUser($admin, TestRole::Admin);
    $tenant->addUser($member, TestRole::Editor);

    $this->actingAs($admin);

    Livewire::test(TenantAccessTable::class, ['tenant' => $tenant])
        ->assertActionHidden(TestAction::make('remove')->table('member-'.$admin->getKey()))
        ->assertActionHidden(TestAction::make('changeRole')->table('member-'.$admin->getKey()))
        ->assertActionVisible(TestAction::make('remove')->table('member-'.$member->getKey()));
});

it('refuses a hand-crafted removal of the acting user', function (): void {
    Gate::define('manageMembers', fn (): bool => true);

    $admin = User::create(['email' => 'admin@example.test']);
    $tenant = Tenant::create(['name' => 'Acme']);
    $tenant->addUser($admin, TestRole::Admin);

    $this->actingAs($admin);

    Livewire::test(TenantAccessTable::class, ['tenant' => $tenant])
        ->call('mountAction', 'remove', [], ['table' => true, 'recordKey' => 'member-'.$admin->getKey()])
        ->call('callMountedAction');

    expect($tenant->fresh()->hasUser($admin))->toBeTrue();
});

it('resolves models lazily from a registry instead of configuration', function (): void {
    config()->set('tenant-access.models.tenant', 'Nonexistent\\Tenant');
    TenantAccess::resolveTenantModelUsing(fn (): string => Tenant::class);

    expect(TenantAccess::tenantModel())->toBe(Tenant::class);
});
