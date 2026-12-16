<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class UserIdentityMigrationTest extends TestCase
{
    public function test_upgrade_preserves_legacy_users_and_sessions_without_enabling_password_login(): void
    {
        $this->createLegacySchema();
        $legacyPassword = Hash::make('legacy-fixture-only');
        DB::table('users')->insert([
            'id' => 42,
            'name' => 'Legacy user',
            'email' => 'legacy@example.test',
            'password' => $legacyPassword,
            'remember_token' => 'legacy-fixture-token',
        ]);
        DB::table('sessions')->insert([
            'id' => 'legacy-fixture-session',
            'user_id' => 42,
            'payload' => 'legacy-fixture-payload',
            'last_activity' => 123,
        ]);

        $this->identityMigration()->up();

        $user = User::query()->findOrFail(42);
        $this->assertSame('Legacy user', $user->name);
        $this->assertSame('legacy@example.test', $user->email);
        $this->assertSame($legacyPassword, $user->getRawOriginal('password'));
        $this->assertSame('legacy-fixture-token', $user->getRawOriginal('remember_token'));
        $this->assertNull($user->getRememberToken());
        $this->assertNull($user->keycloak_issuer);
        $this->assertNull($user->keycloak_sub);
        $this->assertTrue($user->is_active);
        $this->assertDatabaseHas('sessions', ['id' => 'legacy-fixture-session', 'user_id' => 42]);
        $this->assertTrue(Schema::hasIndex('users', ['email']));
        $this->assertFalse(Schema::hasIndex('users', ['email'], 'unique'));
        $this->assertFalse(Auth::guard('web')->validate([
            'email' => $user->email,
            'password' => 'legacy-fixture-only',
        ]));
        $this->assertSame($user->id, Auth::guard('web')->getProvider()->retrieveById(42)->getAuthIdentifier());
    }

    public function test_it_can_roll_back_when_only_legacy_compatible_data_exists(): void
    {
        $this->createLegacySchema();
        DB::table('users')->insert([
            'id' => 42,
            'name' => 'Legacy user',
            'email' => 'legacy@example.test',
            'password' => Hash::make('legacy-fixture-only'),
        ]);

        $migration = $this->identityMigration();
        $migration->up();
        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'keycloak_sub'));
        $this->assertTrue(Schema::hasIndex('users', ['email'], 'unique'));
        $this->assertDatabaseHas('users', ['id' => 42, 'email' => 'legacy@example.test']);
    }

    public function test_rollback_fails_before_discarding_provisioned_users(): void
    {
        $this->createLegacySchema();
        $migration = $this->identityMigration();
        $migration->up();
        $user = User::factory()->create();

        $this->assertThrows(fn () => $migration->down(), RuntimeException::class, 'The previous users schema cannot hold current user data.');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'keycloak_issuer' => $user->keycloak_issuer,
            'keycloak_sub' => $user->keycloak_sub,
        ]);
    }

    private function createLegacySchema(): void
    {
        $migration = require database_path('migrations/0001_01_01_000000_create_users_table.php');
        $migration->up();
    }

    private function identityMigration(): Migration
    {
        return require database_path('migrations/2026_12_16_124557_add_keycloak_identity_to_users_table.php');
    }
}
