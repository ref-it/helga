<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\OidcSession;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Laravel\Socialite\Facades\Socialite;
use LogicException;
use SocialiteProviders\OpenIDConnect\Provider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class OidcController extends Controller
{
    /**
     * Redirect the user to the OIDC provider for authentication.
     *
     * Remembers the page the visitor came from (if any) as Laravel's
     * "intended" URL, so callback() can send them back there afterwards -
     * unless the auth middleware already set one (e.g. it redirected them
     * here itself after hitting a protected route), in which case that
     * takes precedence.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        if (! $request->session()->has('url.intended')) {
            $previousPath = $this->refererPath($request);

            if ($previousPath !== null && $previousPath !== '/login') {
                $request->session()->put('url.intended', url($previousPath));
            }
        }

        return $this->provider()->redirect();
    }

    /**
     * Handle the OIDC provider callback, log the user in and record the
     * session so it can later be torn down by a back-channel logout.
     */
    public function callback(Request $request): RedirectResponse
    {
        $oidcUser = $this->provider()->user();

        $groups = $oidcUser->groups ?? [];

        $user = User::updateOrCreate(
            ['sub' => $oidcUser->id],
            [
                'name' => $oidcUser->name,
                'given_name' => $oidcUser->user['given_name'] ?? null,
                'family_name' => $oidcUser->user['family_name'] ?? null,
                'email' => $oidcUser->email,
                // standard OIDC claim, only present if the "phone" scope was
                // granted and the provider has a (verified) number on file
                'phone' => $oidcUser->user['phone_number'] ?? null,
                'avatar' => $oidcUser->user['picture'] ?? null,
                'groups' => $groups,
            ]
        );

        // build up a central registry of every group ever seen at the IdP,
        // across all users - so plans can be shared with any known group,
        // not just the ones the current user happens to belong to
        foreach ($groups as $group) {
            Group::firstOrCreate(['name' => $group]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        OidcSession::create([
            'user_id' => $user->id,
            'sub' => $user->sub,
            'sid' => $oidcUser->user['sid'] ?? null,
            'laravel_session_id' => $request->session()->getId(),
            'id_token' => $oidcUser->accessTokenResponseBody['id_token'] ?? null,
        ]);

        return redirect()->intended(route('plan.mine'));
    }

    /**
     * Log the current user out locally, then send them on to the IdP's own
     * end-session endpoint (RP-initiated logout) so their SSO session ends
     * too - otherwise logging in again would silently reauthenticate them
     * without a login prompt.
     */
    public function logout(Request $request): SymfonyRedirectResponse
    {
        // read before the session is torn down below - it doesn't depend on
        // it, but doing this first keeps the "where are we going" and
        // "actually log out" concerns separate
        $redirectUrl = $this->safeLogoutRedirectUrl($request);

        $oidcSession = OidcSession::where('laravel_session_id', $request->session()->getId())->first();
        $idToken = $oidcSession?->id_token;
        $oidcSession?->delete();

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        try {
            return $this->provider()->logout($idToken, $redirectUrl);
        } catch (Throwable $e) {
            Log::warning('Could not reach the OIDC provider for RP-initiated logout', ['error' => $e->getMessage()]);

            return redirect($redirectUrl);
        }
    }

    /**
     * The configured Socialite OIDC driver.
     */
    private function provider(): Provider
    {
        $provider = Socialite::driver('openidconnect');
        if (! $provider instanceof Provider) {
            throw new LogicException('The openidconnect Socialite driver is not the OpenID Connect provider');
        }

        return $provider;
    }

    /**
     * The path of the page the visitor came from, or null if that was not a
     * page of this app. Any site can link here and so choose the referer.
     */
    private function refererPath(Request $request): ?string
    {
        $referer = parse_url((string) $request->headers->get('referer'));

        if (! is_array($referer) || strcasecmp($referer['host'] ?? '', $request->getHost()) !== 0) {
            return null;
        }

        $path = $referer['path'] ?? '';

        // url() returns a path starting with "//" unchanged, and a browser
        // reads that as a link to another host
        return $path === '' || str_starts_with($path, '//') ? null : $path;
    }

    /**
     * The page to return to after logout: the one the visitor came from, if
     * it'll actually still be visible to them once logged out (an active
     * plan or another always-public page) - otherwise the home page, since
     * anything else (an admin/manage page) would just 403 as a guest.
     */
    private function safeLogoutRedirectUrl(Request $request): string
    {
        $path = $this->refererPath($request);

        if ($path === null || ! $this->isPublicPath($path)) {
            return route('home');
        }

        return url($path);
    }

    /**
     * Whether the given path is safe to show to a logged-out visitor -
     * either a static informational page, or a plan's public pages, but
     * only for a plan that's actually active (reachable without an
     * account).
     */
    private function isPublicPath(string $path): bool
    {
        if (in_array($path, [
            '/', '/accessibility', '/contributors', '/documentation',
            '/imprint', '/privacy', '/source-code', '/translate',
        ], true)) {
            return true;
        }

        if (preg_match('#^/s/([^/]+)(?:/|$)#', $path, $matches)) {
            return Plan::where('view_id', $matches[1])->value('active') ?? false;
        }

        return false;
    }

    /**
     * Handle an IdP-initiated OpenID Connect Back-Channel Logout request.
     * https://openid.net/specs/openid-connect-backchannel-1_0.html
     *
     * This is a server-to-server POST with no session/cookie, so it must
     * stay excluded from CSRF verification (see VerifyCsrfToken::$except).
     */
    public function backChannelLogout(Request $request): ResponseFactory|Response
    {
        $logoutToken = $request->input('logout_token');

        if (! is_string($logoutToken) || $logoutToken === '') {
            return response('', 400);
        }

        try {
            $payload = $this->provider()->verifyLogoutToken($logoutToken);
        } catch (Throwable $e) {
            Log::warning('Rejected OIDC back-channel logout token', ['error' => $e->getMessage()]);

            return response('', 400);
        }

        $query = OidcSession::query();
        $query->where(function ($query) use ($payload): void {
            if (isset($payload['sub'])) {
                $query->orWhere('sub', $payload['sub']);
            }
            if (isset($payload['sid'])) {
                $query->orWhere('sid', $payload['sid']);
            }
        });

        foreach ($query->get() as $session) {
            Session::getHandler()->destroy($session->laravel_session_id);
            $session->delete();
        }

        return response('', 200);
    }
}
