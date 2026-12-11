<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use Illuminate\Database\Seeder;

class AppSettingSeeder extends Seeder
{
    public function run(): void
    {
        AppSetting::setValue('company_name', 'PT. KCC GLASS INDONESIA', 'Nama resmi perusahaan');
        AppSetting::setValue('company_subtitle', 'PT. KCC GLASS INDONESIA', 'Sub-title di bawah logo cetak PDF');
        AppSetting::setValue('show_logo_subtitle', '1', 'Tampilkan sub-title di bawah logo (1=Ya, 0=Tidak)');
        AppSetting::setValue('logo_height_px', '52', 'Tinggi maksimum logo cetak PDF (px)');
        AppSetting::setValue('logo_width_px', '220', 'Lebar maksimum logo cetak PDF (px)');
    }
}
