<?php

namespace App\Http\Controllers;

use App\Enums\SplStatus;
use App\Http\Requests\RejectSplRequest;
use App\Models\SplApprovalLog;
use App\Models\SplRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SplApprovalController extends Controller
{
    public function approve(Request $request, SplRequest $splRequest): JsonResponse|RedirectResponse
    {
        $this->authorize('approve', $splRequest);

        $notes = trim((string) $request->input('notes', 'Disetujui oleh Manajer Departemen.'));
        $finalReached = true;

        DB::transaction(function () use ($request, $splRequest, $notes, &$finalReached): void {
            $now = now('Asia/Jakarta');
            $fromStatus = $splRequest->status;
            $actor = $request->user();
            $step = $splRequest->current_approval_step ?: 'APPROVED_BY_1';

            $updates = [];
            $logNote = $notes !== '' ? $notes : 'Disetujui.';

            if ($step === 'ORDER_BY_1') {
                $updates['order_by_1_user_id'] = $splRequest->order_by_1_user_id ?: $actor->id;
                $updates['order_by_1_name'] = $actor->name;
                $updates['order_by_1_pos'] = $actor->position ?: $actor->role->label();
                $updates['order_by_1_at'] = $now;

                if (! empty($splRequest->order_by_2_user_id) || ! empty($splRequest->order_by_2_name)) {
                    $updates['current_approval_step'] = 'ORDER_BY_2';
                    $finalReached = false;
                    $logNote = "Diperintahkan Oleh 1 oleh {$actor->name}. Menunggu Diperintahkan Oleh 2 ({$splRequest->order_by_2_name}).";
                } else {
                    $updates['current_approval_step'] = 'APPROVED_BY_1';
                    $finalReached = false;
                    $nextName = $splRequest->approved_by_1_name ?: 'Manajer Departemen';
                    $logNote = "Diperintahkan Oleh 1 oleh {$actor->name}. Menunggu Disetujui Oleh 1 ({$nextName}).";
                }
            } elseif ($step === 'ORDER_BY_2') {
                $updates['order_by_2_user_id'] = $splRequest->order_by_2_user_id ?: $actor->id;
                $updates['order_by_2_name'] = $actor->name;
                $updates['order_by_2_pos'] = $actor->position ?: $actor->role->label();
                $updates['order_by_2_at'] = $now;
                $updates['current_approval_step'] = 'APPROVED_BY_1';
                $finalReached = false;
                $nextName = $splRequest->approved_by_1_name ?: 'Manajer Departemen';
                $logNote = "Diperintahkan Oleh 2 oleh {$actor->name}. Menunggu Disetujui Oleh 1 ({$nextName}).";
            } elseif ($step === 'APPROVED_BY_1' && (! empty($splRequest->approved_by_2_user_id) || ! empty($splRequest->approved_by_2_name))) {
                $updates['approved_by_1_user_id'] = $splRequest->approved_by_1_user_id ?: $actor->id;
                $updates['approved_by_1_name'] = $actor->name;
                $updates['approved_by_1_pos'] = $actor->position ?: $actor->role->label();
                $updates['approved_by_1_at'] = $now;
                $updates['current_approval_step'] = 'APPROVED_BY_2';
                $finalReached = false;
                $logNote = "Disetujui Oleh 1 oleh {$actor->name}. Menunggu Disetujui Oleh 2 ({$splRequest->approved_by_2_name}).";
            } else {
                // Tahap akhir persetujuan Departemen (APPROVED_BY_1 tunggal atau APPROVED_BY_2) -> APPROVED_MANAGER
                if ($step === 'APPROVED_BY_2') {
                    $updates['approved_by_2_user_id'] = $splRequest->approved_by_2_user_id ?: $actor->id;
                    $updates['approved_by_2_name'] = $actor->name;
                    $updates['approved_by_2_pos'] = $actor->position ?: $actor->role->label();
                    $updates['approved_by_2_at'] = $now;
                    $logNote = "Disetujui Oleh 2 oleh {$actor->name}. Seluruh approval departemen selesai, menunggu Verifikasi HR.";
                } else {
                    $updates['approved_by_1_user_id'] = $splRequest->approved_by_1_user_id ?: $actor->id;
                    $updates['approved_by_1_name'] = $actor->name;
                    $updates['approved_by_1_pos'] = $actor->position ?: $actor->role->label();
                    $updates['approved_by_1_at'] = $now;
                    $logNote = "Disetujui Oleh 1 oleh {$actor->name}. Menunggu Verifikasi HR.";
                }

                $updates['status'] = SplStatus::APPROVED_MANAGER;
                $updates['current_approval_step'] = 'COMPLETED';
                $updates['manager_approved_by'] = $actor->id;
                $updates['manager_approved_at'] = $now;
                $finalReached = true;
            }

            $splRequest->update($updates);

            SplApprovalLog::create([
                'spl_request_id' => $splRequest->id,
                'actor_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $finalReached ? SplStatus::APPROVED_MANAGER : SplStatus::SUBMITTED,
                'notes' => $logNote,
                'ip_address' => $request->ip(),
                'acted_at' => $now,
            ]);
        });

        $msg = $finalReached
            ? 'SPL berhasil disetujui Manajer Departemen.'
            : 'Approval tahap saat ini tercatat; menunggu tahap persetujuan berikutnya.';

        if ($request->expectsJson()) {
            $splRequest->refresh()->load(['managerApprover', 'approvalLogs.actor']);

            return response()->json([
                'message' => $msg,
                'data' => $splRequest,
            ]);
        }

        return redirect()->route('spl.show', $splRequest)->with('success', $msg);
    }

    public function reject(RejectSplRequest $request, SplRequest $splRequest): JsonResponse|RedirectResponse
    {
        $this->authorize('reject', $splRequest);

        $notes = (string) $request->validated('notes');

        DB::transaction(function () use ($request, $splRequest, $notes): void {
            $now = now('Asia/Jakarta');
            $fromStatus = $splRequest->status;

            $splRequest->update([
                'status' => SplStatus::REJECTED,
                'current_approval_step' => 'REJECTED',
                'rejected_by' => $request->user()->id,
                'rejected_at' => $now,
                'rejection_note' => $notes,
            ]);

            SplApprovalLog::create([
                'spl_request_id' => $splRequest->id,
                'actor_id' => $request->user()->id,
                'from_status' => $fromStatus,
                'to_status' => SplStatus::REJECTED,
                'notes' => $notes,
                'ip_address' => $request->ip(),
                'acted_at' => $now,
            ]);
        });

        if ($request->expectsJson()) {
            $splRequest->refresh()->load(['rejector', 'approvalLogs.actor']);

            return response()->json([
                'message' => 'SPL ditolak dengan catatan revisi.',
                'data' => $splRequest,
            ]);
        }

        return redirect()->route('spl.show', $splRequest)
            ->with('success', 'SPL ditolak dengan catatan revisi untuk Admin Departemen.');
    }
}
