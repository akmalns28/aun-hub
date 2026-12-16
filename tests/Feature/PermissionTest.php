<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationVisibility;
use App\Models\User;
use App\Services\ApplicationAccess;
use App\Services\Identity\RolePermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Exceptions\GuardDoesNotMatch;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_users_inherit_web_permissions_from_assigned_roles_and_lose_them_after_role_removal(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'fixture-reviewer']);
        $permission = Permission::create(['name' => 'fixture.reports.view']);

        $this->assertSame('web', $role->guard_name);
        $this->assertSame('web', $permission->guard_name);
        $this->assertFalse($user->can($permission->name));

        $role->givePermissionTo($permission);
        $user->assignRole($role);

        $this->assertTrue($user->fresh()->hasRole($role));
        $this->assertTrue($user->fresh()->can($permission->name));
        $this->assertFalse($user->hasDirectPermission($permission));
        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'role_id' => $role->id,
        ]);

        $user->removeRole($role);

        $this->assertFalse($user->fresh()->can($permission->name));
        $this->assertDatabaseCount('model_has_roles', 0);
    }

    public function test_a_direct_permission_can_be_granted_and_revoked_without_a_role(): void
    {
        $user = User::factory()->create();
        $permission = Permission::create(['name' => 'fixture.reports.export']);

        $user->givePermissionTo($permission);

        $this->assertTrue($user->fresh()->can($permission->name));
        $this->assertDatabaseHas('model_has_permissions', [
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'permission_id' => $permission->id,
        ]);
        $this->assertDatabaseCount('model_has_roles', 0);

        $user->revokePermissionTo($permission);

        $this->assertFalse($user->fresh()->can($permission->name));
        $this->assertDatabaseCount('model_has_permissions', 0);
    }

    public function test_the_standard_tables_enforce_unique_assignments_and_cascade_deleted_roles_and_permissions(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'fixture-operator']);
        $permission = Permission::create(['name' => 'fixture.jobs.view']);

        foreach (['roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->assertTrue(Schema::hasIndex('roles', ['name', 'guard_name'], 'unique'));
        $this->assertTrue(Schema::hasIndex('permissions', ['name', 'guard_name'], 'unique'));
        $this->assertTrue(Schema::hasIndex('model_has_roles', ['role_id', 'model_id', 'model_type'], 'primary'));
        $this->assertTrue(Schema::hasIndex('model_has_permissions', ['permission_id', 'model_id', 'model_type'], 'primary'));
        $this->assertTrue(Schema::hasIndex('role_has_permissions', ['permission_id', 'role_id'], 'primary'));
        $this->assertFalse(Schema::hasColumn('roles', 'team_id'));

        $role->givePermissionTo($permission);
        $user->assignRole($role);
        $user->givePermissionTo($permission);

        $role->delete();
        $permission->delete();

        $this->assertDatabaseCount('role_has_permissions', 0);
        $this->assertDatabaseCount('model_has_roles', 0);
        $this->assertDatabaseCount('model_has_permissions', 0);
        $this->assertModelExists($user);
    }

    public function test_permission_changes_invalidate_the_permission_cache_without_flushing_other_keys(): void
    {
        config(['cache.default' => 'database']);
        $cache = Cache::store();
        $registrar = app(PermissionRegistrar::class);
        $registrar->initializeCache();
        $this->assertSame($cache->getStore(), $registrar->getCacheStore());

        $user = User::factory()->create();
        $role = Role::create(['name' => 'fixture-cache-role']);
        $permission = Permission::create(['name' => 'fixture.cache.view']);
        $user->assignRole($role);
        $cache->put('fixture.unrelated', 'keep');
        $cache->put('spatie.permission.cache', 'another application');
        $key = config('permission.cache.key');

        $this->assertFalse($user->can($permission->name));
        $this->assertTrue($cache->has($key));

        $role->givePermissionTo($permission);

        $this->assertFalse($cache->has($key));
        $this->assertTrue($user->fresh()->can($permission->name));
        $this->assertTrue($cache->has($key));

        $role->revokePermissionTo($permission);

        $this->assertFalse($cache->has($key));
        $this->assertFalse($user->fresh()->can($permission->name));
        $this->assertSame('keep', $cache->get('fixture.unrelated'));
        $this->assertSame('another application', $cache->get('spatie.permission.cache'));
    }

    #[DataProvider('assignments')]
    public function test_a_user_rejects_assignments_from_a_different_guard(string $model, string $method): void
    {
        config(['auth.guards.fixture' => ['driver' => 'session', 'provider' => 'users']]);
        $user = User::factory()->create();
        $assignment = $model::create(['name' => 'fixture-other-guard', 'guard_name' => 'fixture']);

        $this->expectException(GuardDoesNotMatch::class);
        $user->{$method}($assignment);
    }

    public static function assignments(): array
    {
        return [
            'role' => [Role::class, 'assignRole'],
            'permission' => [Permission::class, 'givePermissionTo'],
        ];
    }

    public function test_role_and_permission_attributes_are_not_mass_assignable(): void
    {
        $user = new User;

        $this->assertFalse($user->isFillable('roles'));
        $this->assertFalse($user->isFillable('permissions'));
        $this->assertFalse($user->isFillable('guard_name'));
    }

    public function test_spatie_super_admin_permissions_do_not_bypass_private_application_scope(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(RolePermissions::SUPER_ADMIN);
        $access = new ApplicationAccess;
        $status = ApplicationStatus::Published;
        $visibility = ApplicationVisibility::Private;
        $scope = ['ownerDepartmentId' => 10, 'allowedDivisionIds' => [42], 'memberDivisionIds' => [65]];

        $this->assertTrue($user->can(['portal.access', 'application.view', 'application.launch']));
        $this->assertFalse($access->canView($visibility, $status, $user, true, $user->is_active, $scope));
        $this->assertFalse($access->canLaunch($visibility, $status, $user, true, $user->is_active, $scope));

        $scope['memberDivisionIds'][] = 42;
        $this->assertTrue($access->canLaunch($visibility, $status, $user, true, $user->is_active, $scope));

        Role::findByName(RolePermissions::SUPER_ADMIN, RolePermissions::GUARD)->revokePermissionTo('application.launch');
        $user = $user->fresh();
        $this->assertTrue($access->canView($visibility, $status, $user, true, $user->is_active, $scope));
        $this->assertFalse($access->canLaunch($visibility, $status, $user, true, $user->is_active, $scope));
    }
}
