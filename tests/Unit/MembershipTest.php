<?php

declare(strict_types=1);

use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

function makeUser(string $email, ?string $name = null): User
{
    return User::create(['email' => $email, 'name' => $name ?? $email]);
}

function makeTenant(string $name, ?User $owner = null): Tenant
{
    return Tenant::create(['name' => $name, 'user_id' => $owner?->getKey()]);
}

it('adds a member with a role', function (): void {
    $owner = makeUser('owner@example.test');
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme', $owner);

    $tenant->addUser($member, TestRole::Editor);

    expect($tenant->fresh()->memberRole($member))->toBe(TestRole::Editor)
        ->and($member->fresh()->belongsToTenant($tenant))->toBeTrue();
});

/**
 * The direct assignment and an accepted invitation both land here, and the
 * same person can arrive twice — a second pivot row would break the unique
 * index and double them in the access list.
 */
it('updates the role instead of creating a second membership', function (): void {
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme');

    $tenant->addUser($member, TestRole::Viewer);
    $tenant->addUser($member, TestRole::Admin);

    expect($tenant->users()->count())->toBe(1)
        ->and($tenant->fresh()->memberRole($member))->toBe(TestRole::Admin);
});

it('removes a member and clears a current-tenant pointer at that tenant', function (): void {
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme');
    $other = makeTenant('Globex');

    $tenant->addUser($member, TestRole::Editor);
    $other->addUser($member, TestRole::Editor);
    $member->switchTenant($tenant);

    $tenant->removeUser($member);

    $member = $member->fresh();

    expect($member->current_tenant_id)->toBeNull()
        ->and($member->belongsToTenant($tenant))->toBeFalse()
        // Removing one membership must not touch the others.
        ->and($member->belongsToTenant($other))->toBeTrue();
});

it('leaves a current-tenant pointer at a different tenant alone', function (): void {
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme');
    $other = makeTenant('Globex');

    $tenant->addUser($member, TestRole::Editor);
    $other->addUser($member, TestRole::Editor);
    $member->switchTenant($other);

    $tenant->removeUser($member);

    expect($member->fresh()->current_tenant_id)->toBe($other->getKey());
});

it('counts the owner as having access without a role', function (): void {
    $owner = makeUser('owner@example.test');
    $tenant = makeTenant('Acme', $owner);

    expect($owner->ownsTenant($tenant))->toBeTrue()
        ->and($owner->belongsToTenant($tenant))->toBeTrue()
        // Ownership is not a role — it outranks every one of them.
        ->and($owner->tenantRole($tenant))->toBeNull()
        ->and($owner->hasTenantPermission($tenant, 'anything:at-all'))->toBeTrue();
});

it('lists owner and members together', function (): void {
    $owner = makeUser('owner@example.test');
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme', $owner);
    $tenant->addUser($member, TestRole::Viewer);

    expect($tenant->fresh()->allUsers()->pluck('email')->sort()->values()->all())
        ->toBe(['member@example.test', 'owner@example.test']);
});

it('matches an existing address case-insensitively', function (): void {
    $member = makeUser('Member@Example.test');
    $tenant = makeTenant('Acme');
    $tenant->addUser($member, TestRole::Viewer);

    expect($tenant->fresh()->hasUserWithEmail('member@example.TEST'))->toBeTrue()
        ->and($tenant->fresh()->hasUserWithEmail(' member@example.test '))->toBeTrue()
        ->and($tenant->fresh()->hasUserWithEmail('other@example.test'))->toBeFalse();
});

it('answers permissions from the member role', function (): void {
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme');
    $tenant->addUser($member, TestRole::Viewer);

    $member = $member->fresh();

    expect($member->hasTenantPermission($tenant, 'invoice:view'))->toBeTrue()
        ->and($member->hasTenantPermission($tenant, 'invoice:update'))->toBeFalse();
});

it('refuses every permission on a tenant the user has nothing to do with', function (): void {
    $member = makeUser('member@example.test');
    $stranger = makeTenant('Initech');

    expect($member->hasTenantPermission($stranger, 'invoice:view'))->toBeFalse()
        ->and($member->tenantRole($stranger))->toBeNull();
});

it('treats a super admin as the owner of every tenant', function (): void {
    $admin = makeUser('root@example.test');
    $admin->superAdmin = true;
    $tenant = makeTenant('Initech');

    expect($admin->ownsTenant($tenant))->toBeTrue()
        ->and($admin->hasTenantPermission($tenant, 'anything:at-all'))->toBeTrue();
});

it('refuses to switch to a tenant the user does not belong to', function (): void {
    $user = makeUser('user@example.test');
    $stranger = makeTenant('Initech');

    expect($user->switchTenant($stranger))->toBeFalse()
        ->and($user->fresh()->current_tenant_id)->toBeNull();
});

it('reports tenant admins by permission, not by role name', function (): void {
    $admin = makeUser('a@example.test');
    $editor = makeUser('e@example.test');
    $tenant = makeTenant('Acme');

    $tenant->addUser($admin, TestRole::Admin);
    $tenant->addUser($editor, TestRole::Editor);

    expect($admin->fresh()->isTenantAdmin($tenant))->toBeTrue()
        ->and($editor->fresh()->isTenantAdmin($tenant))->toBeFalse();
});

it('releases every current-tenant pointer when a tenant is purged', function (): void {
    $owner = makeUser('owner@example.test');
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme', $owner);
    $tenant->addUser($member, TestRole::Editor);
    $member->switchTenant($tenant);

    $tenant->purge();

    expect($member->fresh()->current_tenant_id)->toBeNull()
        ->and(Tenant::find($tenant->getKey()))->toBeNull();
});

/**
 * Foreign keys are not cast: depending on the PDO driver `user_id` and
 * `current_tenant_id` arrive as strings while the model key is an int. The
 * owner must still own their tenant, and removal must still clear the pointer.
 */
it('compares keys regardless of whether the driver returned strings', function (): void {
    $owner = makeUser('owner@example.test');
    $member = makeUser('member@example.test');
    $tenant = makeTenant('Acme', $owner);
    $tenant->addUser($member, TestRole::Editor);

    $tenant->setRawAttributes([...$tenant->getAttributes(), 'user_id' => (string) $owner->getKey()], sync: true);
    $member->forceFill(['current_tenant_id' => (string) $tenant->getKey()]);

    expect($owner->ownsTenant($tenant))->toBeTrue()
        ->and($tenant->hasUser($owner))->toBeTrue()
        ->and(TenantAccess::sameKey(null, null))->toBeFalse();

    $tenant->removeUser($member);

    expect($member->fresh()->current_tenant_id)->toBeNull();
});

/**
 * The invite guard runs on long-lived tenant instances (a panel's current
 * tenant). A member added through another instance must still count.
 */
it('sees a member added through another instance of the tenant', function (): void {
    $tenant = makeTenant('Acme');
    $tenant->loadMissing('users');

    $member = makeUser('spaet@example.test');
    Tenant::find($tenant->getKey())->addUser($member, TestRole::Viewer);

    expect($tenant->hasUserWithEmail('SPAET@example.test'))->toBeTrue();
});
