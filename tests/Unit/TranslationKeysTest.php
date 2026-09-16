<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * Every key the code asks for has to exist in every shipped locale.
 *
 * A missing key does not fail anywhere in Laravel — `__()` returns the key
 * itself — so a table heading quietly renders as `tenant-access::default.
 * access.heading` and only a human notices. This test is the thing that
 * notices, and it reads the keys out of the source rather than a hand-kept
 * list, so a new string cannot be added without its translations.
 */

/**
 * @return array<int, string>
 */
function translationKeysUsedInSource(): array
{
    $keys = [];

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src'),
    );

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all(
            "/TenantAccess::trans\(\s*'([a-z0-9_.]+)'/i",
            (string) file_get_contents($file->getPathname()),
            $matches,
        );

        // A key ending in a dot is the literal half of one composed at runtime
        // (`'…assign.'.$mode.'_'.$count`); the full keys are listed below.
        $keys = [...$keys, ...array_filter(
            $matches[1],
            fn (string $key): bool => ! str_ends_with($key, '.'),
        )];
    }

    // Composed at runtime from a mode and a count, so the literal never
    // appears in the source — and the default noun, which TenantAccess::term()
    // reads through __() when the application names none.
    $keys = [...$keys, ...[
        'terms.singular',
        'terms.plural',
        'user_tenants.assign.assigned_one',
        'user_tenants.assign.assigned_many',
        'user_tenants.assign.invited_one',
        'user_tenants.assign.invited_many',
        'access.assign.done_one',
        'access.assign.done_many',
        'access.description',
        'access.description_without_owner',
    ]];

    return array_values(array_unique($keys));
}

it('finds the strings it is meant to check', function (): void {
    expect(translationKeysUsedInSource())->not->toBeEmpty()
        ->toContain('access.heading');
});

it('has every used key in every locale', function (string $locale): void {
    $strings = require dirname(__DIR__, 2)."/lang/{$locale}/default.php";

    $missing = array_values(array_filter(
        translationKeysUsedInSource(),
        fn (string $key): bool => ! Arr::has($strings, $key),
    ));

    expect($missing)->toBe([], "Fehlende Keys in lang/{$locale}: ".implode(', ', $missing));
})->with(['de', 'en']);

it('keeps both locales structurally identical', function (): void {
    $de = Arr::dot(require dirname(__DIR__, 2).'/lang/de/default.php');
    $en = Arr::dot(require dirname(__DIR__, 2).'/lang/en/default.php');

    expect(array_keys($de))->toBe(array_keys($en));
});

/**
 * Sentences carrying the tenant noun must use the `:tenant` placeholder, or
 * the wording is pinned to the default vocabulary and "Mandant" shows up in an
 * install that calls them "Firma". Only `terms` names the noun itself.
 */
it('names the tenant only through the placeholder', function (string $locale, string $noun): void {
    $strings = Arr::except(
        Arr::dot(require dirname(__DIR__, 2)."/lang/{$locale}/default.php"),
        ['terms.singular', 'terms.plural'],
    );

    $hardcoded = array_keys(array_filter(
        $strings,
        fn (string $value): bool => (bool) preg_match('/(?<!:)\b'.$noun.'/iu', $value),
    ));

    expect($hardcoded)->toBe([]);
})->with([
    'German' => ['de', 'Mandant'],
    'English' => ['en', 'Tenant'],
]);

it('uses the shipped noun when the application names none', function (): void {
    config(['tenant-access.terms' => ['singular' => null, 'plural' => null]]);

    expect(TenantAccess::term('singular'))->toBe('Mandant')
        ->and(TenantAccess::term('plural'))->toBe('Mandanten');

    app()->setLocale('en');

    expect(TenantAccess::term('singular'))->toBe('Tenant')
        ->and(TenantAccess::term('plural'))->toBe('Tenants');
});

it('uses the noun the application names', function (): void {
    expect(TenantAccess::term('singular'))->toBe('Team')
        ->and(TenantAccess::term('plural'))->toBe('Teams');
});
