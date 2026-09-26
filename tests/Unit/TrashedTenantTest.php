<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\UserTenantsTable;
use Mmoollllee\FilamentTenantAccess\Support\PendingInvitation;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\SoftDeletingTenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * Nobody joins a tenant in the trash: its members could not reach it, and a
 * membership granted now would outlive a restore nobody decided on.
 */
beforeEach(function (): void {
    config()->set('tenant-access.models.tenant', SoftDeletingTenant::class);

    Gate::define('inviteMembers', fn (): bool => true);
    Gate::define('manageMembers', fn (): bool => true);
    Gate::define('assignMembers', fn (): bool => true);

    $this->admin = User::create(['email' => 'admin@example.test', 'name' => 'Ada Admin']);
    $this->tenant = SoftDeletingTenant::create(['name' => 'Weg', 'user_id' => $this->admin->getKey()]);
    $this->invitation = $this->tenant->tenantInvitations()->create(['email' => 'neu@example.test', 'role' => 'viewer']);
    $this->tenant->delete();
    $this->actingAs($this->admin);
});

it('offers no invitation or assignment for it, but still the withdrawal of an open one', function (): void {
    $row = 'invitation-'.$this->invitation->getKey();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->assertActionHidden(TestAction::make('invite')->table())
        ->assertActionHidden(TestAction::make('assignDirectly')->table())
        ->assertActionHidden(TestAction::make('resend')->table($row))
        ->assertActionVisible(TestAction::make('cancelInvitation')->table($row));
});

it('refuses a hand-crafted invitation into it', function (): void {
    Mail::fake();

    Livewire::test(TenantAccessTable::class, ['tenant' => $this->tenant])
        ->call('mountAction', 'invite', [], ['table' => true])
        ->set('mountedActions.0.data.email', 'noch-einer@example.test')
        ->set('mountedActions.0.data.role', TestRole::Viewer->value)
        ->call('callMountedAction');

    expect($this->tenant->tenantInvitations()->count())->toBe(1);
    Mail::assertNothingOutgoing();
});

it('leaves it out of the tenants a user can be assigned to', function (): void {
    $user = User::create(['email' => 'u@example.test']);

    Livewire::test(UserTenantsTable::class, ['record' => $user])
        ->callAction(TestAction::make('assign')->table(), [
            'tenant_ids' => [$this->tenant->getKey()],
            'role' => TestRole::Viewer->value,
            'mode' => 'direct',
        ]);

    expect(SoftDeletingTenant::withTrashed()->find($this->tenant->getKey())->hasUser($user))->toBeFalse();
});

it('finds no pending invitation into it, by token or by a verified address', function (): void {
    $verified = new class(['email' => 'neu@example.test']) extends User implements MustVerifyEmailContract
    {
        use MustVerifyEmail;

        public function hasVerifiedEmail(): bool
        {
            return true;
        }
    };
    $verified->save();

    expect(PendingInvitation::findByToken($this->invitation->token))->toBeNull()
        ->and(PendingInvitation::acceptFor($verified))->toBeNull()
        ->and($this->invitation->fresh()->isAccepted())->toBeFalse();
});
