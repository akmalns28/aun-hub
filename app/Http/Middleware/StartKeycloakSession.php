<?php

namespace App\Http\Middleware;

use App\Services\Identity\Keycloak\KeycloakSessions;
use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class StartKeycloakSession extends StartSession
{
    private const string DISCARD_COOKIES = 'keycloak.session.discard_cookies';

    public function __construct(SessionManager $manager, CacheFactory $cache, private KeycloakSessions $sessions)
    {
        parent::__construct($manager, fn (): CacheFactory => $cache);
    }

    /** @param  Request  $request */
    public function handle($request, Closure $next): mixed
    {
        $response = parent::handle($request, $next);
        if ($request->attributes->get(self::DISCARD_COOKIES) && $response instanceof Response) {
            foreach ($response->headers->getCookies() as $cookie) {
                if (in_array($cookie->getName(), [$request->session()->getName(), 'XSRF-TOKEN'], true)) {
                    $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
                }
            }
        }

        return $response;
    }

    /** @param  Session  $session */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        // Callback URLs carry one-time OIDC credentials or state.
        if ($request->routeIs('keycloak.callback') || ($request->routeIs('home') && $request->query->has('state'))) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }

    /** @param  Request  $request */
    protected function saveSession($request): void
    {
        $session = $request->session();
        $userId = $session->get(Auth::guard('web')->getName());

        if ($userId === null) {
            parent::saveSession($request);

            return;
        }

        if ((! is_int($userId) && ! is_string($userId))
            || ! $this->sessions->persistAuthenticatedSession($session->getId(), $userId, fn () => parent::saveSession($request))) {
            $request->attributes->set(self::DISCARD_COOKIES, true);
        }
    }
}
