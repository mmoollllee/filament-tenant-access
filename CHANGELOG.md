# Changelog

All notable changes to `mmoollllee/filament-tenant-access` will be documented in this file.

## 0.1.5 - 2026-12-31

- Changed: `MembershipFields::roleSelect()` shows the default role as the
  placeholder of the empty field, with its description, instead of filling it
  in; a chosen role can be taken back. Left empty, the field hands over the
  default role on submit, so `$data['role']` holds a role as before and the
  membership stores it: a later change of `default_role` changes nobody's
  rights. Without a default role, or with one `assignable()` leaves out, the
  field asks for a role.
- Fixed: `TenantInvitation::role()` is null for a role that no longer exists also
  where the application's model casts the column to its enum; the cast threw, and
  one such invitation took the whole access list down. On an invitation loaded
  without the column it throws a `MissingAttributeException` instead of calling
  itself without end.
- Upgrading: a form of the application's own that changes an existing
  membership passes `useDefault: false` to `roleSelect()`, or an emptied field
  stands for the default role there. Code that reads the role while a dialog is
  still open (a preview, `$get('role')`) finds none in an empty field and falls
  back to `TenantAccess::defaultRole()`.

## 0.1.4 - 2026-12-02

- Added: `MembershipFields::emailInput()`, the invited address with the rules
  every invite form needs — a valid address of at most 255 characters, without
  markup. The package's invite form takes it, and so can an application's own,
  so the rules cannot drift apart between them; a live check on top stays with
  the form.

## 0.1.3 - 2026-12-02

- Fixed: the invite form refuses an address with `<` or `>`. Laravel's `email`
  rule lets markup through in a quoted local part
  (`"<a href=…>…</a>"@example.com`); the address shows in notifications, where
  Filament keeps a link a link, and becomes the account's on acceptance.
  Filament's own profile and registration refuse it the same way since 5.12.

## 0.1.2 - 2026-09-26

- Added: membership attributes — columns a membership carries beside its role
  (`membership.attributes`), with form fields and table columns registered
  through `TenantAccess::membershipFieldsUsing()` / `membershipColumnsUsing()`.
  An invitation stores them and hands them over on acceptance; `addUser()`
  takes them as a third, optional argument and writes only what it is given.
  The membership relations keep reading the role only; the tables load the
  attributes through `TenantAccess::withMembershipAttributes()`.
- Added: `TenantAccess::resolveAuthUrlsUsing()` names the login and
  registration pages a signed-out reader is sent to. A registration page of the
  application's own gets the token in the session only, never in its URL.
- Added: `TenantInvitations` hooks for a bound subclass — `preparing()`,
  `shouldSend()`, `mailFor()` — and a further `$attributes` argument on
  `invite()`; `TenantInvitation::accessStatus()` for the access list's label.
- Added: `TenantInvitation::isHeld()` for invitations an application stores now
  and mails later. A held invitation is not sent on invite, the tables say it
  was created rather than sent, and its link reads as missing until it goes
  out.
- Changed: nobody joins a tenant in the trash — no invitation, resend or
  assignment for a soft-deleted tenant, its accept links answer 404, and
  `PendingInvitation` finds nothing for it. Withdrawing stays possible.
- Changed: an accepted invitation also flashes its welcome as `status`, for a
  landing page that shows no Filament notifications.
- Changed: the accept route's default throttle names a key of its own
  (`throttle:30,1,tenant-access-accept`); unkeyed, every such limit of a
  visitor counted on one counter.
- Fixed: `TenantAccess::tenantName()` called a protected `displayName()` — an
  Eloquent accessor — and failed; only a public one names the tenant now, and
  the attribute reads the accessor.
- Fixed: the membership and invitation relations name their keys (`tenant_id`,
  `user_id`) instead of deriving them from the class name, which failed for a
  tenant model not called `Tenant`, or a subclass of one.

## 0.1.1 - 2026-09-16

- Fixed: the access table showed the rows from before a change until the page
  was reloaded — a new role, a removed member or a withdrawn invitation.
- Every change a membership table makes dispatches the Livewire event
  `TenantAccess::ACCESS_CHANGED_EVENT`, so other components on the page can
  render again.

## 0.1.0 - 2026-09-16

Initial release.

- `Contracts\TenantRole` + `Concerns\IsTenantRole`: role enums owned by the
  application, with `subject:verb` permissions and `*`, `subject:*` and
  `*:verb` wildcards.
- `Concerns\HasTenantMembers` / `Concerns\BelongsToTenants` with matching
  `Contracts\TenantOwner` / `Contracts\TenantMember`.
- `Models\TenantInvitation` with token, expiry, signed accept link and an
  idempotent `accept()`; `Support\TenantInvitations` for invite and resend.
- Accept endpoint covering signed-in, signed-out-with-account and
  signed-out-without-account; `Support\PendingInvitation` to finish the flow
  after registration.
- `Filament\Livewire\TenantAccessTable`: owner, members and open invitations in
  one table — invite, assign existing accounts directly, change role, remove,
  resend, withdraw.
- `Filament\Livewire\UserTenantsTable`: every tenant of one user, with direct
  assignment or invitation.
- Every table action carries its own authorization and is unreachable by name
  outside its table.
- `Filament\Concerns\InteractsWithTenantAccessTable`: the access list as a
  concern, for pages that are the list, such as a users resource index.
- Owner-less tenants (`owner_column => null`), a configurable accept path and
  middleware (so invitation links already sent keep working), a
  configurable mailable, lazy model resolvers and tenant/user name resolvers.
- "Change role" and "remove" are never offered on the acting user's own row.
- Accepting after registration requires the token from the mail or a verified
  address.
- The accept route is rate limited by default.
- The invitation mail is sent only after the invitation is committed, is queued
  unless `invitations.queue` is false, and is not sent at all when a model
  listener refuses to store the invitation.
- Publishable migration that creates `tenant_invitations` or upgrades an
  existing plain table in place, reversibly.
- The tenant noun comes from the application (`terms`), or from the shipped
  translations when it sets none.
