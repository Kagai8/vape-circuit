<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    public const PERMISSIONS = [
        'dashboard.view',
        'categories.view',
        'categories.manage',
        'products.view',
        'products.manage',
        'products.import',
        'stock.adjust',
        'orders.view',
        'orders.manage',
        'customers.view',
        'customers.manage',
        'reports.view',
        'audit.view',
        'content.manage',
        'enquiries.view',
        'enquiries.manage',
        'settings.manage',
        'staff.manage',
    ];

    /**
     * @var list<string>
     */
    public const STAFF_PERMISSIONS = [
        'dashboard.view',
        'categories.view',
        'categories.manage',
        'products.view',
        'products.manage',
        'stock.adjust',
        'orders.view',
        'orders.manage',
        'customers.view',
        'customers.manage',
        'reports.view',
        'enquiries.view',
        'enquiries.manage',
    ];

    /**
     * Seed the default back-office roles and permissions.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findOrCreate('admin', 'web')->syncPermissions(self::PERMISSIONS);
        Role::findOrCreate('staff', 'web')->syncPermissions(self::STAFF_PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
