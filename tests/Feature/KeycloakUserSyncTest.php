<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Identity\Keycloak\KeycloakUserSyncService;
use App\Services\Identity\RolePermissions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KeycloakUserSyncTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string ISSUER = 'https://sso.example.test/realms/aun-hub';

    protected function setUp(): void
    {
        parent::setUp();

        config(['keycloak.issuer' => self::ISSUER]);
        Role::create(['name' => RolePermissions::EMPLOYEE, 'guard_name' => RolePermissions::GUARD]);
    }

    public function test_it_creates_an_active_user_from_verified_claims_without_fetching_the_avatar(): void
    {
        $this->freezeSecond();
        $picture = 'https://images.example.test/person.png';
        Http::fake([$picture => Http::response()]);

        $user = app(KeycloakUserSyncService::class)->sync($this->claims([
            'preferred_username' => 'aruna',
            'name' => 'Aruna Pratama',
            'email_verified' => true,
            'picture' => $picture,
        ]));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'keycloak_issuer' => self::ISSUER,
            'keycloak_sub' => 'keycloak-subject',
            'username' => 'aruna',
            'name' => 'Aruna Pratama',
            'email' => 'person@example.test',
            'avatar' => $picture,
            'password' => null,
        ]);
        $this->assertTrue($user->is_active);
        $this->assertEquals(now(), $user->email_verified_at);
        $this->assertEquals(now(), $user->last_synced_at);
        $this->assertNull($user->last_login_at);
        Http::assertNothingSent();
    }

    public function test_it_updates_the_same_identity_and_preserves_when_an_unchanged_email_was_verified(): void
    {
        $this->freezeSecond();
        $sync = app(KeycloakUserSyncService::class);
        $claims = $this->claims(['email_verified' => true, 'name' => 'Original name']);
        $first = $sync->sync($claims);
        $verifiedAt = $first->email_verified_at;

        $this->travel(2)->minutes();
        $second = $sync->sync(array_replace($claims, ['name' => 'Updated name']));

        $this->assertTrue($first->is($second));
        $this->assertSame('Updated name', $second->name);
        $this->assertEquals($verifiedAt, $second->email_verified_at);
        $this->assertEquals(now(), $second->last_synced_at);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_email_change_drops_the_previous_verification_until_the_new_address_is_verified(): void
    {
        $this->freezeSecond();
        $sync = app(KeycloakUserSyncService::class);
        $first = $sync->sync($this->claims(['email_verified' => true]));

        $this->travel(2)->minutes();
        $claims = $this->claims(['email' => 'new-address@example.test', 'email_verified' => false]);
        $changed = $sync->sync($claims);

        $this->assertTrue($first->is($changed));
        $this->assertSame('new-address@example.test', $changed->email);
        $this->assertNull($changed->email_verified_at);

        $this->travel(2)->minutes();
        $verified = $sync->sync(array_replace($claims, ['email_verified' => true]));

        $this->assertTrue($first->is($verified));
        $this->assertEquals(now(), $verified->email_verified_at);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_different_subjects_with_the_same_email_do_not_link_to_each_other_or_a_legacy_user(): void
    {
        $legacy = User::factory()->create([
            'keycloak_issuer' => null,
            'keycloak_sub' => null,
            'email' => 'person@example.test',
        ]);
        $sync = app(KeycloakUserSyncService::class);

        $first = $sync->sync($this->claims());
        $second = $sync->sync($this->claims(['sub' => 'another-subject']));

        $this->assertFalse($first->is($legacy));
        $this->assertFalse($first->is($second));
        $this->assertSame($first->email, $second->email);
        $this->assertNull($legacy->fresh()->keycloak_sub);
        $this->assertDatabaseCount('users', 3);
    }

    public function test_the_same_subject_from_issuers_that_differ_only_in_case_remains_separate(): void
    {
        $sync = app(KeycloakUserSyncService::class);
        $first = $sync->sync($this->claims());
        $otherIssuer = 'https://sso.example.test/realms/AUN-HUB';
        config(['keycloak.issuer' => $otherIssuer]);

        $second = $sync->sync($this->claims(['iss' => $otherIssuer]));

        $this->assertFalse($first->is($second));
        $this->assertSame($first->keycloak_sub, $second->keycloak_sub);
        $this->assertSame($otherIssuer, $second->keycloak_issuer);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_subject_case_and_trailing_spaces_are_significant(): void
    {
        $sync = app(KeycloakUserSyncService::class);
        $first = $sync->sync($this->claims(['sub' => 'Subject']));
        $second = $sync->sync($this->claims(['sub' => 'subject']));
        $third = $sync->sync($this->claims(['sub' => 'Subject ']));

        $this->assertFalse($first->is($second));
        $this->assertFalse($first->is($third));
        $this->assertSame('Subject ', $third->keycloak_sub);
        $this->assertDatabaseCount('users', 3);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function rejectedClaims(): array
    {
        return [
            'missing issuer' => [['sub' => 'subject'], 'A valid OIDC issuer is required.'],
            'invalid issuer' => [['iss' => 'not a URL', 'sub' => 'subject'], 'A valid OIDC issuer is required.'],
            'insecure issuer' => [['iss' => 'http://sso.example.test/realms/aun-hub', 'sub' => 'subject'], 'A valid OIDC issuer is required.'],
            'issuer has a query' => [['iss' => self::ISSUER.'?x=1', 'sub' => 'subject'], 'A valid OIDC issuer is required.'],
            'issuer is too long' => [['iss' => self::ISSUER.'/'.str_repeat('a', 512), 'sub' => 'subject'], 'A valid OIDC issuer is required.'],
            'unexpected issuer' => [['iss' => self::ISSUER.'/other', 'sub' => 'subject'], 'The OIDC issuer does not match'],
            'issuer case differs' => [['iss' => 'https://sso.example.test/realms/AUN-HUB', 'sub' => 'subject'], 'The OIDC issuer does not match'],
            'missing subject' => [['iss' => self::ISSUER], 'A valid OIDC subject is required.'],
            'non-string subject' => [['iss' => self::ISSUER, 'sub' => 123], 'A valid OIDC subject is required.'],
            'blank subject' => [['iss' => self::ISSUER, 'sub' => ' '], 'A valid OIDC subject is required.'],
            'subject is too long' => [['iss' => self::ISSUER, 'sub' => str_repeat('a', 256)], 'A valid OIDC subject is required.'],
            'non-ASCII subject' => [['iss' => self::ISSUER, 'sub' => "person-\u{00E9}"], 'A valid OIDC subject is required.'],
        ];
    }

    #[DataProvider('rejectedClaims')]
    public function test_it_rejects_invalid_identity_claims_without_creating_users(array $claims, string $message): void
    {
        $this->assertThrows(
            fn () => app(KeycloakUserSyncService::class)->sync($claims),
            InvalidArgumentException::class,
            $message,
        );

        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_optional_claims_clear_profile_data_and_use_a_display_name_fallback(): void
    {
        $identity = ['iss' => self::ISSUER, 'sub' => 'keycloak-subject'];
        $sync = app(KeycloakUserSyncService::class);
        $first = $sync->sync($identity + [
            'preferred_username' => 'aruna',
            'email' => 'aruna@example.test',
            'email_verified' => true,
            'picture' => 'https://images.example.test/person.png',
        ]);
        $this->assertSame('aruna', $first->name);

        $updated = $sync->sync($identity);

        $this->assertTrue($first->is($updated));
        $this->assertSame('Pengguna', $updated->name);
        $this->assertNull($updated->username);
        $this->assertNull($updated->email);
        $this->assertNull($updated->email_verified_at);
        $this->assertNull($updated->avatar);
    }

    public function test_malformed_profile_claims_do_not_create_a_verified_address_or_unsafe_avatar(): void
    {
        $sync = app(KeycloakUserSyncService::class);

        $user = $sync->sync($this->claims([
            'name' => ['not a string'],
            'preferred_username' => ' ',
            'email' => 'not an email',
            'email_verified' => true,
            'picture' => 'javascript:void(0)',
        ]));

        $this->assertSame('Pengguna', $user->name);
        $this->assertNull($user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->avatar);

        $user = $sync->sync($this->claims(['email_verified' => 'true']));
        $this->assertSame('person@example.test', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_synchronization_preserves_local_activation_and_login_history(): void
    {
        $lastLogin = now()->subDay()->startOfSecond();
        $user = User::factory()->create([
            'keycloak_issuer' => self::ISSUER,
            'keycloak_sub' => 'keycloak-subject',
            'is_active' => false,
            'last_login_at' => $lastLogin,
        ]);

        $synced = app(KeycloakUserSyncService::class)->sync($this->claims([
            'name' => 'Updated disabled user',
            'is_active' => true,
            'last_login_at' => now()->toIso8601String(),
            'keycloak_sub' => 'ignored-subject',
            'password' => 'ignored-password',
        ]));

        $this->assertTrue($user->is($synced));
        $this->assertSame('Updated disabled user', $synced->name);
        $this->assertFalse($synced->is_active);
        $this->assertEquals($lastLogin, $synced->last_login_at);
        $this->assertSame('keycloak-subject', $synced->keycloak_sub);
        $this->assertNull($synced->password);
    }

    public function test_mass_assignment_cannot_replace_identity_or_activation(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $identity = $user->only(['keycloak_issuer', 'keycloak_sub']);

        $user->update([
            'name' => 'Edited profile',
            'keycloak_issuer' => 'https://other.example.test/realms/aun-hub',
            'keycloak_sub' => 'replacement',
            'is_active' => true,
        ]);
        $user->refresh();

        $this->assertSame('Edited profile', $user->name);
        $this->assertSame($identity, $user->only(['keycloak_issuer', 'keycloak_sub']));
        $this->assertFalse($user->is_active);
    }

    public function test_the_database_rejects_a_duplicate_identity(): void
    {
        $identity = ['keycloak_issuer' => self::ISSUER, 'keycloak_sub' => 'keycloak-subject'];
        User::factory()->create($identity);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create($identity);
    }

    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_an_explicit_local_http_issuer_matches_the_existing_discovery_policy(): void
    {
        $issuer = 'http://localhost:8080/realms/aun-hub';
        config(['keycloak.issuer' => $issuer]);

        $user = app(KeycloakUserSyncService::class)->sync($this->claims(['iss' => $issuer]));

        $this->assertSame($issuer, $user->keycloak_issuer);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function claims(array $overrides = []): array
    {
        return array_replace([
            'iss' => self::ISSUER,
            'sub' => 'keycloak-subject',
            'email' => 'person@example.test',
        ], $overrides);
    }
}
