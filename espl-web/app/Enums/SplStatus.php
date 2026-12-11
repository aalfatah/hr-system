<?php

namespace App\Enums;

enum SplStatus: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case APPROVED_MANAGER = 'APPROVED_MANAGER';
    case REJECTED = 'REJECTED';
    case VERIFIED_HR = 'VERIFIED_HR';

    /**
     * Whether Admin Dept can edit, delete, or submit/resubmit this SPL.
     */
    public function isEditableByAdminDept(): bool
    {
        return match ($this) {
            self::DRAFT, self::REJECTED => true,
            default => false,
        };
    }

    /**
     * Whether Department Manager can approve or reject this SPL.
     */
    public function isApprovableByManager(): bool
    {
        return $this === self::SUBMITTED;
    }

    /**
     * Whether HR Verifier can enter actual hours and verify this SPL.
     */
    public function isVerifiableByHr(): bool
    {
        return $this === self::APPROVED_MANAGER;
    }

    /**
     * Whether the SPL record is permanently locked for all roles.
     */
    public function isImmutable(): bool
    {
        return $this === self::VERIFIED_HR;
    }

    /**
     * Human-readable status label.
     */
    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Menunggu Approval Manajer',
            self::APPROVED_MANAGER => 'Disetujui Manajer (Siap Olah HR)',
            self::REJECTED => 'Ditolak (Perlu Revisi)',
            self::VERIFIED_HR => 'Terverifikasi HR (Terkunci)',
        };
    }

    /**
     * Badge token class mapped from docs/DESIGN_TOKENS.md.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'badge-secondary',
            self::SUBMITTED => 'badge-warning',
            self::APPROVED_MANAGER => 'badge-success',
            self::REJECTED => 'badge-danger',
            self::VERIFIED_HR => 'badge-info',
        };
    }
}
