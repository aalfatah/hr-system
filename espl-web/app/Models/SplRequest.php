<?php

namespace App\Models;

use App\Enums\DayType;
use App\Enums\SplStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SplRequest extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'spl_number',
        'department_id',
        'overtime_date',
        'day_type',
        'shift',
        'reason',
        'status',
        'current_approval_step',
        'created_by',
        'submitted_at',
        'order_by_1_user_id',
        'order_by_1_name',
        'order_by_1_pos',
        'order_by_1_at',
        'order_by_2_user_id',
        'order_by_2_name',
        'order_by_2_pos',
        'order_by_2_at',
        'approved_by_1_user_id',
        'approved_by_1_name',
        'approved_by_1_pos',
        'approved_by_1_at',
        'approved_by_2_user_id',
        'approved_by_2_name',
        'approved_by_2_pos',
        'approved_by_2_at',
        'manager_approved_by',
        'manager_approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_note',
        'hr_verified_by',
        'hr_verified_at',
        'digital_signature_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'department_id' => 'integer',
            'overtime_date' => 'date',
            'day_type' => DayType::class,
            'status' => SplStatus::class,
            'created_by' => 'integer',
            'submitted_at' => 'datetime',
            'order_by_1_user_id' => 'integer',
            'order_by_1_at' => 'datetime',
            'order_by_2_user_id' => 'integer',
            'order_by_2_at' => 'datetime',
            'approved_by_1_user_id' => 'integer',
            'approved_by_1_at' => 'datetime',
            'approved_by_2_user_id' => 'integer',
            'approved_by_2_at' => 'datetime',
            'manager_approved_by' => 'integer',
            'manager_approved_at' => 'datetime',
            'rejected_by' => 'integer',
            'rejected_at' => 'datetime',
            'hr_verified_by' => 'integer',
            'hr_verified_at' => 'datetime',
        ];
    }

    /**
     * Enforce database-level immutability once status reaches VERIFIED_HR.
     */
    protected static function booted(): void
    {
        static::updating(function (self $splRequest): void {
            if ($splRequest->wasImmutable()) {
                throw new LogicException(
                    "SPL {$splRequest->spl_number} sudah berstatus VERIFIED_HR dan terkunci (immutable)."
                );
            }
        });

        static::deleting(function (self $splRequest): void {
            if ($splRequest->wasImmutable() || $splRequest->isImmutable()) {
                throw new LogicException(
                    "SPL {$splRequest->spl_number} sudah berstatus VERIFIED_HR dan tidak dapat dihapus."
                );
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function managerApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_approved_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function hrVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_verified_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SplItem::class);
    }

    public function approvalLogs(): HasMany
    {
        return $this->hasMany(SplApprovalLog::class)
            ->orderBy('acted_at')
            ->orderBy('id');
    }

    public function isImmutable(): bool
    {
        return $this->status === SplStatus::VERIFIED_HR;
    }

    /**
     * Check whether the persisted original status before modification was VERIFIED_HR.
     */
    public function wasImmutable(): bool
    {
        $original = $this->getOriginal('status');
        $status = $original instanceof SplStatus
            ? $original
            : SplStatus::tryFrom((string) $original);

        return $status === SplStatus::VERIFIED_HR;
    }

    /**
     * Restrict listing visibility per role & department boundary.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->isHrVerifier()) {
            return $query;
        }

        if ($user->department_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('department_id', $user->department_id);
    }
}
