<?php

namespace App\Services\Identity\Keycloak;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class KeycloakUserSyncService
{
    /**
     * @param  array<string, mixed>  $claims  Previously verified OIDC claims from the configured issuer.
     */
    public function sync(array $claims): User
    {
        $issuer = $this->httpUrl($claims['iss'] ?? null, 512);

        if ($issuer === null || strpbrk($issuer, '?#') !== false
            || (! app()->isLocal() && ! str_starts_with(strtolower($issuer), 'https://'))) {
            throw new InvalidArgumentException('A valid OIDC issuer is required.');
        }

        if ($issuer !== config('keycloak.issuer')) {
            throw new InvalidArgumentException('The OIDC issuer does not match the configured Keycloak issuer.');
        }

        $subject = $claims['sub'] ?? null;

        if (! is_string($subject) || trim($subject) === '' || ! preg_match('/\A[\x20-\x7e]{1,255}\z/', $subject)) {
            throw new InvalidArgumentException('A valid OIDC subject is required.');
        }

        $identity = ['keycloak_issuer' => $issuer, 'keycloak_sub' => $subject];
        $username = $this->profileText($claims['preferred_username'] ?? null);
        $email = $this->profileText($claims['email'] ?? null);
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
        $emailIsVerified = $email !== null && ($claims['email_verified'] ?? null) === true;
        $profile = [
            'username' => $username,
            'name' => $this->profileText($claims['name'] ?? null) ?? $username ?? 'Pengguna',
            'email' => $email,
            'avatar' => $this->httpUrl($claims['picture'] ?? null, 2048),
        ];

        return DB::transaction(function () use ($identity, $profile, $emailIsVerified): User {
            // The unique index serializes concurrent writes, including the first insert.
            User::query()->upsert(
                [$identity + ['name' => $profile['name']]],
                array_keys($identity),
                ['updated_at'],
            );

            $user = User::query()->where($identity)->lockForUpdate()->firstOrFail();
            $syncedAt = now();
            $verifiedAt = null;

            if ($emailIsVerified) {
                $verifiedAt = $user->email === $profile['email']
                    ? ($user->email_verified_at ?? $syncedAt)
                    : $syncedAt;
            }

            $user->fill($profile)->forceFill([
                'email_verified_at' => $verifiedAt,
                'last_synced_at' => $syncedAt,
            ])->save();

            return $user;
        }, attempts: 3);
    }

    private function profileText(mixed $value): ?string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' && mb_strlen($value, 'UTF-8') <= 255 ? $value : null;
    }

    private function httpUrl(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value) || strlen($value) > $maxLength || str_contains($value, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($value);

        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 1) < 1) {
            return null;
        }

        return $value;
    }
}
