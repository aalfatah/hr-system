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

    public function orderBy1User(): BelongsTo
    {
        return $this->belongsTo(User::class, 'order_by_1_user_id');
    }

    public function orderBy2User(): BelongsTo
    {
        return $this->belongsTo(User::class, 'order_by_2_user_id');
    }

    public function approvedBy1User(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_1_user_id');
    }

    public function approvedBy2User(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_2_user_id');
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

    public function expectedApproverUserIdForCurrentStep(): ?int
    {
        if ($this->status !== SplStatus::SUBMITTED) {
            return null;
        }

        $step = $this->current_approval_step ?: 'APPROVED_BY_1';

        return match ($step) {
            'ORDER_BY_1' => $this->order_by_1_user_id ? (int) $this->order_by_1_user_id : null,
            'ORDER_BY_2' => $this->order_by_2_user_id ? (int) $this->order_by_2_user_id : null,
            'APPROVED_BY_1' => $this->approved_by_1_user_id ? (int) $this->approved_by_1_user_id : null,
            'APPROVED_BY_2' => $this->approved_by_2_user_id ? (int) $this->approved_by_2_user_id : null,
            default => null,
        };
    }

    public function currentApprovalStageLabel(): string
    {
        return match ($this->current_approval_step ?: 'APPROVED_BY_1') {
            'ORDER_BY_1' => 'Diperintahkan Oleh 1',
            'ORDER_BY_2' => 'Diperintahkan Oleh 2',
            'APPROVED_BY_1' => 'Disetujui Oleh 1',
            'APPROVED_BY_2' => 'Disetujui Oleh 2',
            'COMPLETED' => 'Selesai Approval Departemen',
            'REJECTED' => 'Ditolak',
            default => 'Approval Departemen',
        };
    }

    public function expectedApproverUser(): ?User
    {
        $step = $this->current_approval_step ?: 'APPROVED_BY_1';

        return match ($step) {
            'ORDER_BY_1' => $this->orderBy1User,
            'ORDER_BY_2' => $this->orderBy2User,
            'APPROVED_BY_1' => $this->approvedBy1User,
            'APPROVED_BY_2' => $this->approvedBy2User,
            default => null,
        };
    }

    public function isAssignedApprover(User $user): bool
    {
        $uid = (int) $user->id;

        return in_array($uid, array_values(array_filter([
            $this->order_by_1_user_id ? (int) $this->order_by_1_user_id : null,
            $this->order_by_2_user_id ? (int) $this->order_by_2_user_id : null,
            $this->approved_by_1_user_id ? (int) $this->approved_by_1_user_id : null,
            $this->approved_by_2_user_id ? (int) $this->approved_by_2_user_id : null,
        ])), true);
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
     * Restrict listing visibility per role, department boundary, or explicit cross-department approval line.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->isHrVerifier()) {
            return $query;
        }

        $userId = (int) $user->id;

        return $query->where(function (Builder $q) use ($user, $userId): void {
            if ($user->department_id !== null) {
                $q->where('department_id', $user->department_id);
            } else {
                $q->whereRaw('1 = 0');
            }

            $q->orWhere(function (Builder $assigned) use ($userId): void {
                $assigned->where('status', '!=', SplStatus::DRAFT->value)
                    ->where(function (Builder $cols) use ($userId): void {
                        $cols->where('order_by_1_user_id', $userId)
                            ->orWhere('order_by_2_user_id', $userId)
                            ->orWhere('approved_by_1_user_id', $userId)
                            ->orWhere('approved_by_2_user_id', $userId);
                    });
            });
        });
    }
}
