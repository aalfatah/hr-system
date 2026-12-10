<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $departments = Department::pluck('id', 'code');
        $defaultPassword = Hash::make('password123');

        // Exact 3 accounts per role (3 admin_dept, 3 manager, 3 hr_verifier = 9 users)
        $users = [
            // Super Admin (tidak terikat departemen mana pun)
            [
                'email' => 'super.admin@kccglass.co.id',
                'name' => 'Super Administrator',
                'role' => UserRole::SUPER_ADMIN,
                'department_id' => null,
                'position' => 'IT & HRIS Super Admin',
            ],

            // 3 akun admin_dept (masing-masing 1 departemen)
            [
                'email' => 'admin.cutting@kccglass.co.id',
                'name' => 'Rizky Pratama',
                'role' => UserRole::ADMIN_DEPT,
                'department_id' => $departments['CUTTING'],
                'position' => 'Admin Dept Cutting',
            ],
            [
                'email' => 'admin.maintenance@kccglass.co.id',
                'name' => 'Dian Purnama',
                'role' => UserRole::ADMIN_DEPT,
                'department_id' => $departments['MAINTENANCE'],
                'position' => 'Admin Dept Maintenance',
            ],
            [
                'email' => 'admin.hrga@kccglass.co.id',
                'name' => 'Rina Kartika',
                'role' => UserRole::ADMIN_DEPT,
                'department_id' => $departments['HR-GA'],
                'position' => 'Admin Dept HR-GA',
            ],

            // 3 akun manager (masing-masing 1 departemen)
            [
                'email' => 'manager.cutting@kccglass.co.id',
                'name' => 'Hendra Wijaya',
                'role' => UserRole::MANAGER,
                'department_id' => $departments['CUTTING'],
                'position' => 'Assistant Manager Cutting',
            ],
            [
                'email' => 'manager.maintenance@kccglass.co.id',
                'name' => 'Eko Wahyudi',
                'role' => UserRole::MANAGER,
                'department_id' => $departments['MAINTENANCE'],
                'position' => 'Manager Maintenance',
            ],
            [
                'email' => 'manager.hrga@kccglass.co.id',
                'name' => 'Bambang Sutrisno',
                'role' => UserRole::MANAGER,
                'department_id' => $departments['HR-GA'],
                'position' => 'Manager HR & GA',
            ],

            // 3 akun hr_verifier (verifikator lintas seluruh departemen)
            [
                'email' => 'hr.verifier1@kccglass.co.id',
                'name' => 'Endah Pujiastuti',
                'role' => UserRole::HR_VERIFIER,
                'department_id' => $departments['HR-GA'],
                'position' => 'HR Payroll & Overtime Verifier',
            ],
            [
                'email' => 'hr.verifier2@kccglass.co.id',
                'name' => 'Siti Nurhaliza',
                'role' => UserRole::HR_VERIFIER,
                'department_id' => $departments['HR-GA'],
                'position' => 'HR Timekeeping Verifier',
            ],
            [
                'email' => 'hr.verifier3@kccglass.co.id',
                'name' => 'Wahyu Hidayat',
                'role' => UserRole::HR_VERIFIER,
                'department_id' => $departments['HR-GA'],
                'position' => 'Senior HR Verifier',
            ],
        ];

        foreach ($users as $userData) {
            User::updateOrCreate(
                ['email' => $userData['email']],
                array_merge($userData, [
                    'password' => $defaultPassword,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])
            );
        }
    }
}
