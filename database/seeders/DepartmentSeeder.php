<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // A small kids & mom garments factory, cutting to delivery.
        $departments = [
            'Management',
            'Merchandising',
            'Sampling & Pattern',
            'Cutting',
            'Sewing',
            'Finishing & Packing',
            'Quality Control',
            'Store & Inventory',
            'Maintenance',
            'Sales & Delivery',
            'Accounts & Finance',
            'HR & Admin',
        ];

        foreach ($departments as $name) {
            Department::firstOrCreate(['name' => $name]);
        }
    }
}
