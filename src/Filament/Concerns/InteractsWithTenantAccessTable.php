<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Mmoollllee\FilamentTenantAccess\Contracts\TenantOwner;
use Mmoollllee\FilamentTenantAccess\Filament\Forms\MembershipFields;
use Mmoollllee\FilamentTenantAccess\Filament\Livewire\TenantAccessTable;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\Support\TenantInvitations;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * Everyone with a claim on one tenant — owner, members and the invitations
 * still outstanding, expired ones included — as one Filament table.
 *
 * The three live in different places (the owner column, the pivot, the
 * invitations table) but are one question for an administrator: "who can get
 * in here?". A pending invitation is access already granted, just not yet
 * collected; on a page of its own the answer is only ever half visible. That is
 * why the rows are plain arrays fed through `Table::records()`.
 *
 * A concern rather than a component, so it can live where the host wants the
 * list: {@see TenantAccessTable} embeds it in a form, a host may just as well
 * make it the index page of a users resource. The host names the tenant, places
 * the header actions, and may add or replace row actions.
 *
 * Authorization: three abilities on the host's tenant policy — `inviteMembers`,
 * `manageMembers`, and `assignMembers` for the direct assignment, which is kept
 * separate because it presupposes a picker over the whole user directory.
 * Every action carries its check inside itself via `->authorize()`, and the
 * builders are named `make…Action` rather than `…Action`: Filament also
 * resolves an action by name through the component, and an action whose check
 * sat anywhere else — a `visible()` added where the table is assembled — would
 * be mountable that way, with a crafted Livewire call, by anyone who can load
 * the page.
 */
trait InteractsWithTenantAccessTable
{
    /** The tenant whose access is listed; null renders an empty table. */
    abstract protected function getAccessTenant(): (Model&TenantOwner)|null;

    /**
     * Rows, columns and row actions. Headings and header actions stay with the
     * host, which knows where the table sits.
     */
    protected function configureTenantAccessTable(Table $table): Table
    {
        return $table
            ->records(fn (?string $search = null): Collection => $this->tenantAccessRows($search))
            // Merged sources and a handful of people: paging would cost more
            // than it saves, and would split the owner from the members.
            ->paginated(false)
            // Array rows: Filament's default row click and row URL expect an
            // Eloquent model and fail on render.
            ->recordAction(null)
            ->recordUrl(null)
            ->emptyStateHeading(TenantAccess::trans('access.empty'))
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->columns($this->getTenantAccessColumns())
            ->recordActions($this->getTenantAccessRecordActions());
    }

    /**
     * @return array<int, Column>
     */
    protected function getTenantAccessColumns(): array
    {
        return [
            TextColumn::make('name')
                ->label(TenantAccess::trans('fields.person'))
                ->description(fn (array $record): string => $record['email'])
                // searchable() only switches the search box on; the rows are
                // filtered in tenantAccessRows(), over name AND address.
                ->searchable($this->isTenantAccessSearchable()),
            TextColumn::make('role_label')
                ->label(TenantAccess::trans('fields.role'))
                ->badge()
                ->icon(fn (array $record) => $record['role_icon'])
                ->color(fn (array $record): string => $record['role_color']),
            TextColumn::make('status_label')
                ->label(TenantAccess::trans('fields.status'))
                ->badge()
                ->color(fn (array $record): string => $record['status_color']),
            ...TenantAccess::membershipColumns(
                fn (array $record, string $attribute): mixed => $record['membership'][$attribute] ?? null,
            ),
        ];
    }

    /**
     * The built-in row actions. Override to group them or add your own — keep
     * the built-ins, they carry the authorization.
     *
     * @return array<int, Action|ActionGroup>
     */
    protected function getTenantAccessRecordActions(): array
    {
        return [
            $this->makeChangeRoleAction(),
            $this->makeRemoveAction(),
            $this->makeResendAction(),
            $this->makeCancelInvitationAction(),
        ];
    }

    /** A search box for installs where the list grows beyond a glance. */
    protected function isTenantAccessSearchable(): bool
    {
        return false;
    }

    /**
     * Whether a member row offers "change role" and "remove". Never on the
     * acting user's own row: an administrator who demotes or removes
     * themselves locks themselves out halfway through the click.
     *
     * @param  array<string, mixed>  $record
     */
    protected function canManageAccessMember(array $record): bool
    {
        return ! TenantAccess::sameKey($record['user_id'] ?? null, Filament::auth()->id());
    }

    /**
     * Send a signed invitation. Guarded twice against inviting somebody who is
     * already in: once live while typing, so the address can be corrected, and
     * once on submit — that is the check that counts.
     */
    protected function makeInviteAction(): Action
    {
        return Action::make('invite')
            ->authorize(fn (): bool => $this->allowsTenantAccess('inviteMembers') && $this->acceptsNewMembers())
            ->label(TenantAccess::trans('access.invite.label'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('primary')
            ->modalHeading(TenantAccess::trans('access.invite.heading'))
            ->modalDescription(TenantAccess::trans('access.invite.description'))
            ->modalSubmitActionLabel(TenantAccess::trans('access.invite.submit'))
            ->schema([
                TextInput::make('email')
                    ->label(TenantAccess::trans('fields.email'))
                    ->email()
                    // No markup: a quoted local part carries it past the email
                    // rule, and the address shows in notifications, where a link
                    // stays a link, and becomes the account's on acceptance.
                    ->notRegex('/[<>]/')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state): void {
                        if (blank($state) || ! $this->getAccessTenant()?->hasUserWithEmail($state)) {
                            return;
                        }

                        $this->warnAlreadyMember($state);
                    }),
                MembershipFields::roleSelect(),
                ...TenantAccess::membershipFields(),
            ])
            ->action(function (array $data): void {
                $tenant = $this->getAccessTenant();
                $role = TenantAccess::role($data['role'] ?? null);

                if ($tenant === null || $role === null) {
                    return;
                }

                if ($tenant->hasUserWithEmail($data['email'])) {
                    $this->warnAlreadyMember($data['email']);

                    return;
                }

                $invitation = app(TenantInvitations::class)->invite(
                    $tenant,
                    $data['email'],
                    $role,
                    Filament::auth()->user(),
                    TenantAccess::membershipAttributesFrom($data),
                );
                $this->afterTenantAccessChanged();

                $state = $invitation->isHeld() ? 'held' : 'sent';

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans("access.invite.{$state}_title"))
                    ->body(TenantAccess::trans("access.invite.{$state}_body", ['email' => $data['email']]))
                    ->send();
            });
    }

    /**
     * Attach existing accounts with no mail at all — the "they already have a
     * login, just let them in" case.
     */
    protected function makeAssignDirectlyAction(): Action
    {
        return Action::make('assignDirectly')
            ->authorize(fn (): bool => $this->allowsTenantAccess('assignMembers') && $this->acceptsNewMembers())
            ->label(TenantAccess::trans('access.assign.label'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('gray')
            ->modalHeading(TenantAccess::trans('access.assign.heading'))
            ->modalDescription(TenantAccess::trans('access.assign.description'))
            ->modalSubmitActionLabel(TenantAccess::trans('access.assign.submit'))
            ->schema([
                Select::make('user_ids')
                    ->label(TenantAccess::trans('fields.users'))
                    ->multiple()
                    ->required()
                    ->minItems(1)
                    // Searched in the database rather than filtered in the
                    // browser: the pool is every account on the install, and
                    // rendering it as options would ship the whole directory
                    // on every open of the modal.
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->assignableUserOptions($search))
                    ->getOptionLabelsUsing(fn (array $values): array => $this->assignableUserOptions(ids: $values)),
                MembershipFields::roleSelect(),
                ...TenantAccess::membershipFields(),
            ])
            ->action(function (array $data): void {
                $tenant = $this->getAccessTenant();
                $role = TenantAccess::role($data['role'] ?? null);

                if ($tenant === null || $role === null) {
                    return;
                }

                /** @var Collection<int, Model> $users */
                $users = TenantAccess::userModel()::query()
                    ->whereIn('id', (array) $data['user_ids'])
                    ->get();

                foreach ($users as $user) {
                    $tenant->addUser($user, $role, TenantAccess::membershipAttributesFrom($data));
                }

                $this->afterTenantAccessChanged();

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans(
                        $users->count() === 1 ? 'access.assign.done_one' : 'access.assign.done_many',
                        ['count' => $users->count()],
                    ))
                    ->body($users->map(TenantAccess::userName(...))->join(', '))
                    ->send();
            });
    }

    protected function makeChangeRoleAction(): Action
    {
        return Action::make('changeRole')
            ->authorize(fn (): bool => $this->allowsTenantAccess('manageMembers'))
            ->visible(fn (array $record): bool => $record['type'] === 'member' && $this->canManageAccessMember($record))
            ->label(TenantAccess::trans('access.change_role.label'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->modalHeading(fn (array $record): string => TenantAccess::trans(
                'access.change_role.heading',
                ['name' => $record['name']],
            ))
            ->schema([
                MembershipFields::roleSelect(
                    TenantAccess::trans('access.change_role.field'),
                    useDefault: false,
                    describe: false,
                ),
                ...TenantAccess::membershipFields(),
            ])
            ->fillForm(fn (array $record): array => [...($record['membership'] ?? []), 'role' => $record['role_value']])
            ->action(function (array $data, array $record): void {
                $tenant = $this->getAccessTenant();
                $role = TenantAccess::role($data['role'] ?? null);

                if ($tenant === null || $role === null) {
                    return;
                }

                $tenant->users()->updateExistingPivot($record['user_id'], [
                    ...TenantAccess::membershipAttributesFrom($data),
                    'role' => $role->key(),
                ]);
                $this->afterTenantAccessChanged();

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans('access.change_role.done'))
                    ->send();
            });
    }

    protected function makeRemoveAction(): Action
    {
        return Action::make('remove')
            ->authorize(fn (): bool => $this->allowsTenantAccess('manageMembers'))
            ->visible(fn (array $record): bool => $record['type'] === 'member' && $this->canManageAccessMember($record))
            ->label(TenantAccess::trans('access.remove.label'))
            ->icon(Heroicon::OutlinedUserMinus)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(TenantAccess::trans('access.remove.heading'))
            ->modalDescription(fn (array $record): string => TenantAccess::trans(
                'access.remove.description',
                ['name' => $record['name']],
            ))
            ->action(function (array $record): void {
                $tenant = $this->getAccessTenant();
                $user = $tenant?->users()->whereKey($record['user_id'])->first();

                if ($tenant === null || $user === null) {
                    return;
                }

                $tenant->removeUser($user);
                $this->afterTenantAccessChanged();

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans('access.remove.done_title'))
                    ->body(TenantAccess::trans('access.remove.done_body', [
                        'name' => TenantAccess::userName($user),
                    ]))
                    ->send();
            });
    }

    protected function makeResendAction(): Action
    {
        return Action::make('resend')
            ->authorize(fn (): bool => $this->allowsTenantAccess('inviteMembers') && $this->acceptsNewMembers())
            ->visible(fn (array $record): bool => $record['type'] === 'invitation')
            ->label(TenantAccess::trans('access.resend.label'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(TenantAccess::trans('access.resend.heading'))
            ->modalDescription(TenantAccess::trans('access.resend.description'))
            ->action(function (array $record): void {
                $invitation = $this->findAccessInvitation($record);

                if ($invitation === null) {
                    return;
                }

                app(TenantInvitations::class)->resend($invitation, Filament::auth()->user());
                $this->afterTenantAccessChanged();

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans('access.resend.done'))
                    ->body($invitation->email)
                    ->send();
            });
    }

    protected function makeCancelInvitationAction(): Action
    {
        return Action::make('cancelInvitation')
            ->authorize(fn (): bool => $this->allowsTenantAccess('inviteMembers'))
            ->visible(fn (array $record): bool => $record['type'] === 'invitation')
            ->label(TenantAccess::trans('access.cancel.label'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(TenantAccess::trans('access.cancel.heading'))
            ->modalDescription(fn (array $record): string => TenantAccess::trans(
                'access.cancel.description',
                ['email' => $record['email']],
            ))
            ->action(function (array $record): void {
                $this->findAccessInvitation($record)?->delete();
                $this->afterTenantAccessChanged();

                Notification::make()
                    ->success()
                    ->title(TenantAccess::trans('access.cancel.done'))
                    ->send();
            });
    }

    /**
     * Called after every change to the access list.
     *
     * Filament keeps the rows it resolved for a row action for the rest of the
     * request, so the table would otherwise render the rows from before the
     * change: a new role, a removed member or a withdrawn invitation showed
     * only after a reload. The tenant's relations are dropped for the same
     * reason. Other components on the page hear about it through
     * {@see TenantAccess::ACCESS_CHANGED_EVENT}.
     */
    protected function afterTenantAccessChanged(): void
    {
        $tenant = $this->getAccessTenant();

        $tenant?->unsetRelation('users');
        $tenant?->unsetRelation('tenantInvitations');
        $tenant?->unsetRelation('owner');

        $this->cachedTableRecords = null;

        $this->dispatch(TenantAccess::ACCESS_CHANGED_EVENT);
    }

    /** The authorization check every action carries, against the host's tenant policy. */
    protected function allowsTenantAccess(string $ability): bool
    {
        $user = Filament::auth()->user();
        $tenant = $this->getAccessTenant();

        return $user !== null
            && $tenant !== null
            && Gate::forUser($user)->check($ability, $tenant);
    }

    /**
     * Whether the tenant takes new members at all. One in the trash does not:
     * no invitation or assignment goes out for it, while withdrawing an open
     * invitation stays possible.
     */
    protected function acceptsNewMembers(): bool
    {
        return ! TenantAccess::isTrashed($this->getAccessTenant());
    }

    protected function warnAlreadyMember(string $email): void
    {
        Notification::make()
            ->warning()
            ->title(TenantAccess::trans('access.invite.already_title'))
            ->body(TenantAccess::trans('access.invite.already_body', ['email' => $email]))
            ->send();
    }

    /**
     * The invitation behind a row — looked up through the tenant, so a row key
     * can never reach another tenant's invitation.
     *
     * @param  array<string, mixed>  $record
     */
    protected function findAccessInvitation(array $record): ?TenantInvitation
    {
        $id = $record['invitation_id'] ?? null;

        if ($id === null) {
            return null;
        }

        /** @var ?TenantInvitation $invitation */
        $invitation = $this->getAccessTenant()?->tenantInvitations()->whereKey($id)->first();

        return $invitation;
    }

    /**
     * Accounts not yet on this tenant, as `[id => "Name (email)"]` — matching
     * `$search`, or restricted to `$ids` when re-labelling a selection that
     * has already been made.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int|string, string>
     */
    protected function assignableUserOptions(?string $search = null, array $ids = []): array
    {
        $tenant = $this->getAccessTenant();

        if ($tenant === null) {
            return [];
        }

        $query = TenantAccess::userModel()::query()
            ->whereNotIn('id', $tenant->allUsers()->pluck('id'))
            ->when(filled($search), function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    foreach (TenantAccess::userSearchColumns() as $column) {
                        $nested->orWhere($column, 'like', '%'.$search.'%');
                    }
                });
            })
            ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids));

        foreach (TenantAccess::userOrderColumns() as $column) {
            $query->orderBy($column);
        }

        return $query
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Model $user): array => [
                $user->getKey() => TenantAccess::userName($user).' ('.$user->getAttribute('email').')',
            ])
            ->all();
    }

    /**
     * Owner first, then members, then the invitations still open.
     *
     * Keyed rather than a list: Filament takes the collection key as the record
     * key for array rows, and a member and an invitation can share a numeric id
     * without their actions colliding.
     *
     * @return Collection<string, array<string, mixed>>
     */
    protected function tenantAccessRows(?string $search = null): Collection
    {
        $tenant = $this->getAccessTenant();

        if ($tenant === null) {
            return collect();
        }

        $relations = [
            // With the membership attributes, which the relation itself leaves out.
            'users' => fn (BelongsToMany $query): BelongsToMany => TenantAccess::withMembershipAttributes($query),
            'tenantInvitations',
        ];

        if (TenantAccess::ownerColumn() !== null) {
            $relations[] = 'owner';
        }

        // load(), not loadMissing(): a `users` relation loaded elsewhere lacks
        // the membership attributes.
        $tenant->load($relations);

        $rows = collect();

        if (TenantAccess::ownerColumn() !== null && $tenant->owner !== null) {
            $rows->push($this->ownerAccessRow($tenant->owner));
        }

        foreach ($tenant->users->sortBy(fn (Model $user): string => mb_strtolower(TenantAccess::userName($user))) as $user) {
            $rows->push($this->memberAccessRow($user));
        }

        $invitations = $tenant->tenantInvitations
            ->whereNull('accepted_at')
            ->sortByDesc('created_at');

        foreach ($invitations as $invitation) {
            $rows->push($this->invitationAccessRow($invitation));
        }

        return $rows
            ->filter(fn (array $row): bool => blank($search)
                || Str::contains($row['name'].' '.$row['email'], trim((string) $search), ignoreCase: true))
            ->keyBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownerAccessRow(Model $owner): array
    {
        return [
            'id' => 'owner-'.$owner->getKey(),
            'type' => 'owner',
            'user_id' => $owner->getKey(),
            'name' => TenantAccess::userName($owner),
            'email' => (string) $owner->getAttribute('email'),
            'role_value' => null,
            'role_label' => TenantAccess::trans('roles.owner'),
            'role_color' => 'warning',
            'role_icon' => Heroicon::OutlinedKey,
            'status_label' => TenantAccess::trans('status.active'),
            'status_color' => 'success',
            // The owner holds no membership, so no membership attributes either.
            'membership' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function memberAccessRow(Model $user): array
    {
        $membership = $user->getRelationValue('membership');
        $role = TenantAccess::role($membership?->role);

        return [
            'id' => 'member-'.$user->getKey(),
            'type' => 'member',
            'user_id' => $user->getKey(),
            'name' => TenantAccess::userName($user),
            'email' => (string) $user->getAttribute('email'),
            'role_value' => $role?->key(),
            'role_label' => $role?->label() ?? '—',
            'role_color' => $role?->color() ?? 'gray',
            'role_icon' => $role?->icon(),
            'status_label' => TenantAccess::trans('status.active'),
            'status_color' => 'success',
            'membership' => $membership !== null
                ? Arr::only($membership->getAttributes(), TenantAccess::membershipAttributes())
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function invitationAccessRow(TenantInvitation $invitation): array
    {
        $role = $invitation->role();
        $expired = $invitation->isExpired();
        $status = $invitation->accessStatus();

        return [
            'id' => 'invitation-'.$invitation->getKey(),
            'type' => 'invitation',
            'invitation_id' => $invitation->getKey(),
            // No account yet, so the address IS the person.
            'name' => $invitation->email,
            'email' => $invitation->email,
            'role_value' => $role?->key(),
            'role_label' => $role?->label() ?? '—',
            'role_color' => $role?->color() ?? 'gray',
            'role_icon' => $role?->icon(),
            // expires_at is nullable, and both isExpired() and scopePending()
            // read null as "never expires" — so the date only enters the label
            // when there is one.
            'status_label' => match (true) {
                $status !== null => $status['label'],
                $expired => TenantAccess::trans('status.invitation_expired'),
                $invitation->expires_at === null => TenantAccess::trans('status.invited'),
                default => TenantAccess::trans('status.invited_until', [
                    'date' => $invitation->expires_at->translatedFormat('d.m.Y'),
                ]),
            },
            'status_color' => $status['color'] ?? ($expired ? 'danger' : 'info'),
            'membership' => Arr::only($invitation->getAttributes(), TenantAccess::membershipAttributes()),
        ];
    }
}
