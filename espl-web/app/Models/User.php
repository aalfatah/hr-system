<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'department_id',
        'name',
        'email',
        'role',
        'position',
        'signature_path',
        'permissions',
        'is_active',
        'password',
    ];

    /**
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'department_id' => 'integer',
            'role' => UserRole::class,
            'permissions' => 'array',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function createdSplRequests(): HasMany
    {
        return $this->hasMany(SplRequest::class, 'created_by');
    }

    public function approvalLogs(): HasMany
    {
        return $this->hasMany(SplApprovalLog::class, 'actor_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SUPER_ADMIN;
    }

    public function isAdminDept(): bool
    {
        return $this->role === UserRole::ADMIN_DEPT;
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::MANAGER;
    }

    public function isHrVerifier(): bool
    {
        return $this->role === UserRole::HR_VERIFIER;
    }

    /**
     * Kembalikan daftar hak akses aktif (custom checkbox atau default role).
     *
     * @return array<int, string>
     */
    public function effectivePermissions(): array
    {
        if (is_array($this->permissions)) {
            return $this->permissions;
        }

        return $this->role instanceof UserRole
            ? $this->role->defaultPermissions()
            : [];
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->effectivePermissions(), true);
    }

    public function belongsToDepartment(?int $departmentId): bool
    {
        return $this->department_id !== null
            && $departmentId !== null
            && $this->department_id === $departmentId;
    }
}
