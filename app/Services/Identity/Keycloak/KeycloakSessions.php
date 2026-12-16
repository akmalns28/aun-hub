<?php

namespace App\Services\Identity\Keycloak;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;
use SensitiveParameter;
use stdClass;

class KeycloakSessions
{
    public const int MAX_AGE_SECONDS = 28_800;

    public function __construct(private KeycloakOidcClient $oidc) {}

    /**
     * @param  array{id_token: string, refresh_token: string, refresh_expires_at: ?int, access_expires_at: int, refresh_at: int, claims: array<string, mixed>}  $tokens
     */
    public function start(string $sessionId, User $user, #[SensitiveParameter] array $tokens): void
    {
        $claims = $tokens['claims'];
        $expiresAt = $claims['auth_time'] + self::MAX_AGE_SECONDS;
        $state = [
            'issuer' => $claims['iss'],
            'subject' => $claims['sub'],
            'nonce' => $claims['nonce'],
            'auth_time' => $claims['auth_time'],
            'id_token_issued_at' => $claims['iat'],
            'id_token_expires_at' => $claims['exp'],
            'id_token' => $tokens['id_token'],
            'refresh_token' => $tokens['refresh_token'],
            'refresh_expires_at' => $tokens['refresh_expires_at'],
            'access_expires_at' => $tokens['access_expires_at'],
            'refresh_at' => $tokens['refresh_at'],
        ];

        $this->validateState($state, $user, $expiresAt);
        if ($state['access_expires_at'] <= now()->timestamp) {
            throw new KeycloakAuthenticationException;
        }

        DB::table('keycloak_sessions')->insert([
            'session_key' => hash('sha256', $sessionId),
            'user_id' => $user->getKey(),
            'payload' => $this->encrypt($state),
            'expires_at' => $expiresAt,
        ]);
    }

    public function ensureValid(string $sessionId, User $user): void
    {
        [, $state] = $this->read($sessionId, $user);
        if ($state['refresh_at'] > now()->timestamp) {
            return;
        }

        $lock = Cache::store('database')->lock('keycloak.session.refresh.'.hash('sha256', $sessionId), max(30, (int) config('keycloak.timeout') * 4 + 10));
        $refreshed = $lock->get(function () use ($sessionId, $user): bool {
            [$record, $state] = $this->read($sessionId, $user);
            if ($state['refresh_at'] > now()->timestamp) {
                return true;
            }

            $current = $this->record($sessionId)->where('version', $record->version);

            try {
                $tokens = $this->oidc->refresh($state);
                $state = array_replace($state, array_filter($tokens, static fn (mixed $value): bool => $value !== null));
                $this->validateState($state, $user, (int) $record->expires_at);
                $activeIdentity = $this->activeUser($user->getKey())
                    ->where('keycloak_issuer', $user->keycloak_issuer)
                    ->where('keycloak_sub', $user->keycloak_sub);

                if ($state['access_expires_at'] <= now()->timestamp
                    || $current->where('expires_at', '>', now()->timestamp)->whereExists($activeIdentity)->update([
                        'payload' => $this->encrypt($state),
                        'version' => $record->version + 1,
                    ]) !== 1) {
                    throw new KeycloakAuthenticationException;
                }
            } catch (KeycloakAuthenticationException|KeycloakDiscoveryException $exception) {
                $this->record($sessionId)->where('version', $record->version)->delete();

                throw $exception;
            }

            return true;
        });

        if ($refreshed === false) {
            [, $state] = $this->read($sessionId, $user);
            if ($state['access_expires_at'] <= now()->timestamp) {
                throw new LockTimeoutException;
            }
        }
    }

    public function exists(string $sessionId): bool
    {
        return $this->record($sessionId)->exists();
    }

    /** @param  Closure(): void  $persist */
    public function persistAuthenticatedSession(#[SensitiveParameter] string $sessionId, int|string $userId, Closure $persist): bool
    {
        return DB::transaction(function () use ($sessionId, $userId, $persist): bool {
            // Serialize the final session write with removal of the authoritative Keycloak record.
            $record = $this->record($sessionId)->where('user_id', $userId)
                ->whereExists($this->activeUser($userId))->lockForUpdate()->first(['expires_at']);

            if ($record === null || $record->expires_at <= now()->timestamp) {
                return false;
            }

            $persist();

            return true;
        });
    }

    public function terminate(Request $request, bool $captureHint = false): ?string
    {
        $session = $request->session();
        $record = $this->record($session->getId());

        try {
            if (! $captureHint) {
                $record->delete();

                return null;
            }

            $payload = DB::transaction(function () use ($record): ?string {
                $payload = $record->lockForUpdate()->value('payload');
                $record->delete();

                return $payload;
            });

            if ($payload === null) {
                return null;
            }

            $state = $this->decrypt($payload);

            return is_string($state['id_token'] ?? null) ? $state['id_token'] : null;
        } catch (KeycloakAuthenticationException) {
            return null;
        } finally {
            try {
                Auth::guard('web')->logout();
            } finally {
                $session->invalidate();
                $session->regenerateToken();
            }
        }
    }

    public function pruneExpired(): void
    {
        DB::table('keycloak_sessions')->where('expires_at', '<=', now()->timestamp)->delete();
    }

    private function record(string $sessionId): Builder
    {
        return DB::table('keycloak_sessions')->where('session_key', hash('sha256', $sessionId));
    }

    private function activeUser(int|string $userId): Builder
    {
        return User::query()->whereKey($userId)->where('is_active', true)->select('id')->toBase();
    }

    /**
     * @return array{stdClass, array<string, mixed>}
     */
    private function read(string $sessionId, User $user): array
    {
        $record = $this->record($sessionId)->first();

        if ($record === null || (string) $record->user_id !== (string) $user->getKey() || $record->expires_at <= now()->timestamp) {
            throw new KeycloakAuthenticationException;
        }

        $state = $this->decrypt($record->payload);
        $this->validateState($state, $user, (int) $record->expires_at);

        return [$record, $state];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function validateState(#[SensitiveParameter] array $state, User $user, int $expiresAt): void
    {
        $now = now()->timestamp;

        if (! is_string($state['issuer'] ?? null) || $state['issuer'] !== config('keycloak.issuer') || $state['issuer'] !== $user->keycloak_issuer
            || ! is_string($state['subject'] ?? null) || $state['subject'] === '' || $state['subject'] !== $user->keycloak_sub
            || ! is_int($state['auth_time'] ?? null) || $state['auth_time'] < 1 || $state['auth_time'] > $now
            || $expiresAt !== $state['auth_time'] + self::MAX_AGE_SECONDS || $expiresAt <= $now
            || ! is_string($state['nonce'] ?? null) || $state['nonce'] === ''
            || ! is_string($state['id_token'] ?? null) || $state['id_token'] === ''
            || ! is_int($state['id_token_issued_at'] ?? null) || ! is_int($state['id_token_expires_at'] ?? null)
            || ! is_string($state['refresh_token'] ?? null) || $state['refresh_token'] === ''
            || ! array_key_exists('refresh_expires_at', $state)
            || ($state['refresh_expires_at'] !== null && (! is_int($state['refresh_expires_at']) || $state['refresh_expires_at'] <= $now))
            || ! is_int($state['access_expires_at'] ?? null) || ! is_int($state['refresh_at'] ?? null)
            || $state['refresh_at'] > $state['access_expires_at']) {
            throw new KeycloakAuthenticationException;
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function encrypt(#[SensitiveParameter] array $state): string
    {
        return Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function decrypt(#[SensitiveParameter] string $payload): array
    {
        try {
            $state = json_decode(Crypt::decryptString($payload), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw new KeycloakAuthenticationException;
        }

        if (! is_array($state)) {
            throw new KeycloakAuthenticationException;
        }

        return $state;
    }
}
