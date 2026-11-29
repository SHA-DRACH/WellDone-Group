<?php

use App\Support\Permissions;
use App\Support\Roles;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds the new permissions to the roles of an existing site without touching
 * anything an administrator changed in them. A new site gets them from
 * RolePermissionSeeder, which resets every role to the matrix.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Role::query()->exists()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $new = [
            ...Permissions::forModule('company_documents'),
            ...Permissions::forModule('document_register'),
            ...Permissions::forModule('site_text'),
        ];

        foreach ($new as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (Roles::permissionMatrix() as $name => $permissions) {
            $grant = array_intersect($new, $permissions);

            if ($name === Roles::DIVISION_MANAGER) {
                $grant[] = Permissions::DIVISIONS_UPDATE;
            }

            Role::query()->where(['name' => $name, 'guard_name' => 'web'])->first()
                ?->givePermissionTo(array_values($grant));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Left in place: removing them could undo an administrator's choice.
    }
};
