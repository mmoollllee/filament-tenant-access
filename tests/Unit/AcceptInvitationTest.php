<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\SoftDeletingTenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

/**
 * The accept endpoint over HTTP: the signed link from the mail, for a reader
 * who is signed in, signed out with an account, or has none yet.
 */
function acceptableInvitation(string $email = 'neu@example.test'): TenantInvitation
{
    return Tenant::create(['name' => 'Acme'])->tenantInvitations()->create([
        'email' => $email,
        'role' => TestRole::Editor->value,
    ]);
}

it('accepts for the invited address and says so in a plain status flash too', function (): void {
    $invitation = acceptableInvitation();
    $user = User::create(['email' => 'neu@example.test']);
    TenantAccess::redirectAcceptedUsing(fn (): string => '/willkommen');

    $this->actingAs($user)
        ->get($invitation->acceptUrl())
        ->assertRedirect('/willkommen')
        ->assertSessionHas('status');

    expect($invitation->fresh()->isAccepted())->toBeTrue();
});

it('reads an invitation into a tenant in the trash as missing', function (): void {
    config()->set('tenant-access.models.tenant', SoftDeletingTenant::class);
    $tenant = SoftDeletingTenant::create(['name' => 'Weg']);
    $invitation = $tenant->tenantInvitations()->create(['email' => 'neu@example.test', 'role' => 'editor']);
    $user = User::create(['email' => 'neu@example.test']);
    $tenant->delete();

    $this->actingAs($user)->get($invitation->acceptUrl())->assertNotFound();

    expect($invitation->fresh()->isAccepted())->toBeFalse()
        ->and($tenant->fresh()->hasUser($user))->toBeFalse();
});

it('sends a signed-out reader with an account to the application\'s own login', function (): void {
    $invitation = acceptableInvitation('da@example.test');
    $account = User::create(['email' => 'da@example.test']);
    TenantAccess::resolveAuthUrlsUsing(function (TenantInvitation $given, ?User $found) use ($invitation, $account): array {
        expect($given->is($invitation))->toBeTrue()
            ->and($found?->is($account))->toBeTrue();

        return ['login' => '/anmelden', 'registration' => '/registrieren'];
    });

    $link = $invitation->acceptUrl();

    $this->get($link)
        ->assertRedirect('/anmelden')
        ->assertSessionHas('url.intended', $link);
});

it('sends a reader without an account to the application\'s own registration, with the token in the session only', function (): void {
    $invitation = acceptableInvitation();
    TenantAccess::resolveAuthUrlsUsing(fn (): array => ['registration' => '/registrieren']);

    $response = $this->get($invitation->acceptUrl());

    $response->assertRedirect('/registrieren')
        ->assertSessionHas(TenantInvitation::SESSION_TOKEN_KEY, $invitation->token);

    // The credential stays out of the URL, the log line and the referrer.
    expect($response->headers->get('Location'))->not->toContain($invitation->token);
});

it('falls back to the auth panel when the application names no page', function (): void {
    $invitation = acceptableInvitation('da@example.test');
    User::create(['email' => 'da@example.test']);
    TenantAccess::resolveAuthUrlsUsing(fn (): ?array => null);

    $response = $this->get($invitation->acceptUrl());

    expect($response->headers->get('Location'))->toEndWith('/app/login');
});

it('rate limits the accept endpoint on a key of its own', function (): void {
    expect(Route::getRoutes()->getByName('tenant-access.invitations.accept')->gatherMiddleware())
        ->toContain('throttle:30,1,tenant-access-accept');
});
