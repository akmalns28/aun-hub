<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Identity\Keycloak\KeycloakAuthenticationException;
use App\Services\Identity\Keycloak\KeycloakDiscoveryException;
use App\Services\Identity\Keycloak\KeycloakLoginTransactions;
use App\Services\Identity\Keycloak\KeycloakOidcClient;
use App\Services\Identity\Keycloak\KeycloakUserSyncService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use InvalidArgumentException;

class KeycloakAuthController extends Controller
{
    public function __construct(
        private KeycloakLoginTransactions $transactions,
        private KeycloakOidcClient $oidc,
    ) {}

    public function login(Request $request): RedirectResponse
    {
        if ($request->user('web') !== null) {
            return $this->redirectWithoutReferrer(route('portal', absolute: false));
        }

        if (config('session.driver') === 'cookie') {
            return $this->failedLogin($request);
        }

        try {
            $transaction = $this->transactions->begin($request->session()->getId());

            return $this->redirectWithoutReferrer($this->oidc->authorizationUrl($transaction));
        } catch (KeycloakAuthenticationException|KeycloakDiscoveryException|EncryptException|QueryException) {
            return $this->failedLogin($request);
        }
    }

    public function callback(Request $request, KeycloakUserSyncService $users): RedirectResponse
    {
        if ($request->user('web') !== null) {
            return $this->redirectWithoutReferrer(route('portal', absolute: false));
        }

        if (config('session.driver') === 'cookie') {
            return $this->failedLogin($request);
        }

        $session = $request->session();
        $sessionId = $session->getId();
        $loginStarted = false;

        try {
            $transaction = $this->transactions->consume($sessionId, $request->query('state'));
            $code = $request->query('code');

            if ($request->query->has('error') || ! is_string($code) || ! preg_match('/\A[\x21-\x7e]{1,4096}\z/', $code)
                || ($request->query->has('iss') && $request->query('iss') !== config('keycloak.issuer'))) {
                return $this->failedLogin($request);
            }

            $identity = $this->oidc->exchange($code, $transaction);
            if ($transaction['expires_at'] <= now()->timestamp) {
                return $this->failedLogin($request);
            }

            $user = $users->sync($identity['claims']);

            if (! $user->is_active) {
                return $this->failedLogin($request, 'Akun Anda tidak aktif. Hubungi administrator.');
            }

            $logoutHint = Crypt::encryptString($identity['id_token']);
            $this->transactions->complete($sessionId, $transaction['expires_at']);
            $loginStarted = true;
            Auth::guard('web')->login($user);

            if (! $user->forceFill(['last_login_at' => now()])->save()) {
                throw new KeycloakAuthenticationException;
            }

            $session->put('keycloak.id_token_hint', $logoutHint);
            $session->forget('keycloak.auth_error');

            return $this->redirectWithoutReferrer($this->intendedPath($session->pull('url.intended')));
        } catch (KeycloakAuthenticationException|KeycloakDiscoveryException|EncryptException|DecryptException|InvalidArgumentException|QueryException) {
            if ($loginStarted) {
                Auth::guard('web')->logout();
                $session->invalidate();
                $session->regenerateToken();
            }

            return $this->failedLogin($request);
        }
    }

    public function portal(Request $request): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active, 403);

        return view('portal', ['identity' => ['name' => $user->name, 'email' => $user->email]]);
    }

    private function intendedPath(mixed $intended): string
    {
        $fallback = route('portal', absolute: false);

        if (! is_string($intended) || strlen($intended) > 2048 || preg_match('/[\x00-\x20\x7f]/', $intended) || str_contains($intended, '\\')) {
            return $fallback;
        }

        $parts = parse_url($intended);
        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return $fallback;
        }

        if (isset($parts['host']) || isset($parts['scheme'])) {
            $application = parse_url((string) config('app.url'));
            $scheme = strtolower($parts['scheme'] ?? '');

            if (! in_array($scheme, ['http', 'https'], true) || ! isset($parts['host'], $application['host'])
                || $scheme !== strtolower($application['scheme'] ?? '')
                || strcasecmp($parts['host'], $application['host']) !== 0
                || ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) !== ($application['port'] ?? ($scheme === 'https' ? 443 : 80))) {
                return $fallback;
            }
        }

        $path = $parts['path'] ?? '/';
        $decoded = rawurldecode($path);

        if (! str_starts_with($path, '/') || str_starts_with($decoded, '//') || str_contains($decoded, '\\')
            || preg_match('/[\x00-\x1f\x7f]/', $decoded)
            || in_array(rtrim($decoded, '/'), [route('login', absolute: false), route('keycloak.callback', absolute: false)], true)) {
            return $fallback;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    private function failedLogin(Request $request, string $message = 'Masuk dengan SSO gagal. Silakan coba lagi.'): RedirectResponse
    {
        $request->session()->flash('keycloak.auth_error', $message);

        return $this->redirectWithoutReferrer(route('home', absolute: false));
    }

    private function redirectWithoutReferrer(string $location): RedirectResponse
    {
        return new RedirectResponse($location, 302, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
