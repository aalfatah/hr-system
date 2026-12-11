<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SplItem extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'spl_request_id',
        'employee_id',
        'is_no_break',
        'has_manual_break_override',
        'planned_start',
        'planned_end',
        'planned_break_min',
        'planned_hours',
        'actual_start',
        'actual_end',
        'actual_break_min',
        'actual_hours',
        'calculation_meta_json',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spl_request_id' => 'integer',
            'employee_id' => 'integer',
            'is_no_break' => 'boolean',
            'has_manual_break_override' => 'boolean',
            'planned_break_min' => 'integer',
            'planned_hours' => 'decimal:2',
            'actual_break_min' => 'integer',
            'actual_hours' => 'decimal:2',
            'calculation_meta_json' => 'array',
        ];
    }

    /**
     * Prevent child item mutations once parent SPL header is VERIFIED_HR.
     */
    protected static function booted(): void
    {
        $guardImmutableParent = function (self $item): void {
            $parent = $item->splRequest()->first();
            if ($parent !== null && $parent->isImmutable()) {
                throw new LogicException(
                    "Item SPL pada dokumen {$parent->spl_number} terkunci karena berstatus VERIFIED_HR."
                );
            }
        };

        static::creating($guardImmutableParent);
        static::updating($guardImmutableParent);
        static::deleting($guardImmutableParent);
    }

    public function splRequest(): BelongsTo
    {
        return $this->belongsTo(SplRequest::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
