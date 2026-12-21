<?php

namespace App\Policies;

use App\Enums\SplStatus;
use App\Models\SplRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SplRequestPolicy
{
    /**
     * Blokir akun non-aktif sebelum pengecekan ability apa pun.
     * Tidak ada role (termasuk super_admin) yang bisa melewati kunci VERIFIED_HR.
     */
    public function before(User $user, string $ability): ?Response
    {
        if (! $user->is_active) {
            return Response::deny('Akun pengguna tidak aktif.');
        }

        return null;
    }

    public function viewAny(User $user): Response
    {
        return $user->hasPermission('spl.view')
            ? Response::allow()
            : Response::deny('Anda tidak memiliki izin melihat daftar SPL.');
    }

    /**
     * Super Admin & HR Verifier melihat semua departemen; user lain melihat departemennya
     * atau SPL non-draft yang secara eksplisit menunjuk user tersebut di approval line.
     */
    public function view(User $user, SplRequest $splRequest): Response
    {
        if (! $user->hasPermission('spl.view')) {
            return Response::deny('Anda tidak memiliki izin melihat detail SPL.');
        }

        if ($user->isSuperAdmin() || $user->isHrVerifier()) {
            return Response::allow();
        }

        if ($user->belongsToDepartment($splRequest->department_id)) {
            return Response::allow();
        }

        if ($splRequest->status !== SplStatus::DRAFT && $splRequest->isAssignedApprover($user)) {
            return Response::allow();
        }

        return Response::deny('Anda hanya dapat melihat SPL milik departemen Anda atau yang menunjuk Anda pada jalur approval.');
    }

    public function create(User $user, ?int $departmentId = null): Response
    {
        if (! $user->hasPermission('spl.create')) {
            return Response::deny('Anda tidak memiliki izin membuat pengajuan SPL.');
        }

        if ($user->isSuperAdmin()) {
            return Response::allow();
        }

        if (! $user->isAdminDept() || $user->department_id === null) {
            return Response::deny('Hanya Admin Departemen yang berwenang membuat pengajuan SPL.');
        }

        if ($departmentId !== null && $user->department_id !== $departmentId) {
            return Response::deny('Anda hanya dapat membuat SPL untuk departemen Anda sendiri.');
        }

        return Response::allow();
    }

    public function update(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeEditableMutation($user, $splRequest, 'spl.edit', 'mengubah');
    }

    public function delete(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeEditableMutation($user, $splRequest, 'spl.edit', 'menghapus');
    }

    public function submit(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeEditableMutation($user, $splRequest, 'spl.submit', 'mengajukan');
    }

    public function approve(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeManagerDecision($user, $splRequest, 'spl.approve', 'menyetujui');
    }

    public function reject(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeManagerDecision($user, $splRequest, 'spl.reject', 'menolak');
    }

    public function updateActuals(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeHrVerification($user, $splRequest, 'mengisi jam realisasi');
    }

    public function verify(User $user, SplRequest $splRequest): Response
    {
        return $this->authorizeHrVerification($user, $splRequest, 'memverifikasi');
    }

    private function denyIfImmutable(SplRequest $splRequest): ?Response
    {
        if ($splRequest->isImmutable()) {
            return Response::deny(
                'Data SPL berstatus VERIFIED_HR bersifat terkunci (immutable) untuk semua role.'
            );
        }

        return null;
    }

    private function authorizeEditableMutation(User $user, SplRequest $splRequest, string $permission, string $verb): Response
    {
        if ($immutable = $this->denyIfImmutable($splRequest)) {
            return $immutable;
        }

        if (! $user->hasPermission($permission)) {
            return Response::deny("Anda tidak memiliki izin untuk {$verb} pengajuan SPL.");
        }

        if (! $user->isSuperAdmin()) {
            if (! $user->isAdminDept()) {
                return Response::deny("Hanya Admin Departemen yang berwenang {$verb} pengajuan SPL.");
            }
            if (! $user->belongsToDepartment($splRequest->department_id)) {
                return Response::deny("Anda hanya dapat {$verb} SPL milik departemen Anda sendiri.");
            }
        }

        if (! $splRequest->status instanceof SplStatus || ! $splRequest->status->isEditableByAdminDept()) {
            return Response::deny(
                "SPL hanya dapat {$verb} ketika status masih DRAFT atau REJECTED."
            );
        }

        return Response::allow();
    }

    private function authorizeManagerDecision(User $user, SplRequest $splRequest, string $permission, string $verb): Response
    {
        if ($immutable = $this->denyIfImmutable($splRequest)) {
            return $immutable;
        }

        if (! $splRequest->status instanceof SplStatus || ! $splRequest->status->isApprovableByManager()) {
            return Response::deny(
                "Approver hanya dapat {$verb} SPL ketika berstatus SUBMITTED."
            );
        }

        $expectedApproverId = $splRequest->expectedApproverUserIdForCurrentStep();
        if ($expectedApproverId !== null) {
            if ($user->id !== $expectedApproverId) {
                $stageLabel = $splRequest->currentApprovalStageLabel();

                return Response::deny(
                    "Menunggu giliran approval berurutan ({$stageLabel}) oleh approver yang ditunjuk pada jalur approval."
                );
            }

            if ($user->isSuperAdmin()
                || $user->belongsToDepartment($splRequest->department_id)
                || $splRequest->isAssignedApprover($user)) {
                return Response::allow();
            }

            return Response::deny("Anda tidak memiliki akses untuk {$verb} SPL ini.");
        }

        if (! $user->isSuperAdmin() && ! $user->belongsToDepartment($splRequest->department_id)) {
            return Response::deny("Anda hanya dapat {$verb} SPL milik departemen Anda sendiri.");
        }

        if (! $user->hasPermission($permission)) {
            return Response::deny("Anda tidak memiliki izin untuk {$verb} pengajuan SPL.");
        }

        if (! $user->isSuperAdmin() && ! $user->isManager()) {
            return Response::deny("Hanya Manajer Departemen yang berwenang {$verb} pengajuan SPL.");
        }

        return Response::allow();
    }

    private function authorizeHrVerification(User $user, SplRequest $splRequest, string $verb): Response
    {
        if ($immutable = $this->denyIfImmutable($splRequest)) {
            return $immutable;
        }

        if (! $user->hasPermission('spl.verify_hr') || (! $user->isHrVerifier() && ! $user->isSuperAdmin())) {
            return Response::deny("Hanya Verifikator HR atau Super Admin yang berwenang {$verb} SPL.");
        }

        if (! $splRequest->status instanceof SplStatus || ! $splRequest->status->isVerifiableByHr()) {
            return Response::deny(
                "Verifikator HR hanya dapat {$verb} SPL ketika status masih APPROVED_MANAGER."
            );
        }

        return Response::allow();
    }
}
