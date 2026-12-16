<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Identity\Keycloak\KeycloakUserSyncService;
use App\Services\Identity\RolePermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleProvisioningTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string ISSUER = 'https://sso.example.test/realms/aun-hub';

    protected function setUp(): void
    {
        parent::setUp();

        config(['keycloak.issuer' => self::ISSUER]);
    }

    public function test_database_seeder_creates_only_the_specified_web_roles_and_permissions_and_is_repeatable(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('permissions', 34);
        $this->assertDatabaseCount('model_has_roles', 0);
        $this->assertDatabaseCount('role_has_permissions', 54);
        $this->assertEqualsCanonicalizing(['employee', 'department_admin', 'super_admin'], Role::query()->where('guard_name', 'web')->pluck('name')->all());

        $employee = ['portal.access', 'application.view', 'application.launch', 'favorite.manage', 'profile.view', 'settings.manage'];
        $this->assertEqualsCanonicalizing($employee, Role::findByName('employee', 'web')->permissions()->pluck('name')->all());
        $this->assertEqualsCanonicalizing([
            ...$employee, 'admin.access', 'application.manage', 'application.create', 'application.update',
            'department.view', 'division.view', 'monitoring.view', 'report.view',
        ], Role::findByName('department_admin', 'web')->permissions()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(Permission::query()->where('guard_name', 'web')->pluck('name')->all(),
            Role::findByName('super_admin', 'web')->permissions()->pluck('name')->all());
    }

    public function test_seeding_reports_drift_and_preserves_custom_grants_assignments_and_unrelated_cache(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $employee = Role::findByName('employee', 'web');
        $user = User::factory()->create();
        $user->assignRole($employee);
        $employee->revokePermissionTo('portal.access');
        $employee->givePermissionTo(Permission::create(['name' => 'fixture.custom']));
        $other = Role::create(['name' => 'fixture-role']);
        $other->givePermissionTo(Permission::create(['name' => 'fixture.other']));

        $this->assertFalse($user->can('portal.access'));
        $this->assertTrue(Cache::has(config('permission.cache.key')));
        Cache::put('fixture.unrelated', 'preserved');

        $this->artisan('db:seed', ['--class' => RolePermissionSeeder::class])
            ->expectsOutput('Permission drift for employee. Missing [portal.access]. Extra [fixture.custom].')
            ->assertSuccessful();

        $this->assertFalse(Cache::has(config('permission.cache.key')));
        $this->assertSame('preserved', Cache::get('fixture.unrelated'));
        $this->assertTrue($user->fresh()->hasRole('employee'));
        $this->assertFalse($user->fresh()->can('portal.access'));
        $this->assertTrue($user->fresh()->can('fixture.custom'));
        $this->assertTrue($other->fresh()->hasPermissionTo('fixture.other'));
        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('permissions', 36);
    }

    public function test_a_second_sync_preserves_existing_roles_and_does_not_restore_revoked_employee(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $sync = app(KeycloakUserSyncService::class);
        $claims = ['iss' => self::ISSUER, 'sub' => 'repeat-login'];

        $first = $sync->sync($claims);
        $this->assertSame(['employee'], $first->getRoleNames()->all());
        $this->assertNotNull($first->employee_role_initialized_at);

        $first->assignRole(RolePermissions::DEPARTMENT_ADMIN);
        $first->removeRole(RolePermissions::EMPLOYEE);

        $second = $sync->sync($claims);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(['department_admin'], $second->getRoleNames()->all());
        $this->assertTrue($second->employee_role_initialized_at->equalTo($first->employee_role_initialized_at));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('model_has_roles', 1);

        $second->removeRole(RolePermissions::DEPARTMENT_ADMIN);
        $this->assertSame([], $sync->sync($claims)->getRoleNames()->all());
    }

    public function test_backfill_only_assigns_confirmed_eligible_users_and_never_restores_an_initialized_role(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $eligible = $this->legacyUser();
        $inactive = $this->legacyUser(['is_active' => false]);
        $unlinked = $this->legacyUser(['keycloak_sub' => null]);
        $neverSignedIn = $this->legacyUser(['last_login_at' => null]);
        $retiredRole = $this->legacyUser(['employee_role_initialized_at' => now()]);
        $admin = $this->legacyUser();
        $admin->assignRole(RolePermissions::DEPARTMENT_ADMIN);
        $directPermission = $this->legacyUser();
        $directPermission->givePermissionTo('portal.access');
        $reviewed = ['userIds' => array_map(strval(...), [$eligible->id, $inactive->id, $unlinked->id, $neverSignedIn->id, $retiredRole->id, $admin->id, $directPermission->id])];

        $this->artisan('aun:backfill-employee-role', ['--dry-run' => true])
            ->expectsOutput('User #'.$eligible->id.' needs role-history review.')
            ->assertSuccessful();
        $this->artisan('aun:backfill-employee-role', $reviewed + ['--dry-run' => true])
            ->expectsOutput('User #'.$retiredRole->id.' is ineligible or ambiguous and will be skipped.')
            ->assertSuccessful();
        $this->assertFalse($eligible->fresh()->hasRole('employee'));

        $this->artisan('aun:backfill-employee-role', $reviewed + ['--no-interaction' => true])->assertFailed();
        $this->artisan('aun:backfill-employee-role', $reviewed)
            ->expectsConfirmation('Confirm that each listed user has never held a role and should receive Employee?', 'no')
            ->assertFailed();
        $this->assertFalse($eligible->fresh()->hasRole('employee'));

        $this->artisan('aun:backfill-employee-role', $reviewed)
            ->expectsConfirmation('Confirm that each listed user has never held a role and should receive Employee?', 'yes')
            ->expectsOutput('Employee assigned to 1 reviewed users.')
            ->assertSuccessful();

        $this->assertTrue($eligible->fresh()->hasRole('employee'));
        $this->assertNotNull($eligible->fresh()->employee_role_initialized_at);
        $this->assertSame(['department_admin'], $admin->fresh()->getRoleNames()->all());
        foreach ([$inactive, $unlinked, $neverSignedIn, $retiredRole, $directPermission] as $skipped) {
            $this->assertSame([], $skipped->fresh()->getRoleNames()->all());
        }

        $eligible->removeRole(RolePermissions::EMPLOYEE);
        $this->artisan('aun:backfill-employee-role', ['userIds' => [(string) $eligible->id]])
            ->expectsOutput('User #'.$eligible->id.' is ineligible or ambiguous and will be skipped.')
            ->assertSuccessful();
        $this->assertFalse($eligible->fresh()->hasRole('employee'));
    }

    public function test_bootstrap_selects_the_exact_confirmed_identity_preserves_roles_and_logs_only_the_user_id(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $target = $this->legacyUser(['keycloak_sub' => 'CaseSensitive']);
        $other = $this->legacyUser(['keycloak_sub' => 'casesensitive', 'email' => $target->email]);
        $target->assignRole(RolePermissions::EMPLOYEE);
        Log::spy();

        $this->artisan('aun:bootstrap-super-admin', $this->bootstrapOptions($target))
            ->expectsOutput('Selected user #'.$target->id.' | '.self::ISSUER.' | CaseSensitive')
            ->expectsConfirmation('Grant Super Admin to this identity?', 'yes')
            ->assertSuccessful();

        $this->assertEqualsCanonicalizing(['employee', 'super_admin'], $target->fresh()->getRoleNames()->all());
        $this->assertFalse($other->fresh()->hasRole('super_admin'));
        Log::shouldHaveReceived('notice')->once()->with('Super Admin bootstrapped.', ['user_id' => $target->id]);
    }

    public function test_bootstrap_rejects_wrong_issuer_unknown_subject_inactive_user_and_missing_confirmation(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $target = $this->legacyUser();
        $inactive = $this->legacyUser(['is_active' => false]);

        $this->artisan('aun:bootstrap-super-admin', ['--issuer' => 'https://other.example.test', '--subject' => $target->keycloak_sub])->assertFailed();
        $this->artisan('aun:bootstrap-super-admin', ['--issuer' => self::ISSUER, '--subject' => 'unknown'])->assertFailed();
        $this->artisan('aun:bootstrap-super-admin', $this->bootstrapOptions($inactive))->assertFailed();
        $this->artisan('aun:bootstrap-super-admin', $this->bootstrapOptions($target) + ['--no-interaction' => true])
            ->expectsOutput('Interactive confirmation is required.')->assertFailed();
        $this->artisan('aun:bootstrap-super-admin', $this->bootstrapOptions($target))
            ->expectsConfirmation('Grant Super Admin to this identity?', 'no')->assertFailed();
        $this->assertDatabaseCount('model_has_roles', 0);
    }

    public function test_bootstrap_rejects_an_existing_super_admin_even_if_inactive(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = $this->legacyUser(['is_active' => false]);
        $admin->assignRole(RolePermissions::SUPER_ADMIN);

        $this->artisan('aun:bootstrap-super-admin', $this->bootstrapOptions($this->legacyUser()))
            ->expectsOutput('A Super Admin already exists.')
            ->assertFailed();
        $this->assertDatabaseCount('model_has_roles', 1);
    }

    public function test_bootstrap_rechecks_the_assignment_after_confirmation(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $winner = $this->legacyUser();
        $target = $this->legacyUser();
        $role = Role::findByName(RolePermissions::SUPER_ADMIN, RolePermissions::GUARD);
        $assigned = false;
        DB::listen(function (QueryExecuted $query) use ($winner, $role, &$assigned): void {
            if (! $assigned && str_starts_with(strtolower($query->sql), 'select exists') && str_contains($query->sql, 'model_has_roles')) {
                $assigned = true;
                $winner->assignRole($role);
            }
        });

        $this->artisan('aun:bootstrap-super-admin', $this->bootstrapOptions($target))
            ->expectsConfirmation('Grant Super Admin to this identity?', 'yes')
            ->expectsOutput('A Super Admin already exists.')
            ->assertFailed();

        $this->assertTrue($winner->fresh()->hasRole('super_admin'));
        $this->assertFalse($target->fresh()->hasRole('super_admin'));
    }

    /** @param array<string, mixed> $attributes */
    private function legacyUser(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['keycloak_issuer' => self::ISSUER, 'last_login_at' => now()]);
    }

    /** @return array<string, string> */
    private function bootstrapOptions(User $user): array
    {
        return ['--issuer' => self::ISSUER, '--subject' => $user->keycloak_sub];
    }
}
