<?php

namespace Database\Seeders;

use App\Enums\OvertimeScheme;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $departments = Department::pluck('id', 'code');

        $employees = [
            // CUTTING Department
            [
                'employee_code' => '100049',
                'full_name' => 'Muhammad Ulinnuha',
                'position' => 'Supervisor',
                'department_id' => $departments['CUTTING'],
                'group_shift' => 'A',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.cutting@kccglass.co.id',
            ],
            [
                'employee_code' => '100140',
                'full_name' => 'Nanang Wiyatmoko',
                'position' => 'Foreman',
                'department_id' => $departments['CUTTING'],
                'group_shift' => 'A',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.cutting@kccglass.co.id',
            ],
            [
                'employee_code' => '100142',
                'full_name' => 'Sendi Prayoga',
                'position' => 'Operator',
                'department_id' => $departments['CUTTING'],
                'group_shift' => 'A',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.cutting@kccglass.co.id',
            ],
            [
                'employee_code' => '100218',
                'full_name' => 'Fitroch Sukma Jati',
                'position' => 'Operator',
                'department_id' => $departments['CUTTING'],
                'group_shift' => 'A',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.cutting@kccglass.co.id',
            ],
            [
                'employee_code' => '100408',
                'full_name' => 'Leo Ambadi',
                'position' => 'Operator',
                'department_id' => $departments['CUTTING'],
                'group_shift' => 'B',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.cutting@kccglass.co.id',
            ],
            [
                'employee_code' => '100503',
                'full_name' => 'Hendra Wijaya',
                'position' => 'Assistant Manager',
                'department_id' => $departments['CUTTING'],
                'group_shift' => 'Non-Shift',
                'overtime_scheme' => OvertimeScheme::FLAT,
                'approver_email' => 'manager.cutting@kccglass.co.id',
            ],

            // MAINTENANCE Department
            [
                'employee_code' => '100701',
                'full_name' => 'Rian Hidayat',
                'position' => 'Technician',
                'department_id' => $departments['MAINTENANCE'],
                'group_shift' => 'Non-Shift',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.maintenance@kccglass.co.id',
            ],
            [
                'employee_code' => '100702',
                'full_name' => 'Eko Wahyudi',
                'position' => 'Supervisor',
                'department_id' => $departments['MAINTENANCE'],
                'group_shift' => 'Non-Shift',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.maintenance@kccglass.co.id',
            ],
            [
                'employee_code' => '100703',
                'full_name' => 'Bagus Setiawan',
                'position' => 'Technician',
                'department_id' => $departments['MAINTENANCE'],
                'group_shift' => 'B',
                'overtime_scheme' => OvertimeScheme::INDEX,
                'approver_email' => 'manager.maintenance@kccglass.co.id',
            ],

            // HR-GA Department
            [
                'employee_code' => '100501',
                'full_name' => 'Ahmad Fauzi',
                'position' => 'GA Staff',
                'department_id' => $departments['HR-GA'],
                'group_shift' => 'Non-Shift',
                'overtime_scheme' => OvertimeScheme::FLAT,
                'approver_email' => 'manager.hrga@kccglass.co.id',
            ],
            [
                'employee_code' => '100502',
                'full_name' => 'Endah Pujiastuti',
                'position' => 'HR Staff',
                'department_id' => $departments['HR-GA'],
                'group_shift' => 'Non-Shift',
                'overtime_scheme' => OvertimeScheme::FLAT,
                'approver_email' => 'manager.hrga@kccglass.co.id',
            ],
            [
                'employee_code' => '100504',
                'full_name' => 'Rina Kartika',
                'position' => 'HR Admin',
                'department_id' => $departments['HR-GA'],
                'group_shift' => 'Non-Shift',
                'overtime_scheme' => OvertimeScheme::FLAT,
                'approver_email' => 'manager.hrga@kccglass.co.id',
            ],
        ];

        foreach ($employees as $employeeData) {
            Employee::updateOrCreate(
                ['employee_code' => $employeeData['employee_code']],
                array_merge($employeeData, ['is_active' => true])
            );
        }
    }
}
