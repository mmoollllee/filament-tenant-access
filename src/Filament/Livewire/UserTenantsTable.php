<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Filament\Livewire;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Tables\TableComponent;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantMember;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantOwner;
use Mmoollllee\FilamentTenantAccess\Filament\Forms\MembershipFields;
use Mmoollllee\FilamentTenantAccess\Support\TenantInvitations;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The same membership seen from the other end: every tenant one user owns or
 * belongs to. Embedded in the user edit form, so an administrator can grant
 * and revoke access without walking to each tenant in turn.
 *
 * Assignment offers both routes in one dialog — attach directly, or send an
 * invitation — because which one is wanted depends on whether the account is
 * the administrator's own colleague or somebody who should confirm first.
 *
 * Authorization is a single `assignMembers` check against the tenant policy,
 * evaluated with a fresh tenant model: the abilities here are global ("may
 * this administrator move accounts between tenants at all?"), not per row.
 */
class UserTenantsTable extends TableComponent
{
    public Model&TenantMember $record;

    public function table(Table $table): Table
    {
        $this->loadMemberships();

        return $table
            ->query(fn (): Builder => $this->tenantsQuery())
            ->heading(TenantAccess::trans('user_tenants.heading'))
            ->description(TenantAccess::trans('user_tenants.description'))
            ->paginated(false)
            ->recordAction(null)
            ->recordUrl(null)
            ->emptyStateHeading(TenantAccess::trans('user_tenants.empty'))
            ->emptyStateIcon(Heroicon::OutlinedRectangleStack)
            ->columns([
                TextColumn::make('name')
                    ->label(TenantAccess::term('singular'))
                    ->searchable(),
                TextColumn::make('relationship')
                    ->label(TenantAccess::trans('fields.relationship'))
                    ->badge()
                    ->state(fn (Model&TenantOwner $record): string => $this->record->ownsTenant($record)
                        ? TenantAccess::trans('roles.owner')
                        : TenantAccess::trans('roles.member'))
                    ->color(fn (Model&TenantOwner $record): string => $this->record->ownsTenant($record) ? 'warning' : 'info'),
                TextColumn::make('role')
                    ->label(TenantAccess::trans('fields.role'))
                    ->badge()
                    ->state(fn (Model&TenantOwner $record): string => $this->record->tenantRole($record)?->label() ?? '—')
                    ->icon(fn (Model&TenantOwner $record) => $this->record->tenantRole($record)?->icon())
                    ->color(fn (Model&TenantOwner $record): string => $this->record->tenantRole($record)?->color() ?? 'gray'),
                ...TenantAccess::membershipColumns(
                    fn (Model $record, string $attribute): mixed => $this->membershipOf($record)[$attribute] ?? null,
                ),
            ])
            ->headerActions([
                $this->makeAssignAction(),
            ])
            ->recordActions([
                $this->makeChangeRoleAction(),
                $this->makeRemoveAction(),
            ]);
    }

    public function render(): View
    {
        return view('tenant-access::livewire.table');
    }

    protected function makeAssignAction(): Action
    {
        return Action::make('assign')
            ->authorize(fn (): bool => $this->canAssign())
            ->label(TenantAccess::trans('user_tenants.assign.label'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('primary')
            ->modalHeading(TenantAccess::trans('user_tenants.assign.heading'))
            ->modalSubmitActionLabel(TenantAccess::trans('user_tenants.assign.submit'))
            ->schema([
                Select::make('tenant_ids')
                    ->label(TenantAccess::term('plural'))
                    ->multiple()
                    ->required()
                    ->minItems(1)
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->assignableTenantOptions($search))
                    ->getOptionLabelsUsing(fn (array $values): array => $this->assignableTenantOptions(ids: $values)),
                MembershipFields::roleSelect(),
                ...TenantAccess::membershipFields(),
                Select::make('mode')
                    ->label(TenantAccess::trans('user_tenants.assign.mode'))
                    ->options([
                        'direct' => TenantAccess::trans('user_tenants.assign.mode_direct'),
                        'invite' => TenantAccess::trans('user_tenants.assign.mode_invite'),
                    ])
                    ->default('direct')
                    ->required()
                    ->native(false),
            ])
            ->action(function (array $data): void {
                $role = TenantAccess::role($data['role']);

                if ($role === null) {
                    return;
                }

                $invite = $data['mode'] === 'invite';
                $attributes = TenantAccess::membershipAttributesFrom($data);

                /** @var Collection<int, Model&TenantOwner> $tenants */
                $tenants = TenantAccess::tenantModel()::query()
                    ->withoutGlobalScopes()
                    ->whereIn('id', $data['tenant_ids'])
                    ->get()
                    // Nobody joins a tenant in the trash.
                    ->reject(fn (Model $tenant): bool => TenantAccess::isTrashed($tenant));

                $held = 0;

                foreach ($tenants as $tenant) {
                    if ($invite) {
                        $held += (int) app(TenantInvitations::class)->invite(
                            $tenant,
                            (string) $this->record->getAttribute('email'),
                            $role,
                            Filament::auth()->user(),
                            $attributes,
                        )->isHeld();

                        continue;
                    }

                    $tenant->addUser($this->record, $role, $attributes);
                }

                $this->loadMemberships();
                $this->dispatch(TenantAccess::ACCESS_CHANGED_EVENT);

                $count = $tenants->count();

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans(
                        'user_tenants.assign.'.($invite ? 'invited' : 'assigned').'_'.($count === 1 ? 'one' : 'many'),
                        ['count' => $count],
                    ))
                    ->body(($invite
                        ? (string) $this->record->getAttribute('email')
                        : TenantAccess::userName($this->record)
                    ).' → '.$tenants->pluck('name')->join(', ')
                        .($held > 0 ? ' '.TenantAccess::trans('user_tenants.assign.held_note', ['count' => $held]) : ''))
                    ->send();
            });
    }

    protected function makeChangeRoleAction(): Action
    {
        return Action::make('changeRole')
            ->authorize(fn (): bool => $this->canAssign())
            ->visible(fn (Model&TenantOwner $record): bool => ! $this->record->ownsTenant($record))
            ->label(TenantAccess::trans('access.change_role.label'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->modalHeading(fn (Model&TenantOwner $record): string => TenantAccess::trans(
                'access.change_role.heading',
                ['name' => (string) $record->getAttribute('name')],
            ))
            ->schema([
                MembershipFields::roleSelect(
                    TenantAccess::trans('access.change_role.field'),
                    useDefault: false,
                    describe: false,
                ),
                ...TenantAccess::membershipFields(),
            ])
            ->fillForm(fn (Model&TenantOwner $record): array => [
                ...$this->membershipOf($record),
                'role' => $this->record->tenantRole($record)?->key(),
            ])
            ->action(function (array $data, Model&TenantOwner $record): void {
                $record->users()->updateExistingPivot($this->record->getKey(), [
                    ...TenantAccess::membershipAttributesFrom($data),
                    'role' => $data['role'],
                ]);
                $this->loadMemberships();
                $this->dispatch(TenantAccess::ACCESS_CHANGED_EVENT);

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans('access.change_role.done'))
                    ->send();
            });
    }

    protected function makeRemoveAction(): Action
    {
        return Action::make('remove')
            ->authorize(fn (): bool => $this->canAssign())
            ->visible(fn (Model&TenantOwner $record): bool => ! $this->record->ownsTenant($record))
            ->label(TenantAccess::trans('access.remove.label'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(TenantAccess::trans('access.remove.heading'))
            ->modalDescription(fn (Model&TenantOwner $record): string => TenantAccess::trans(
                'user_tenants.remove.description',
                ['name' => TenantAccess::userName($this->record), 'tenant' => (string) $record->getAttribute('name')],
            ))
            ->action(function (Model&TenantOwner $record): void {
                $record->removeUser($this->record);
                $this->loadMemberships();
                $this->dispatch(TenantAccess::ACCESS_CHANGED_EVENT);

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans('user_tenants.remove.done'))
                    ->send();
            });
    }

    /**
     * Whether the signed-in administrator may move accounts between tenants.
     *
     * The ability is per-tenant in the policy, but there is no single tenant in
     * this context, so it is asked of a bare instance — policies answer this
     * one from the acting user alone.
     *
     * Checked inside every action via `->authorize()`, never as a `visible()`
     * added in `table()` — see TenantAccessTable::allows() for why that
     * placement is what keeps the action from being mountable by name.
     */
    protected function canAssign(): bool
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return false;
        }

        $tenantModel = TenantAccess::tenantModel();

        return Gate::forUser($user)->check('assignMembers', new $tenantModel);
    }

    /**
     * The user's tenants, the memberships with their attributes — which the
     * relation itself leaves out —, so a row costs no query.
     */
    protected function loadMemberships(): void
    {
        $this->record->load([
            'ownedTenants',
            'tenants' => fn (BelongsToMany $query): BelongsToMany => TenantAccess::withMembershipAttributes($query),
        ]);
    }

    /**
     * The membership attributes this user holds in a tenant — empty for one
     * they own, which comes with no membership.
     *
     * @return array<string, mixed>
     */
    protected function membershipOf(Model $tenant): array
    {
        // The relation table() loaded, so a row costs no query.
        $joined = $this->record->getRelationValue('tenants');

        if (! $joined instanceof Collection) {
            return [];
        }

        $match = $joined->first(fn (Model $joined): bool => TenantAccess::sameKey($joined->getKey(), $tenant->getKey()));
        $membership = $match instanceof Model ? $match->getRelationValue('membership') : null;

        return $membership instanceof Model
            ? Arr::only($membership->getAttributes(), TenantAccess::membershipAttributes())
            : [];
    }

    protected function tenantsQuery(): Builder
    {
        $table = TenantAccess::tenantModel()::query()->getModel()->getTable();

        return TenantAccess::tenantModel()::query()
            ->withoutGlobalScopes()
            ->where(fn (Builder $query) => $query
                ->where('user_id', $this->record->getKey())
                ->orWhereIn('id', $this->record->tenants()->pluck($table.'.id')));
    }

    /**
     * Tenants this user is not in yet, as `[id => name]`.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int|string, string>
     */
    protected function assignableTenantOptions(?string $search = null, array $ids = []): array
    {
        $query = TenantAccess::tenantModel()::query()->withoutGlobalScopes();
        $model = $query->getModel();

        // Tenants in the trash take no new members.
        if (method_exists($model, 'getQualifiedDeletedAtColumn')) {
            $query->whereNull($model->getQualifiedDeletedAtColumn());
        }

        return $query
            ->whereNotIn('id', $this->record->allTenants()->pluck('id'))
            ->when(filled($search), fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('name')
            ->limit(50)
            ->pluck('name', 'id')
            ->all();
    }
}
