<?php

namespace App\Models;

use App\Enums\SplStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SplApprovalLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'spl_request_id',
        'actor_id',
        'from_status',
        'to_status',
        'notes',
        'ip_address',
        'acted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spl_request_id' => 'integer',
            'actor_id' => 'integer',
            'from_status' => SplStatus::class,
            'to_status' => SplStatus::class,
            'acted_at' => 'datetime',
        ];
    }

    /**
     * Audit trail entries are strictly append-only.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Log approval SPL bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Log approval SPL bersifat append-only dan tidak dapat dihapus.');
        });
    }

    public function splRequest(): BelongsTo
    {
        return $this->belongsTo(SplRequest::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
