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

        if ($invitation === null || $invitation->tenant === null) {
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

        Notification::make()
            ->success()
            ->title(TenantAccess::trans('accept.welcome_title'))
            ->body(TenantAccess::trans('accept.welcome_body', [
                'name' => TenantAccess::tenantName($invitation->tenant),
            ]))
            ->send();

        return $this->redirectAfterAccept($invitation, $user);
    }

    /**
     * Signed out: the token has to survive the round trip through login or
     * registration. `url.intended` brings the reader straight back here after
     * a login; registration additionally gets the token in the session and as
     * a query parameter, because its form can repost on a validation error.
     */
    protected function sendToAuth(Request $request, TenantInvitation $invitation): RedirectResponse
    {
        session()->put('url.intended', $request->fullUrl());

        $panel = TenantAccess::authPanel();

        $accountExists = TenantAccess::userModel()::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($invitation->email)])
            ->exists();

        if ($accountExists) {
            return redirect()->to($panel->getLoginUrl())
                ->with('status', TenantAccess::trans('accept.please_sign_in'));
        }

        $registerUrl = $panel->getRegistrationUrl();

        if ($registerUrl === null) {
            return redirect()->to($panel->getLoginUrl())
                ->with('status', TenantAccess::trans('accept.please_sign_in'));
        }

        session()->put(TenantInvitation::SESSION_TOKEN_KEY, $invitation->token);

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
