<?php

namespace Database\Seeders;

use App\Models\Designation;
use Illuminate\Database\Seeder;

class DesignationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Roles found in a small garments factory, office to floor.
        $designations = [
            'Managing Director',
            'General Manager',
            'Factory Manager',
            'Production Manager',
            'Merchandiser',
            'Accountant',
            'HR & Admin Officer',
            'Store Keeper',
            'Pattern Master',
            'Sample Man',
            'Cutting Master',
            'Cutter',
            'Line Supervisor',
            'Sewing Operator',
            'Finishing Supervisor',
            'Ironman',
            'Packer',
            'QC Inspector',
            'Helper',
            'Mechanic',
            'Sales Executive',
            'Delivery Man',
            'Security Guard',
            'Cleaner',
        ];

        foreach ($designations as $name) {
            Designation::firstOrCreate(['name' => $name]);
        }
    }
}
