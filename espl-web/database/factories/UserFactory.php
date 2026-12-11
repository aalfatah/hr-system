<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => UserRole::ADMIN_DEPT,
            'position' => 'Staff Admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::SUPER_ADMIN,
            'position' => 'Super Administrator',
        ]);
    }

    public function adminDept(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::ADMIN_DEPT,
            'position' => 'Admin Departemen',
        ]);
    }

    public function manager(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::MANAGER,
            'position' => 'Manager',
        ]);
    }

    public function hrVerifier(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::HR_VERIFIER,
            'position' => 'HR Verifier',
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }
}
