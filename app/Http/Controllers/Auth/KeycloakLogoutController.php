<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Identity\Keycloak\KeycloakDiscovery;
use App\Services\Identity\Keycloak\KeycloakDiscoveryException;
use App\Services\Identity\Keycloak\KeycloakSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use SensitiveParameter;

class KeycloakLogoutController extends Controller
{
    private const int STATE_LIFETIME_SECONDS = 300;

    public function logout(Request $request, KeycloakSessions $sessions, KeycloakDiscovery $discovery): Response
    {
        $hadUser = $request->user('web') !== null;
        $hint = $sessions->terminate($request, captureHint: true);
        $home = route('home', absolute: false);
        $returnUrl = config('keycloak.post_logout_redirect_uri');
        $appUrl = rtrim((string) config('app.url'), '/');

        if ((! $hadUser && $hint === null) || ! is_string($returnUrl) || ! in_array($returnUrl, [$appUrl, $appUrl.'/'], true)) {
            return $this->redirect($home);
        }

        try {
            $endpoint = $discovery->discover()['end_session_endpoint'];
        } catch (KeycloakDiscoveryException) {
            return $this->redirect($home);
        }

        if ($endpoint === null || str_contains($endpoint, '?')) {
            return $this->redirect($home);
        }

        $state = Str::random(64);
        $request->session()->put('keycloak.logout_state', [
            'hash' => hash('sha256', $state),
            'expires_at' => now()->timestamp + self::STATE_LIFETIME_SECONDS,
        ]);

        $query = [
            'post_logout_redirect_uri' => $returnUrl,
            'state' => $state,
            ...($hint === null ? ['client_id' => config('keycloak.client_id')] : ['id_token_hint' => $hint]),
        ];

        return $this->redirect($endpoint.'?'.Arr::query($query));
    }

    public function home(Request $request): Response|RedirectResponse
    {
        if (! $request->query->has('state')) {
            if ($request->user('web') !== null) {
                return new RedirectResponse(route('portal', absolute: false), 302, ['Cache-Control' => 'no-store']);
            }

            return response()->view('welcome');
        }

        $state = $request->query('state');
        $pending = $request->session()->get('keycloak.logout_state');
        if (is_string($state) && strlen($state) === 64 && is_array($pending)
            && $pending['expires_at'] > now()->timestamp && hash_equals($pending['hash'], hash('sha256', $state))) {
            $request->session()->forget('keycloak.logout_state');
        }

        return $this->redirect(route('home', absolute: false));
    }

    private function redirect(#[SensitiveParameter] string $location): Response
    {
        // Keep the logout hint out of the redirect body.
        return response('', 303, [
            'Location' => $location,
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
