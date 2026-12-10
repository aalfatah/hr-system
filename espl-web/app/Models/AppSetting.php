<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        $row = static::query()->where('key', $key)->first();

        return $row?->value ?? $default;
    }

    public static function setValue(string $key, ?string $value, ?string $description = null): void
    {
        static::updateOrCreate(
            ['key' => $key],
            array_filter([
                'value' => $value,
                'description' => $description,
            ], fn ($v): bool => $v !== null || $key !== 'description')
        );
    }

    /**
     * Ambil seluruh pengaturan logo & kop cetak (PDF, Navbar Header, & Form Login).
     *
     * @return array<string, mixed>
     */
    public static function printConfig(): array
    {
        $all = static::query()->pluck('value', 'key');

        return [
            'company_name' => $all->get('company_name', 'PT. KCC GLASS INDONESIA'),
            'company_subtitle' => $all->get('company_subtitle', 'PT. KCC GLASS INDONESIA'),
            'show_logo_subtitle' => ($all->get('show_logo_subtitle', '1')) === '1',
            'logo_path' => $all->get('logo_path', ''),
            'logo_height_px' => max(24, min(120, (int) $all->get('logo_height_px', '52'))),
            'logo_width_px' => max(80, min(320, (int) $all->get('logo_width_px', '220'))),
            'navbar_logo_path' => $all->get('navbar_logo_path', ''),
            'navbar_logo_height_px' => max(20, min(64, (int) $all->get('navbar_logo_height_px', '34'))),
            'login_logo_path' => $all->get('login_logo_path', ''),
            'login_logo_height_px' => max(24, min(100, (int) $all->get('login_logo_height_px', '46'))),
        ];
    }
}
