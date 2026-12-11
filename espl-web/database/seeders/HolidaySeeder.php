<?php

namespace Database\Seeders;

use App\Enums\HolidayType;
use App\Models\Holiday;
use Illuminate\Database\Seeder;

class HolidaySeeder extends Seeder
{
    public function run(): void
    {
        $holidays = [
            [
                'holiday_date' => '2026-01-01',
                'name' => 'Tahun Baru 2026 Masehi',
                'type' => HolidayType::NATIONAL,
                'is_recurring' => true,
                'notes' => 'Hari libur nasional tahun baru masehi.',
            ],
            [
                'holiday_date' => '2026-03-20',
                'name' => 'Cuti Bersama Hari Raya Idul Fitri 1447 H',
                'type' => HolidayType::COLLECTIVE_LEAVE,
                'is_recurring' => false,
                'notes' => 'Cuti bersama resmi SKB 3 Menteri.',
            ],
            [
                'holiday_date' => '2026-03-21',
                'name' => 'Hari Raya Idul Fitri 1447 H',
                'type' => HolidayType::NATIONAL,
                'is_recurring' => false,
                'notes' => 'Hari libur nasional keagamaan.',
            ],
            [
                'holiday_date' => '2026-05-01',
                'name' => 'Hari Buruh Internasional',
                'type' => HolidayType::NATIONAL,
                'is_recurring' => true,
                'notes' => 'Hari libur nasional.',
            ],
            [
                'holiday_date' => '2026-08-17',
                'name' => 'Hari Kemerdekaan Republik Indonesia ke-81',
                'type' => HolidayType::NATIONAL,
                'is_recurring' => true,
                'notes' => 'Hari proklamasi kemerdekaan RI.',
            ],
            [
                'holiday_date' => '2026-12-25',
                'name' => 'Hari Raya Natal',
                'type' => HolidayType::NATIONAL,
                'is_recurring' => true,
                'notes' => 'Hari libur nasional keagamaan.',
            ],
            [
                'holiday_date' => '2026-12-26',
                'name' => 'Cuti Bersama Akhir Tahun PT. KCC Glass Indonesia',
                'type' => HolidayType::COMPANY,
                'is_recurring' => false,
                'notes' => 'Hari libur operasional perusahaan.',
            ],
        ];

        foreach ($holidays as $holiday) {
            $existing = Holiday::onDate($holiday['holiday_date'])->first();

            if ($existing) {
                $existing->update($holiday);
            } else {
                Holiday::create($holiday);
            }
        }
    }
}
