<?php

declare(strict_types=1);

namespace Mmoollllee\FilamentTenantAccess\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Mmoollllee\FilamentTenantAccess\Models\TenantInvitation;
use Mmoollllee\FilamentTenantAccess\TenantAccess;

/**
 * The endpoint the signed link in the invitation mail points at.
 *
 * Five ways in, in the order they are checked:
 *  - already accepted → straight through to the tenant, with a note.
 *  - expired          → 410, so the recipient asks for a fresh invitation
 *                       rather than silently landing nowhere.
 *  - signed in as the invited address → accept, then redirect.
 *  - signed in as somebody else → 403 naming both addresses, because the
 *    alternative (accepting for the wrong account) cannot be undone by the
 *    recipient.
 *  - signed out → login if that address already has an account, otherwise
 *    registration with the token carried across.
 */
class AcceptTenantInvitationController extends Controller
{
    public function __invoke(Request $request, string $token): RedirectResponse
    {
        /** @var class-string<TenantInvitation> $model */
        $model = TenantAccess::invitationModel();

        $invitation = $model::query()
            ->withoutGlobalScopes()
            ->with([
                'tenant' => fn ($query) => $query->withoutGlobalScopes(),
                'invitedBy',
            ])
            ->where('token', $token)
            ->first();

        // Past the tenant's scopes — the reader is no member yet — but not past
        // its trash: nobody joins a tenant nobody can reach.
        // A held invitation has not gone out yet: to anybody holding its token
        // anyway, it does not exist.
        if ($invitation === null || $invitation->tenant === null || TenantAccess::isTrashed($invitation->tenant) || $invitation->isHeld()) {
            abort(404, TenantAccess::trans('accept.not_found'));
        }

        if ($invitation->isAccepted()) {
            return $this->redirectAfterAccept($invitation, Filament::auth()->user())
                ->with('status', TenantAccess::trans('accept.already_accepted'));
        }

        if ($invitation->isExpired()) {
            abort(410, TenantAccess::trans('accept.expired'));
        }

        $user = Filament::auth()->user();

        if ($user instanceof Model) {
            return $this->acceptFor($invitation, $user);
        }

        return $this->sendToAuth($request, $invitation);
    }

    protected function acceptFor(TenantInvitation $invitation, Model $user): RedirectResponse
    {
        if (strcasecmp((string) $user->getAttribute('email'), $invitation->email) !== 0) {
            abort(403, TenantAccess::trans('accept.wrong_account', [
                'invited' => $invitation->email,
                'current' => (string) $user->getAttribute('email'),
            ]));
        }

        $invitation->accept($user);

        $welcome = TenantAccess::trans('accept.welcome_body', [
            'name' => TenantAccess::tenantName($invitation->tenant),
        ]);

        Notification::make()
            ->success()
            ->title(TenantAccess::trans('accept.welcome_title'))
            ->body($welcome)
            ->send();

        // Also as a plain `status` flash, for a landing page that is no panel
        // and shows no Filament notifications.
        return $this->redirectAfterAccept($invitation, $user)->with('status', $welcome);
    }

    /**
     * Signed out: the token has to survive the round trip through login or
     * registration. `url.intended` brings the reader straight back here after
     * a login; registration gets the token in the session.
     *
     * The pages are the auth panel's unless the application names its own
     * ({@see TenantAccess::resolveAuthUrlsUsing()}). The panel's registration
     * additionally gets the token as a query parameter, as it always did; a
     * page of the application's own reads it from the session only, so the
     * credential never sits in a URL, a log line or a referrer.
     */
    protected function sendToAuth(Request $request, TenantInvitation $invitation): RedirectResponse
    {
        session()->put('url.intended', $request->fullUrl());

        $panel = TenantAccess::authPanel();

        $account = TenantAccess::userModel()::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($invitation->email)])
            ->first();

        $custom = TenantAccess::authUrls($invitation, $account) ?? [];
        $loginUrl = $custom['login'] ?? $panel->getLoginUrl();

        if ($account !== null) {
            return redirect()->to($loginUrl)
                ->with('status', TenantAccess::trans('accept.please_sign_in'));
        }

        $registerUrl = $custom['registration'] ?? $panel->getRegistrationUrl();

        if ($registerUrl === null) {
            return redirect()->to($loginUrl)
                ->with('status', TenantAccess::trans('accept.please_sign_in'));
        }

        session()->put(TenantInvitation::SESSION_TOKEN_KEY, $invitation->token);

        if (isset($custom['registration'])) {
            return redirect()->to($registerUrl);
        }

        return redirect()->to(
            $registerUrl
            .(str_contains($registerUrl, '?') ? '&' : '?')
            .'invitation_token='.urlencode($invitation->token),
        );
    }

    protected function redirectAfterAccept(TenantInvitation $invitation, ?Model $user): RedirectResponse
    {
        return redirect()->to(
            TenantAccess::acceptRedirectUrl($invitation, $user) ?? TenantAccess::authPanel()->getUrl(),
        );
    }
}
