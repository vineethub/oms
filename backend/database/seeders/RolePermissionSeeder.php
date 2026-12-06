<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'view-dashboard',
            'view-customers',
            'create-customers',
            'update-customers',
            'delete-customers',
            'view-products',
            'create-products',
            'update-products',
            'delete-products',
            'adjust-stock',
            'view-orders',
            'create-orders',
            'update-orders',
            'delete-orders',
            'assign-orders',
            'update-order-status',
            'add-order-notes',
            'view-users',
            'create-users',
            'update-users',
            'delete-users',
            'view-reports',
            'view-audit-logs',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::firstOrCreate([
            'name' => 'Admin',
            'guard_name' => 'web',
        ]);

        $manager = Role::firstOrCreate([
            'name' => 'Manager',
            'guard_name' => 'web',
        ]);

        $staff = Role::firstOrCreate([
            'name' => 'Staff',
            'guard_name' => 'web',
        ]);

        // Admin gets all permissions.
        $admin->syncPermissions($permissions);

        // Manager gets operational and employee-management permissions.
        $manager->syncPermissions([
            'view-dashboard',
            'view-customers',
            'create-customers',
            'update-customers',
            'view-products',
            'create-products',
            'update-products',
            'adjust-stock',
            'view-orders',
            'create-orders',
            'update-orders',
            'assign-orders',
            'update-order-status',
            'add-order-notes',
            'view-users',
            'create-users',
            'update-users',
            'view-reports',
        ]);

        // Staff gets limited operational permissions.
        $staff->syncPermissions([
            'view-customers',
            'view-products',
            'view-orders',
            'update-order-status',
            'add-order-notes',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
