<?php

namespace Database\Seeders;

use App\Support\Permissions;
use App\Support\Roles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission and role, then applies the role/permission matrix.
 *
 * Safe to re-run: permissions and roles are matched on name, and each role's
 * permission set is synced rather than appended.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        App::make(PermissionRegistrar::class)->forgetCachedPermissions();

        // Written in bulk: findOrCreate and syncPermissions reload every
        // permission on each call, which took seconds per run.
        $have = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $now = now();

        Permission::query()->insert(array_map(
            fn (string $name) => ['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            array_values(array_diff(array_unique(Permissions::all()), $have)),
        ));

        $ids = Permission::query()->where('guard_name', 'web')->pluck('id', 'name');

        foreach (Roles::all() as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        foreach (Roles::permissionMatrix() as $roleName => $permissions) {
            Role::findByName($roleName, 'web')->permissions()->sync(
                array_map(fn (string $name) => $ids[$name], array_values(array_unique($permissions))),
            );
        }

        // The super administrator is authorised through a Gate::before hook in
        // AuthServiceProvider, so it intentionally holds no explicit grants.
        Role::findByName(Roles::SUPER_ADMIN, 'web')->syncPermissions([]);

        App::make(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info('Seeded '.count(Permissions::all()).' permissions across '.count(Roles::all()).' roles.');
    }
}
