<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Filament\Livewire;

use Filament\Tables\Table;
use Filament\Tables\TableComponent;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantOwner;
use Mmoollllee\FilamentTenantAccess\Filament\Concerns\InteractsWithTenantAccessTable;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The access list of one tenant as a component of its own, for embedding in a
 * form — typically the tenant's settings page:
 *
 *     Livewire::make(TenantAccessTable::class, fn (?Model $record) => ['tenant' => $record])
 *
 * All behaviour lives in {@see InteractsWithTenantAccessTable}; this class only
 * gives it a heading and puts "invite" and "add directly" above the table.
 */
class TenantAccessTable extends TableComponent
{
    use InteractsWithTenantAccessTable;

    public Model&TenantOwner $tenant;

    public function table(Table $table): Table
    {
        return $this->configureTenantAccessTable($table)
            ->heading(TenantAccess::trans('access.heading'))
            ->description(TenantAccess::trans(
                TenantAccess::ownerColumn() !== null ? 'access.description' : 'access.description_without_owner',
            ))
            ->headerActions([
                $this->makeInviteAction(),
                $this->makeAssignDirectlyAction(),
            ]);
    }

    public function render(): View
    {
        return view('tenant-access::livewire.table');
    }

    protected function getAccessTenant(): (Model&TenantOwner)|null
    {
        return $this->tenant;
    }
}
