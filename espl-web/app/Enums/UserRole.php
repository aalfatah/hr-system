<?php

namespace App\Enums;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case ADMIN_DEPT = 'admin_dept';
    case MANAGER = 'manager';
    case HR_VERIFIER = 'hr_verifier';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::ADMIN_DEPT => 'Admin Departemen',
            self::MANAGER => 'Manajer Departemen',
            self::HR_VERIFIER => 'Verifikator HR',
        };
    }

    /**
     * Daftar hak akses bawaan per role (dapat di-override checkbox oleh Super Admin).
     *
     * @return array<int, string>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SUPER_ADMIN => array_keys(self::availablePermissions()),
            self::ADMIN_DEPT => ['spl.view', 'spl.create', 'spl.edit', 'spl.submit', 'spl.print', 'shift.manage'],
            self::MANAGER => ['spl.view', 'spl.approve', 'spl.reject', 'spl.print'],
            self::HR_VERIFIER => ['spl.view', 'spl.verify_hr', 'hr.export', 'spl.print', 'shift.manage'],
        };
    }

    /**
     * Seluruh modul hak akses granular yang dapat diatur via checkbox.
     *
     * @return array<string, string>
     */
    public static function availablePermissions(): array
    {
        return [
            'spl.view' => 'Lihat Daftar & Detail SPL',
            'spl.create' => 'Buat Pengajuan SPL Baru',
            'spl.edit' => 'Edit / Hapus Draft & Revisi SPL',
            'spl.submit' => 'Submit SPL ke Approval',
            'spl.approve' => 'Approve SPL Departemen',
            'spl.reject' => 'Reject SPL Departemen',
            'spl.verify_hr' => 'Verifikasi & Isi Jam Realisasi HR',
            'hr.export' => 'Export Laporan Excel HR (.xlsx)',
            'spl.print' => 'Cetak Dokumen PDF SPL',
            'shift.manage' => 'Kelola & Import Jadwal Shift',
            'employees.manage' => 'Kelola Master Karyawan Lembur',
            'holidays.manage' => 'Kelola Master Hari Libur',
            'users.manage' => 'Manajemen User & Hak Akses',
            'departments.manage' => 'Manajemen Departemen',
            'settings.manage' => 'Pengaturan Logo & Kop Cetak PDF',
        ];
    }
}
