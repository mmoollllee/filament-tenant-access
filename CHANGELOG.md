# Changelog

All notable changes to `mmoollllee/filament-tenant-access` will be documented in this file.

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
