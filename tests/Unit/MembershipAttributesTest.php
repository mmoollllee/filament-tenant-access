<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\UserTenantsTable;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * Columns a membership carries beside its role — here `receives_digest`, on
 * the pivot and on the invitation alike. They travel with the role: set when
 * a membership is handed out, handed over by an accepted invitation, changed
 * with the role, and shown in both tables.
 */
beforeEach(function (): void {
    config()->set('tenant-access.membership.attributes', ['receives_digest']);

    TenantAccess::membershipFieldsUsing(fn (): array => [
        Toggle::make('receives_digest')->default(true),
    ]);
    TenantAccess::membershipColumnsUsing(fn (Closure $valueOf): array => [
        TextColumn::make('receives_digest')
            ->state(fn (mixed $record): string => match ($valueOf($record, 'receives_digest')) {
                null => 'digest: owner',
                0, false, '0' => 'digest: off',
                default => 'digest: on',
            }),
    ]);

    Gate::define('inviteMembers', fn (): bool => true);
    Gate::define('manageMembers', fn (): bool => true);
    Gate::define('assignMembers', fn (): bool => true);

    $this->owner = User::create(['email' => 'owner@example.test', 'name' => 'Olga Owner']);
    $this->tenant = Tenant::create(['name' => 'Acme', 'user_id' => $this->owner->getKey()]);
    $this->actingAs($this->owner);
});

it('writes the attributes it is given and keeps them when a member is added again', function (): void {
    $user = User::create(['email' => 'm@example.test']);

    $this->tenant->addUser($user, TestRole::Viewer, ['receives_digest' => false]);
    $this->tenant->addUser($user, TestRole::Editor);

    $membership = digestMembership($this->tenant, $user);

    expect($membership->role)->toBe(TestRole::Editor->value)
        ->and((bool) $membership->receives_digest)->toBeFalse();
});

it('hands the attributes of an invitation over on acceptance', function (): void {
    $invitation = $this->tenant->tenantInvitations()->create([
        'email' => 'neu@example.test',
        'role' => TestRole::Viewer->value,
        'receives_digest' => false,
    ]);
    $user = User::create(['email' => 'neu@example.test']);

    $invitation->accept($user);

    expect((bool) digestMembership($this->tenant, $user)->receives_digest)->toBeFalse();
});

it('asks for the attributes when inviting and stores them on the invitation', function (): void {
    Mail::fake();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->callAction(TestAction::make('invite')->table(), [
            'email' => 'neu@example.test',
            'role' => TestRole::Viewer->value,
            'receives_digest' => false,
        ])
        ->assertHasNoFormErrors()
        ->assertSee('digest: off');

    expect(TenantInvitation::query()->sole()->receives_digest)->toBeFalsy();
});

it('assigns, changes and shows the attributes in the access table', function (): void {
    $existing = User::create(['email' => 'da@example.test', 'name' => 'Dora Da']);

    $table = Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->callAction(TestAction::make('assignDirectly')->table(), [
            'user_ids' => [$existing->getKey()],
            'role' => TestRole::Viewer->value,
            'receives_digest' => false,
        ])
        ->assertHasNoFormErrors()
        ->assertSee('digest: owner')
        ->assertSee('digest: off');

    $table->mountAction(TestAction::make('changeRole')->table('member-'.$existing->getKey()))
        ->assertSchemaStateSet(['role' => TestRole::Viewer->value, 'receives_digest' => false])
        ->fillForm(['role' => TestRole::Editor->value, 'receives_digest' => true])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertSee('digest: on');

    $membership = digestMembership($this->tenant, $existing);

    expect($membership->role)->toBe(TestRole::Editor->value)
        ->and((bool) $membership->receives_digest)->toBeTrue();
});

it('carries the attributes through the user form, by invitation and directly', function (): void {
    Mail::fake();
    $user = User::create(['email' => 'u@example.test']);
    $invited = Tenant::create(['name' => 'Globex']);
    $joined = Tenant::create(['name' => 'Initech']);

    Livewire::test(UserTenantsTable::class, ['record' => $user])
        ->callAction(TestAction::make('assign')->table(), [
            'tenant_ids' => [$invited->getKey()],
            'role' => TestRole::Viewer->value,
            'mode' => 'invite',
            'receives_digest' => false,
        ])
        ->callAction(TestAction::make('assign')->table(), [
            'tenant_ids' => [$joined->getKey()],
            'role' => TestRole::Viewer->value,
            'mode' => 'direct',
            'receives_digest' => false,
        ])
        ->assertSee('digest: off');

    expect($invited->tenantInvitations()->sole()->receives_digest)->toBeFalsy()
        ->and((bool) digestMembership($joined, $user)->receives_digest)->toBeFalse();

    Livewire::test(UserTenantsTable::class, ['record' => $user->fresh()])
        ->mountAction(TestAction::make('changeRole')->table($joined))
        ->assertSchemaStateSet(['receives_digest' => false])
        ->fillForm(['role' => TestRole::Viewer->value, 'receives_digest' => true])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect((bool) digestMembership($joined, $user)->receives_digest)->toBeTrue();
});

/**
 * Every membership check loads the plain relation. It reads the role only, so
 * a request keeps working while a newly added attribute column is not there
 * yet — the minute between a deploy and its migration.
 */
it('keeps the membership checks off the attribute columns', function (): void {
    $user = User::create(['email' => 'm@example.test']);
    $this->tenant->addUser($user, TestRole::Viewer);

    Schema::table('tenant_user', fn (Blueprint $table) => $table->dropColumn('receives_digest'));

    expect($user->fresh()->belongsToTenant($this->tenant))->toBeTrue()
        ->and($user->fresh()->tenantRole($this->tenant))->toBe(TestRole::Viewer)
        ->and($this->tenant->fresh()->hasUser($user))->toBeTrue();
});

function digestMembership(Tenant $tenant, User $user): object
{
    return TenantAccess::withMembershipAttributes($tenant->users())->whereKey($user->getKey())->sole()->membership;
}
