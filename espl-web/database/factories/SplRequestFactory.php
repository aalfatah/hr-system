<?php

namespace Database\Factories;

use App\Enums\DayType;
use App\Enums\SplStatus;
use App\Models\Department;
use App\Models\SplRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SplRequest>
 */
class SplRequestFactory extends Factory
{
    protected $model = SplRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'spl_number' => sprintf('KGI-FO-HR-%04d', fake()->unique()->numberBetween(100, 9999)),
            'department_id' => Department::factory(),
            'overtime_date' => now()->toDateString(),
            'day_type' => DayType::REGULAR,
            'shift' => 'A',
            'reason' => 'Percepatan target produksi harian',
            'status' => SplStatus::DRAFT,
            'created_by' => User::factory(),
        ];
    }
}
