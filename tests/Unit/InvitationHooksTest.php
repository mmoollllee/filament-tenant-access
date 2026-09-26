<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\Support\PendingInvitation;
use Mmoollllee\FilamentTenantAccess\Support\TenantInvitations;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\BrandedInvitationMail;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\HoldingInvitations;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * What an application changes by binding a subclass of TenantInvitations and
 * of the invitation model: whether and which mail goes out, and what the
 * access list says about an invitation.
 */
it('lets a bound subclass prepare, hold back and choose the mail', function (): void {
    Mail::fake();
    app()->singleton(TenantInvitations::class, HoldingInvitations::class);
    $service = app(TenantInvitations::class);

    $invitation = $service->invite(Tenant::create(['name' => 'Acme']), 'neu@example.test', TestRole::Editor);

    Mail::assertNothingOutgoing();
    expect($invitation->fresh()->receives_digest)->toBeFalsy();

    $service->resend($invitation);

    Mail::assertQueued(BrandedInvitationMail::class, 1);
    expect($service->prepared)->toBe([false, true])
        ->and($invitation->fresh()->receives_digest)->toBeTruthy();
});

it('stores the further columns it is handed', function (): void {
    Mail::fake();

    $invitation = app(TenantInvitations::class)->invite(
        Tenant::create(['name' => 'Acme']),
        'neu@example.test',
        TestRole::Editor,
        attributes: ['receives_digest' => false],
    );

    expect($invitation->fresh()->receives_digest)->toBeFalsy();
});

it('holds back an invitation that says it is held, and says so', function (): void {
    Mail::fake();
    config()->set('tenant-access.models.invitation', HeldInvitation::class);
    Gate::define('inviteMembers', fn (): bool => true);
    $owner = User::create(['email' => 'owner@example.test']);
    $tenant = Tenant::create(['name' => 'Acme', 'user_id' => $owner->getKey()]);
    $this->actingAs($owner);

    Livewire::test(TenantAccessTable::class, ['tenant' => $tenant])
        ->callAction(TestAction::make('invite')->table(), [
            'email' => 'spaeter@example.test',
            'role' => TestRole::Viewer->value,
        ])
        ->assertNotified('Einladung angelegt');

    Mail::assertNothingOutgoing();
    expect($tenant->tenantInvitations()->count())->toBe(1);
});

it('treats the link of a held invitation as missing', function (): void {
    config()->set('tenant-access.models.invitation', HeldInvitation::class);
    $tenant = Tenant::create(['name' => 'Acme']);
    $invitation = $tenant->tenantInvitations()->create(['email' => 'spaeter@example.test', 'role' => 'viewer']);
    $user = User::create(['email' => 'spaeter@example.test']);

    $this->actingAs($user)->get($invitation->acceptUrl())->assertNotFound();

    expect(PendingInvitation::findByToken($invitation->token))->toBeNull()
        ->and($tenant->hasUser($user))->toBeFalse();
});

it('shows the status an invitation gives itself', function (): void {
    $owner = User::create(['email' => 'owner@example.test']);
    $tenant = Tenant::create(['name' => 'Acme', 'user_id' => $owner->getKey()]);
    config()->set('tenant-access.models.invitation', HeldInvitation::class);
    $tenant->tenantInvitations()->create(['email' => 'spaeter@example.test', 'role' => 'viewer']);
    $this->actingAs($owner);

    Livewire::test(TenantAccessTable::class, ['tenant' => $tenant])
        ->assertSee('Geht später raus');
});

class HeldInvitation extends TenantInvitation
{
    public function isHeld(): bool
    {
        return true;
    }

    public function accessStatus(): ?array
    {
        return ['label' => 'Geht später raus', 'color' => 'gray'];
    }
}
