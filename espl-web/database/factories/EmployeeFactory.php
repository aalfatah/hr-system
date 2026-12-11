<?php

namespace Database\Factories;

use App\Enums\OvertimeScheme;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'employee_code' => (string) fake()->unique()->numberBetween(100100, 999999),
            'full_name' => fake()->name(),
            'position' => fake()->randomElement(['Operator', 'Foreman', 'Supervisor', 'Technician', 'Staff']),
            'group_shift' => fake()->randomElement(['A', 'B', 'Non-Shift']),
            'overtime_scheme' => OvertimeScheme::INDEX,
            'approver_email' => fake()->safeEmail(),
            'is_active' => true,
        ];
    }
}
