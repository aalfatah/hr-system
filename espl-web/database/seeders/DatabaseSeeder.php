<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        if (app()->isProduction()) {
            $this->call([
                AppSettingSeeder::class,
                UserSeeder::class,
            ]);

            return;
        }

        $this->call([
            DepartmentSeeder::class,
            AppSettingSeeder::class,
            UserSeeder::class,
            EmployeeSeeder::class,
            HolidaySeeder::class,
            SplSampleSeeder::class,
        ]);

        // $this->call([
        //     DepartmentSeeder::class,
        //     UserSeeder::class,
        //     EmployeeSeeder::class,
        //     HolidaySeeder::class,
        //     SplSampleSeeder::class,
        // ]);
    }
}
