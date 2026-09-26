<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Support;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The other half of the signed-out accept flow: a reader who had no account
 * was sent to registration carrying a token, and lands back here once the
 * account exists.
 *
 * A registration response calls {@see acceptFor()} and, if it gets an
 * invitation back, sends the new user to that tenant instead of the usual
 * "create your first tenant" page.
 */
class PendingInvitation
{
    /**
     * The token carried across registration — session first, because the query
     * parameter does not survive a validation repost of the registration form.
     */
    public static function token(?Request $request = null): ?string
    {
        $token = session()->get(TenantInvitation::SESSION_TOKEN_KEY);

        if (filled($token)) {
            return (string) $token;
        }

        $token = ($request ?? request())->query('invitation_token');

        return filled($token) ? (string) $token : null;
    }

    public static function forget(): void
    {
        session()->forget(TenantInvitation::SESSION_TOKEN_KEY);
    }

    /**
     * The still-valid invitation a token points at, for whoever holds the token.
     *
     * Good for *showing* something — prefilling the registration form with the
     * invited address. Never accept on the strength of this alone; that is what
     * {@see find()} is for, because it also checks the address.
     */
    public static function findByToken(?string $token): ?TenantInvitation
    {
        if (blank($token)) {
            return null;
        }

        /** @var class-string<TenantInvitation> $model */
        $model = TenantAccess::invitationModel();

        $invitation = $model::query()
            ->withoutGlobalScopes()
            ->with(['tenant' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('token', $token)
            ->first();

        if ($invitation === null || ! $invitation->isPending() || $invitation->isHeld() || $invitation->tenant === null
            || TenantAccess::isTrashed($invitation->tenant)) {
            return null;
        }

        return $invitation;
    }

    /**
     * Find the pending invitation this token points at, if it is still valid
     * and addressed to this user.
     */
    public static function find(?string $token, Model $user): ?TenantInvitation
    {
        $invitation = static::findByToken($token);

        if ($invitation === null) {
            return null;
        }

        return strcasecmp($invitation->email, (string) $user->getAttribute('email')) === 0
            ? $invitation
            : null;
    }

    /**
     * Accept whatever the just-registered user was invited to, and return it so
     * the caller can redirect there. Null means "nothing pending" — the caller
     * falls back to its normal destination.
     *
     * Two things together prove the invitation is this person's: the token —
     * which only ever travelled inside the invitation mail, so holding it means
     * reading that mailbox — and the address it was issued to.
     *
     * Without the token, the address alone proves nothing unless it has been
     * verified: on an install with open registration and no e-mail
     * verification, anybody can create an account under an invited address and
     * would otherwise walk straight into that tenant with the invited role. So
     * the address-only fallback — for a reader who lost the token by opening
     * registration in a fresh tab — only applies to a verified address.
     */
    public static function acceptFor(Model $user, ?Request $request = null): ?TenantInvitation
    {
        $invitation = static::find(static::token($request), $user);

        if ($invitation === null && static::hasVerifiedEmail($user)) {
            $invitation = static::pendingForEmail((string) $user->getAttribute('email'));
        }

        static::forget();

        if ($invitation === null) {
            return null;
        }

        $invitation->accept($user);

        return $invitation;
    }

    protected static function hasVerifiedEmail(Model $user): bool
    {
        return $user instanceof MustVerifyEmail && $user->hasVerifiedEmail();
    }

    protected static function pendingForEmail(string $email): ?TenantInvitation
    {
        /** @var class-string<TenantInvitation> $model */
        $model = TenantAccess::invitationModel();

        // The oldest invitation into a tenant that still exists and is not in
        // the trash — never one nobody could reach.
        return $model::query()
            ->withoutGlobalScopes()
            ->with(['tenant' => fn ($query) => $query->withoutGlobalScopes()])
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])
            ->pending()
            ->oldest('id')
            ->get()
            ->first(fn (TenantInvitation $invitation): bool => $invitation->tenant !== null
                && ! $invitation->isHeld()
                && ! TenantAccess::isTrashed($invitation->tenant));
    }
}
