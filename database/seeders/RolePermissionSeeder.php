<?php

namespace Database\Seeders;

use App\Services\Identity\RolePermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(PermissionRegistrar $registrar): void
    {
        $matrix = RolePermissions::matrix();

        $drift = DB::transaction(function () use ($matrix): array {
            $permissions = [];
            foreach ($matrix[RolePermissions::SUPER_ADMIN] as $name) {
                $permissions[$name] = Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolePermissions::GUARD]);
            }

            $messages = [];
            foreach ($matrix as $name => $expected) {
                $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => RolePermissions::GUARD]);
                if ($role->wasRecentlyCreated) {
                    $role->givePermissionTo(array_intersect_key($permissions, array_flip($expected)));

                    continue;
                }

                $actual = $role->permissions()->pluck('name')->all();
                $missing = array_diff($expected, $actual);
                $extra = array_diff($actual, $expected);
                if ($missing !== [] || $extra !== []) {
                    $messages[] = sprintf('Permission drift for %s. Missing [%s]. Extra [%s].', $name, implode(', ', $missing), implode(', ', $extra));
                }
            }

            return $messages;
        }, attempts: 3);

        $registrar->forgetCachedPermissions();

        foreach ($drift as $message) {
            if ($this->command !== null) {
                $this->command->warn($message);
            } else {
                Log::warning($message);
            }
        }
    }
}
