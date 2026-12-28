<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Default roles become Super Admin, Admin, Factory Manager, Production
 * Supervisor, Shop Manager and Employee: "Manager" is renamed Factory
 * Manager (its users and permissions stay), Shop Manager is added, and HR
 * and Accountant go when nobody holds them (Admin covers that work).
 * Roles an admin has changed are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Role::where('name', 'Super Admin')->exists()) {
            return; // Fresh database: RolePermissionSeeder sets the roles up.
        }

        if (! Role::where('name', 'Factory Manager')->exists()) {
            Role::where('name', 'Manager')->update(['name' => 'Factory Manager']);
        }

        if (! Role::where('name', 'Shop Manager')->exists()) {
            $names = [
                'inventory.view', 'inventory.approve',
                'parties.view', 'parties.create', 'parties.edit',
                'sales.view', 'sales.create', 'sales.edit', 'sales.approve',
                'tasks.view', 'tasks.create', 'tasks.edit',
                'hrm.view', 'hrm.approve',
                'reports.view',
            ];
            Role::create(['name' => 'Shop Manager', 'guard_name' => 'web'])
                ->syncPermissions(Permission::whereIn('name', $names)->where('guard_name', 'web')->get());
        }

        foreach (['HR', 'Accountant'] as $name) {
            $role = Role::where('name', $name)->first();

            if ($role && $role->users()->doesntExist()) {
                $role->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Role::where('name', 'Manager')->exists()) {
            Role::where('name', 'Factory Manager')->update(['name' => 'Manager']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
