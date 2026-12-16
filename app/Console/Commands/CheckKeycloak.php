<?php

namespace App\Console\Commands;

use App\Services\Identity\Keycloak\KeycloakDiscovery;
use App\Services\Identity\Keycloak\KeycloakDiscoveryException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('keycloak:check')]
#[Description('Check Keycloak OIDC discovery, issuer, endpoints, and flow support')]
class CheckKeycloak extends Command
{
    public function handle(KeycloakDiscovery $discovery): int
    {
        try {
            $discovery->discover(useCache: false);
        } catch (KeycloakDiscoveryException $exception) {
            $this->error('FAIL '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('PASS Keycloak discovery, issuer, endpoints, Authorization Code Flow, and PKCE S256.');
        $this->line('Client credentials, redirect registration, and authentication require separate verification.');

        return self::SUCCESS;
    }
}
