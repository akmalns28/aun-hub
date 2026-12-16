<?php

namespace App\Http\Middleware;

use App\Services\Identity\Keycloak\KeycloakLoginTransactions;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DiscardRetiredLoginCookies
{
    public function __construct(private KeycloakLoginTransactions $transactions) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->routeIs('login', 'keycloak.callback') || ! $request->hasSession() || config('session.driver') === 'cookie') {
            return $response;
        }

        try {
            $retired = $this->transactions->isComplete($request->session()->getId());
        } catch (QueryException) {
            return $response;
        }

        if ($retired) {
            foreach ($response->headers->getCookies() as $cookie) {
                if (in_array($cookie->getName(), [$request->session()->getName(), 'XSRF-TOKEN'], true)) {
                    $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
                }
            }
        }

        return $response;
    }
}
