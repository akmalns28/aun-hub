<?php

namespace App\Services\Identity\Keycloak;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use SensitiveParameter;

class KeycloakLoginTransactions
{
    private const int LIFETIME_SECONDS = 300;

    /**
     * @return array{state: string, nonce: string, challenge: string}
     */
    public function begin(#[SensitiveParameter] string $sessionId): array
    {
        $state = Str::random(64);
        $nonce = Str::random(64);
        $verifier = Str::random(64);
        $cache = Cache::store('database');

        if ($this->isComplete($sessionId) || ! $cache->add($this->transactionKey($sessionId, $state), [
            'nonce' => $nonce,
            'verifier' => Crypt::encryptString($verifier),
            'expires_at' => now()->timestamp + self::LIFETIME_SECONDS,
        ], self::LIFETIME_SECONDS)) {
            throw new KeycloakAuthenticationException;
        }

        return [
            'state' => $state,
            'nonce' => $nonce,
            'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, binary: true)), '+/', '-_'), '='),
        ];
    }

    /**
     * @return array{nonce: string, verifier: string, expires_at: int}
     */
    public function consume(#[SensitiveParameter] string $sessionId, #[SensitiveParameter] mixed $state): array
    {
        if (! is_string($state) || ! preg_match('/\A[A-Za-z0-9]{64}\z/', $state)) {
            throw new KeycloakAuthenticationException;
        }

        $cache = Cache::store('database');
        $key = $this->transactionKey($sessionId, $state);
        $transaction = $cache->get($key);

        // The database cache's unique key lets only one callback claim a state.
        if ($transaction === null || $this->isComplete($sessionId)
            || ! $cache->add($key.'.used', true, self::LIFETIME_SECONDS)) {
            throw new KeycloakAuthenticationException;
        }

        $cache->forget($key);

        if ($transaction['expires_at'] <= now()->timestamp) {
            throw new KeycloakAuthenticationException;
        }

        return [
            'nonce' => $transaction['nonce'],
            'verifier' => Crypt::decryptString($transaction['verifier']),
            'expires_at' => $transaction['expires_at'],
        ];
    }

    public function complete(#[SensitiveParameter] string $sessionId, int $expiresAt): void
    {
        if ($expiresAt <= now()->timestamp
            || ! Cache::store('database')->add($this->completedKey($sessionId), true, self::LIFETIME_SECONDS)) {
            throw new KeycloakAuthenticationException;
        }
    }

    public function isComplete(#[SensitiveParameter] string $sessionId): bool
    {
        return Cache::store('database')->has($this->completedKey($sessionId));
    }

    private function transactionKey(#[SensitiveParameter] string $sessionId, #[SensitiveParameter] string $state): string
    {
        return 'keycloak.login.'.hash('sha256', $sessionId.':'.$state);
    }

    private function completedKey(#[SensitiveParameter] string $sessionId): string
    {
        return 'keycloak.login.completed.'.hash('sha256', $sessionId);
    }
}
