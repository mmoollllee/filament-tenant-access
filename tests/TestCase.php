<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Livewire\LivewireServiceProvider;
use Mmoollllee\FilamentTenantAccess\TenantAccessServiceProvider;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\Tenant;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestPanelProvider;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\TestRole;
use Mmoollllee\FilamentTenantAccess\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        // Filament\Support MUST register before Livewire: it rebinds Livewire's
        // DataStore with a plain bind(). Registered the other way round, that bind
        // replaces Livewire's shared instance and every store() write is lost —
        // the first symptom is a null error bag on render. Composer discovery in a
        // real application orders filament/* before livewire/* anyway.
        return [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            LivewireServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            TenantAccessServiceProvider::class,
            TestPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:2fl+Ktvkfl+Fuz4Qp/A75G2RTiWVA/ZoKZvp6fiiM10=');
        $app['config']->set('app.locale', 'de');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('tenant-access.models.tenant', Tenant::class);
        $app['config']->set('tenant-access.models.user', User::class);
        $app['config']->set('tenant-access.role', TestRole::class);
        $app['config']->set('tenant-access.default_role', TestRole::Editor->value);
        $app['config']->set('tenant-access.terms.singular', 'Team');
        $app['config']->set('tenant-access.terms.plural', 'Teams');
    }

    protected function defineDatabaseMigrations(): void
    {
        $schema = $this->app['db']->connection()->getSchemaBuilder();

        $schema->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->unsignedBigInteger('current_tenant_id')->nullable();
            $table->timestamps();
        });

        $schema->create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->timestamps();
            // Read only by SoftDeletingTenant.
            $table->softDeletes();
        });

        $schema->create('tenant_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role')->nullable();
            // A membership attribute, used where `membership.attributes` names it.
            $table->boolean('receives_digest')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
        });

        $schema->create('tenant_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('email');
            $table->string('role')->nullable();
            $table->string('token', 80)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedBigInteger('invited_by_user_id')->nullable();
            $table->boolean('receives_digest')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'email']);
        });
    }
}
