<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The Shop Manager sees no HR data (employees, attendance, leave, payroll).
 */
return new class extends Migration
{
    protected array $hrm = [
        'hrm.view', 'hrm.create', 'hrm.edit', 'hrm.delete', 'hrm.approve',
        'employees.view', 'employees.create', 'employees.edit',
    ];

    public function up(): void
    {
        $role = Role::where('name', 'Shop Manager')->first();

        if (! $role) {
            return;
        }

        $held = $role->permissions()->whereIn('name', $this->hrm)->get();

        if ($held->isNotEmpty()) {
            $role->revokePermissionTo($held);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'Shop Manager')->first()?->givePermissionTo(['hrm.view', 'hrm.approve']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
