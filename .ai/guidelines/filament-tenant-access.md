# Agent guidelines — `mmoollllee/filament-tenant-access`

Tenant membership, roles and invitations for Filament v5. If you are working in
a project that includes this package, prefer these rules over guesses from
similarly-named conventions.

## What belongs to the package, and what to the application

| Concern | Owner |
|---|---|
| What a role *is* (label, colour, icon, permission lookup) | package (`Contracts\TenantRole`, `Concerns\IsTenantRole`) |
| Which roles exist and what each one may do | **application** — its own enum |
| Membership relations, add/remove, permission check | package (`HasTenantMembers`, `BelongsToTenants`) |
| Invitation model, token, expiry, signed accept link | package |
| Who may invite / manage / assign | **application** policy (`AuthorizesTenantAccess` gives defaults) |
| The two access tables, and `InteractsWithTenantAccessTable` for a page that is the list | package |
| Where an accepted invitation lands | **application**, via `TenantAccess::redirectAcceptedUsing()` |

## Rules of thumb

- **Permission strings are `subject:verb`.** `'*'` grants everything,
  `'document:*'` every verb on one subject, `'*:view'` one verb on every subject.
  The leading-wildcard form is anchored on the colon, so `*:view` does not
  grant `document:preview`.
- **The owner has no role.** `tenantRole()` returns `null` for the owner and
  `hasTenantPermission()` returns `true` for everything. Never write
  `$user->tenantRole($t)->can(...)` — go through `hasTenantPermission()`.
- **`addUser()` is idempotent.** It is the single entry point for the direct
  assignment *and* for an accepted invitation; both can hit an existing member.
- **`removeUser()` clears `current_tenant_id` only if it pointed at that
  tenant.** Removing one membership must not evict the user from another.
- **Invitations are re-used, not duplicated.** `TenantInvitations::invite()`
  refreshes the row for a (tenant, email) that already has one — that is what
  the unique index requires and what the access list should show.
- **`open()` is not `pending()`.** `open()` = not accepted, expired included —
  what the access table lists, so an expired invitation can still be resent.
  `pending()` additionally excludes the expired ones.
- **A null `expires_at` means "never expires"** in both the model and the
  scopes. Do not add a date to a status label without checking for it.
- **Ownership is optional.** With `owner_column => null` there is no owner row,
  `allUsers()` is the members, and nobody but a super administrator owns a
  tenant. Code that needs the owner checks `TenantAccess::ownerColumn()` first.
- **Configuration read at boot** (accept path, middleware) must be set in a
  provider's `register()`, as whole sub-arrays — the defaults merge over the top
  level only.
- **`canManageAccessMember()` only tightens.** Its default refuses the acting
  user's own row; an override adds conditions (a policy check, say), it does
  not remove that one.
- **More than a role per membership is configuration, not a fork.** List the
  columns in `membership.attributes` (same name on pivot and invitations),
  register fields and columns with `membershipFieldsUsing()` /
  `membershipColumnsUsing()`, and pass values to `addUser()`'s third argument.
  The relations keep reading the role only — load the attributes with
  `TenantAccess::withMembershipAttributes()` where they are needed, never by
  widening `users()` / `tenants()`, which every membership check loads.
- **Sign-in pages of the application's own go through
  `TenantAccess::resolveAuthUrlsUsing()`**, not a copy of the accept
  controller. Such a registration page reads the token from the session only.
- **Change how invitations go out by binding a subclass of
  `TenantInvitations`** (`preparing()`, `shouldSend()`, `mailFor()`); the
  tables resolve it from the container.
- **An invite form of the application's own takes
  `MembershipFields::emailInput()`** for the address — it carries the
  package's rules (no markup among them). Add a live check on top; never retype
  the field.
- **The default role is a placeholder, not a value filled in.**
  `MembershipFields::roleSelect()` shows it in the empty field and hands it over
  on submit, so the submitted `$data['role']` always holds a role. The state of
  a dialog that is still open does not: code that reads it (a preview, say)
  falls back to `TenantAccess::defaultRole()`. A form that changes an existing
  membership passes `useDefault: false`: there the member's role applies.
- **A tenant in the trash takes no new members** (`TenantAccess::isTrashed()`).
  Code that loads a tenant past its scopes checks it before letting anybody in.
- **Every user-facing string goes through `TenantAccess::trans()`** and into
  both `lang/de` and `lang/en`. `TranslationKeysTest` reads the keys out of the
  source, so a new string without translations fails the suite.
- **The tenant noun only ever appears as `:tenant` / `:tenants`.** Writing the
  noun into a sentence pins every install to one vocabulary; the same test
  enforces this. Only `terms` in the language files names the default noun.

## Anti-patterns to refuse

- Re-implementing an invitation flow, a role enum or an access table in an
  application that already has this package. Parallel copies drift apart —
  preventing that is what the package is for.
- Adding an `enum` cast for `role` to the package's own invitation model. The
  enum class is configuration there and not known at compile time — use
  `$invitation->role()`, which resolves through `TenantAccess::role()`. A
  subclass that knows its enum may cast; `role()` still works on top of it.
- Reading a role with `RoleEnum::from()` on a stored value. Use
  `TenantAccess::role()`: a role dropped from the enum leaves its value behind
  in old pivot rows, and `from()` turns that row into a fatal error in the
  middle of a table render.
- Granting `assignMembers` to every tenant administrator "for convenience". It
  opens a picker over the entire user directory — one customer's admin would
  browse every account on the install.
- Building the accept URL by hand. `acceptUrl()` signs it against the route
  name the package registers, with the invitation's own expiry as the
  signature's; a hand-built link is either unsigned or immortal.
- Checking only the token when accepting after registration. The invited
  address is the authority — see `PendingInvitation::find()`.
- Accepting on the address alone for an unverified account. Without e-mail
  verification anybody can register under an invited address;
  `PendingInvitation::acceptFor()` only falls back to the address when the
  account's e-mail is verified.
- Adding a `visible()` gate to one of the access actions where the table is
  assembled instead of an `->authorize()` inside its builder, or naming a
  builder `fooAction()`. Filament mounts actions by name through the component
  too; either mistake makes the action reachable with a crafted Livewire call.
- Calling `$tenant->users()->attach()` directly. It creates a second pivot row
  for an existing member; `addUser()` exists for this.
