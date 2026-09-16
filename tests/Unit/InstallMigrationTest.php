<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The published migration has two starting points — no table, or the plain
 * (tenant_id, email, role) table older installs carry — and has to be
 * reversible from both. It runs against the real schema builder here, so a
 * wrongly named index shows up as the error it would be on a real database.
 */
function installMigration(): object
{
    return require dirname(__DIR__, 2).'/database/migrations/install_tenant_access.php.stub';
}

function hasIndexNamed(string $table, string $name): bool
{
    return collect(Schema::getIndexes($table))->contains(fn (array $index): bool => $index['name'] === $name);
}

beforeEach(function (): void {
    Schema::dropIfExists('tenant_invitations');
});

it('creates the table from nothing and removes its columns again', function (): void {
    $migration = installMigration();

    $migration->up();

    expect(Schema::hasColumns('tenant_invitations', ['token', 'expires_at', 'accepted_at', 'invited_by_user_id']))->toBeTrue()
        ->and(hasIndexNamed('tenant_invitations', 'tenant_invitations_token_unique'))->toBeTrue();

    $migration->down();

    expect(Schema::hasColumn('tenant_invitations', 'token'))->toBeFalse()
        ->and(Schema::hasColumn('tenant_invitations', 'invited_by_user_id'))->toBeFalse();
});

it('upgrades a plain invitations table in place and backfills its rows', function (): void {
    Schema::create('tenant_invitations', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('tenant_id');
        $table->string('email');
        $table->string('role')->nullable();
        $table->timestamps();
        $table->unique(['tenant_id', 'email']);
    });

    $sentLongAgo = Carbon::parse('2025-11-13 15:43:14');

    DB::table('tenant_invitations')->insert([
        ['tenant_id' => 1, 'email' => 'alt@example.test', 'role' => 'admin', 'created_at' => $sentLongAgo, 'updated_at' => $sentLongAgo],
        ['tenant_id' => 1, 'email' => 'neu@example.test', 'role' => 'viewer', 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()],
    ]);

    $migration = installMigration();
    $migration->up();

    $rows = DB::table('tenant_invitations')->orderBy('id')->get();

    expect($rows->pluck('token')->filter()->unique())->toHaveCount(2)
        // Expiry counts from when the invitation went out, not from the upgrade —
        // an invitation from last year must not come back to life.
        ->and(Carbon::parse($rows[0]->expires_at)->toDateString())->toBe($sentLongAgo->copy()->addDays(14)->toDateString())
        ->and(Carbon::parse($rows[1]->expires_at)->isFuture())->toBeTrue()
        ->and(hasIndexNamed('tenant_invitations', 'tenant_invitations_token_unique'))->toBeTrue();

    $migration->down();

    expect(Schema::hasColumn('tenant_invitations', 'token'))->toBeFalse()
        ->and(DB::table('tenant_invitations')->count())->toBe(2);
});

it('can run twice without failing', function (): void {
    $migration = installMigration();

    $migration->up();
    $migration->up();

    expect(Schema::hasColumn('tenant_invitations', 'token'))->toBeTrue();
});
