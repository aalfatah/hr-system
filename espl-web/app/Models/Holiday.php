<?php

namespace App\Models;

use App\Enums\HolidayType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'holiday_date',
        'name',
        'type',
        'is_recurring',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'type' => HolidayType::class,
            'is_recurring' => 'boolean',
        ];
    }

    public function scopeOnDate(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateStr = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query->whereDate('holiday_date', $dateStr);
    }
}
