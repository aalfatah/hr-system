<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            [
                'code' => 'CUTTING',
                'name' => 'Cutting Production',
                'description' => 'Departemen pemotongan kaca lembaran dan pengolahan awal lini produksi.',
                'is_active' => true,
            ],
            [
                'code' => 'MAINTENANCE',
                'name' => 'Maintenance & Utility',
                'description' => 'Departemen pemeliharaan mesin, kelistrikan, tooling, dan utilitas pabrik.',
                'is_active' => true,
            ],
            [
                'code' => 'HR-GA',
                'name' => 'Human Resources & General Affairs',
                'description' => 'Departemen SDM, verifikasi lembur, payroll, dan urusan umum.',
                'is_active' => true,
            ],
        ];

        foreach ($departments as $dept) {
            Department::updateOrCreate(
                ['code' => $dept['code']],
                $dept
            );
        }
    }
}
