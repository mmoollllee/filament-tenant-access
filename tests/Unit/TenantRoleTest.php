<?php

declare(strict_types=1);

use Mmoollllee\FilamentTenantAccess\Enums\DefaultTenantRole;
use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\AccessorNamedTenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\BrandedTenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\LowercaseSuperadmin;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;

it('grants an exactly matching permission', function (): void {
    expect(TestRole::Editor->can('tenant:update'))->toBeTrue()
        ->and(TestRole::Editor->can('tenant:delete'))->toBeFalse();
});

it('reads a trailing wildcard as "every verb on this subject"', function (): void {
    expect(TestRole::Editor->can('document:create'))->toBeTrue()
        ->and(TestRole::Editor->can('document:delete'))->toBeTrue()
        ->and(TestRole::Editor->can('invoice:create'))->toBeFalse();
});

it('reads a leading wildcard as "this verb on every subject"', function (): void {
    expect(TestRole::Viewer->can('invoice:view'))->toBeTrue()
        ->and(TestRole::Viewer->can('comment:view'))->toBeTrue()
        ->and(TestRole::Viewer->can('invoice:update'))->toBeFalse();
});

/**
 * `*:view` must not be satisfied by a permission that merely ends in the same
 * letters — the colon is part of the match, or `document:preview` would grant it.
 */
it('anchors a leading wildcard on the separator', function (): void {
    expect(TestRole::Viewer->can('document:preview'))->toBeFalse();
});

it('grants everything to a bare wildcard', function (): void {
    expect(TestRole::Admin->can('anything:at-all'))->toBeTrue()
        ->and(TestRole::Admin->can('tenant:manage-members'))->toBeTrue();
});

it('grants nothing for an empty permission set', function (): void {
    expect(TestRole::Retired->can('invoice:view'))->toBeFalse();
});

it('offers only assignable roles as select options', function (): void {
    expect(TestRole::options())->toBe([
        'admin' => 'Admin',
        'editor' => 'Editor',
        'viewer' => 'Viewer',
    ]);
});

it('resolves a stored pivot value back into a role', function (): void {
    expect(TenantAccess::role('editor'))->toBe(TestRole::Editor)
        ->and(TenantAccess::role(TestRole::Admin))->toBe(TestRole::Admin);
});

/**
 * A role dropped from the enum leaves its value behind in old pivot rows. The
 * access table renders that as "—"; it must not blow up the whole list.
 */
it('resolves an unknown or empty value to null instead of failing', function (): void {
    expect(TenantAccess::role('does-not-exist'))->toBeNull()
        ->and(TenantAccess::role(''))->toBeNull()
        ->and(TenantAccess::role(null))->toBeNull();
});

it('exposes the configured default role', function (): void {
    expect(TenantAccess::defaultRole())->toBe(TestRole::Editor);
});

it('ships a usable fallback role set', function (): void {
    expect(DefaultTenantRole::Admin->can('whatever:you-like'))->toBeTrue()
        ->and(DefaultTenantRole::Viewer->can('scene:view'))->toBeTrue()
        ->and(DefaultTenantRole::Viewer->can('scene:update'))->toBeFalse()
        ->and(DefaultTenantRole::Editor->can('scene:update'))->toBeTrue()
        ->and(DefaultTenantRole::Editor->can('scene:delete'))->toBeFalse();
});

it('names a tenant by displayName(), then display_name, then name', function (): void {
    $branded = new BrandedTenant(['name' => 'Kunde']);
    $plain = new Tenant(['name' => 'Kunde']);
    $labelled = (new Tenant(['name' => 'kunde']))->forceFill(['display_name' => 'Kunde GmbH']);

    expect(TenantAccess::tenantName($branded))->toBe('Marke Kunde')
        ->and(TenantAccess::tenantName($labelled))->toBe('Kunde GmbH')
        ->and(TenantAccess::tenantName($plain))->toBe('Kunde');
});

/**
 * A display name kept as an Eloquent accessor is a protected `displayName()`
 * method: method_exists() sees it, calling it from outside fails.
 */
it('reads a display name kept as an accessor through the attribute', function (): void {
    expect(TenantAccess::tenantName(new AccessorNamedTenant(['name' => 'Kunde'])))->toBe('Anzeige Kunde');
});

/** PHP method names are case-insensitive — an application may spell it isSuperadmin(). */
it('recognises a super admin regardless of how the method is capitalised', function (): void {
    expect(TenantAccess::isSuperAdmin(new LowercaseSuperadmin))->toBeTrue()
        ->and(TenantAccess::isSuperAdmin(new User))->toBeFalse()
        ->and(TenantAccess::isSuperAdmin(null))->toBeFalse();
});
