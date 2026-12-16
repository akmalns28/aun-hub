<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Identity\Keycloak\KeycloakAuthenticationException;
use App\Services\Identity\Keycloak\KeycloakDiscoveryException;
use App\Services\Identity\Keycloak\KeycloakSessions;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureKeycloakSession
{
    public function __construct(private KeycloakSessions $sessions) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();
        $session = $request->session();

        if ($user === null && ! $session->has($guard->getName()) && ! $this->sessions->exists($session->getId())) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->guest(route('login'));
        }

        if ($user instanceof User && ! $user->is_active) {
            return $this->rejectSession($request, 'Akun Anda tidak aktif. Hubungi administrator.');
        }

        try {
            if (! $user instanceof User) {
                throw new KeycloakAuthenticationException;
            }

            $this->sessions->ensureValid($session->getId(), $user);
        } catch (LockTimeoutException) {
            $message = 'Sesi sedang diperbarui. Silakan coba lagi.';
            $headers = ['Retry-After' => '1', 'Cache-Control' => 'no-store'];

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503, $headers)
                : response($message, 503, $headers);
        } catch (KeycloakAuthenticationException|KeycloakDiscoveryException|EncryptException) {
            return $this->rejectSession($request, 'Sesi Anda berakhir. Silakan masuk kembali.');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function rejectSession(Request $request, string $message): Response
    {
        $this->sessions->terminate($request);

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401, ['Cache-Control' => 'no-store']);
        }

        $request->session()->flash('keycloak.auth_error', $message);

        return redirect(route('home', absolute: false), 302, ['Cache-Control' => 'no-store']);
    }
}
