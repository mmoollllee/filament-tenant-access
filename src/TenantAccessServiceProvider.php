<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\UserTenantsTable;
use Mmoollllee\FilamentTenantAccess\Http\Controllers\AcceptTenantInvitationController;

class TenantAccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/tenant-access.php', 'tenant-access');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'tenant-access');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'tenant-access');

        $this->registerRoutes();
        $this->registerLivewireComponents();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/tenant-access.php' => config_path('tenant-access.php'),
            ], 'tenant-access-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/tenant-access'),
            ], 'tenant-access-lang');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/tenant-access'),
            ], 'tenant-access-views');

            $this->publishMigrations();

            $this->publishes([
                __DIR__.'/../.ai/guidelines/filament-tenant-access.md' => base_path('.ai/guidelines/filament-tenant-access.md'),
            ], 'tenant-access-ai-guidelines');
        }
    }

    /**
     * The accept endpoint. Registered here rather than left to the application
     * because {@see Models\TenantInvitation::acceptUrl()} signs URLs against
     * this exact route name — an application that re-declared it would produce
     * links its own router rejects.
     */
    protected function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware((array) config('tenant-access.invitations.middleware', ['web', 'signed', 'throttle:30,1,tenant-access-accept']))
            ->get(
                (string) config('tenant-access.invitations.path', 'tenant-invitations/{token}/accept'),
                AcceptTenantInvitationController::class,
            )
            ->name('tenant-access.invitations.accept');
    }

    /**
     * Aliased so the components survive being referenced from a cached
     * Filament schema, where Livewire resolves them by name rather than class.
     */
    protected function registerLivewireComponents(): void
    {
        if (! class_exists(Livewire::class)) {
            return;
        }

        Livewire::component('tenant-access-table', TenantAccessTable::class);
        Livewire::component('user-tenants-table', UserTenantsTable::class);
    }

    /**
     * One migration, published with a fresh timestamp so it sorts after the
     * application's own tenant tables. It creates `tenant_invitations` when it
     * is missing and only adds what is missing when it is not — installs that
     * already carry a plain (tenant_id, email, role) table are the common case.
     */
    protected function publishMigrations(): void
    {
        $this->publishes([
            __DIR__.'/../database/migrations/install_tenant_access.php.stub' => database_path(
                'migrations/'.date('Y_m_d_His').'_install_tenant_access.php',
            ),
        ], 'tenant-access-migrations');
    }
}
