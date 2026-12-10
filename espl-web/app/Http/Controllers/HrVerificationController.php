<?php

namespace App\Http\Controllers;

use App\Enums\SplStatus;
use App\Exceptions\RustEngineUnavailableException;
use App\Exceptions\RustEngineValidationException;
use App\Http\Requests\ExportSplRequest;
use App\Http\Requests\VerifyHrSplRequest;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\SplApprovalLog;
use App\Models\SplItem;
use App\Models\SplRequest;
use App\Services\RustEngineService;
use App\Services\SplWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HrVerificationController extends Controller
{
    public function __construct(
        private readonly SplWorkflowService $workflow,
        private readonly RustEngineService $rustEngine
    ) {}

    /**
     * Halaman Verifikasi HR & Filter Periode Cut-off 16-15 serta tombol Export Excel.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user || (! $user->isHrVerifier() && ! $user->isSuperAdmin() && ! $user->hasPermission('spl.verify_hr'))) {
            abort(403, 'Hanya Verifikator HR atau Super Admin yang berwenang mengakses halaman Verifikasi HR.');
        }

        $defaultCutoff = $this->workflow->getCutoffDateRange(now('Asia/Jakarta')->toDateString());
        $cutoffYear = $request->integer('cutoff_year') ?: $defaultCutoff['period_year'];
        $cutoffMonth = $request->integer('cutoff_month') ?: $defaultCutoff['period_month'];
        $cutoffMonth = max(1, min(12, $cutoffMonth));

        $cutoffRange = $this->workflow->getCutoffRangeForPeriod($cutoffYear, $cutoffMonth);

        $query = SplRequest::query()
            ->with(['department', 'creator', 'managerApprover', 'hrVerifier', 'items.employee'])
            ->whereDate('overtime_date', '>=', $cutoffRange['start_date'])
            ->whereDate('overtime_date', '<=', $cutoffRange['end_date'])
            ->orderByDesc('overtime_date')
            ->orderByDesc('id');

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        $statusFilter = strtoupper((string) $request->query('status', 'ALL'));
        if ($statusFilter !== '' && $statusFilter !== 'ALL') {
            $query->where('status', $statusFilter);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('spl_number', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
            });
        }

        $splRequests = $query->paginate(15)->withQueryString();

        $summaryBase = SplRequest::query()
            ->whereDate('overtime_date', '>=', $cutoffRange['start_date'])
            ->whereDate('overtime_date', '<=', $cutoffRange['end_date']);

        if ($request->filled('department_id')) {
            $summaryBase->where('department_id', $request->integer('department_id'));
        }

        $readyCount = (clone $summaryBase)->where('status', SplStatus::APPROVED_MANAGER)->count();
        $verifiedCount = (clone $summaryBase)->where('status', SplStatus::VERIFIED_HR)->count();

        return view('hr.verification', [
            'splRequests' => $splRequests,
            'departments' => Department::active()->orderBy('name')->get(),
            'cutoffRange' => $cutoffRange,
            'readyCount' => $readyCount,
            'verifiedCount' => $verifiedCount,
            'filters' => [
                'cutoff_year' => $cutoffYear,
                'cutoff_month' => $cutoffMonth,
                'department_id' => $request->query('department_id', ''),
                'status' => $statusFilter,
                'search' => $request->query('search', ''),
            ],
        ]);
    }

    /**
     * Halaman input jam realisasi & eksekusi VERIFY untuk SPL berstatus APPROVED_MANAGER.
     */
    public function showVerifyForm(SplRequest $splRequest): View
    {
        $this->authorize('verify', $splRequest);

        $splRequest->load(['department', 'creator', 'managerApprover', 'items.employee']);

        $holidays = Holiday::query()
            ->pluck('holiday_date')
            ->map(fn ($d): string => $d instanceof Carbon ? $d->toDateString() : Carbon::parse((string) $d)->toDateString())
            ->values()
            ->all();

        return view('hr.verify-form', [
            'splRequest' => $splRequest,
            'holidays' => $holidays,
        ]);
    }

    /**
     * Input jam realisasi per item, hitung ulang actual_hours via Rust, dan kunci status VERIFIED_HR.
     */
    public function verify(VerifyHrSplRequest $request, SplRequest $splRequest): JsonResponse|RedirectResponse
    {
        $this->authorize('updateActuals', $splRequest);
        $this->authorize('verify', $splRequest);

        $validated = $request->validated();
        $splRequest->load('items');

        /** @var \Illuminate\Support\Collection<int, SplItem> $existingById */
        $existingById = $splRequest->items->keyBy('id');
        $submittedItems = collect($validated['items']);

        foreach ($submittedItems as $itemInput) {
            if (! $existingById->has((int) $itemInput['spl_item_id'])) {
                throw ValidationException::withMessages([
                    'items' => ['Terdapat spl_item_id yang bukan milik SPL ini.'],
                ]);
            }
        }

        if ($submittedItems->count() !== $existingById->count()) {
            throw ValidationException::withMessages([
                'items' => ['Seluruh baris karyawan pada SPL harus diisi realisasinya sebelum VERIFY.'],
            ]);
        }

        $calcPayloadItems = $submittedItems->map(function (array $row) use ($existingById): array {
            /** @var SplItem $dbItem */
            $dbItem = $existingById->get((int) $row['spl_item_id']);

            return [
                'employee_id' => $dbItem->employee_id,
                'start_time' => $row['actual_start'],
                'finish_time' => $row['actual_end'],
                'break_min' => (int) ($row['actual_break_min'] ?? $dbItem->planned_break_min),
                'is_no_break' => array_key_exists('is_no_break', $row)
                    ? (bool) $row['is_no_break']
                    : $dbItem->is_no_break,
                'has_manual_break_override' => array_key_exists('has_manual_break_override', $row)
                    ? (bool) $row['has_manual_break_override']
                    : $dbItem->has_manual_break_override,
            ];
        })->all();

        $overtimeDate = $splRequest->overtime_date->toDateString();

        $this->workflow->assertNoTimeConflicts($overtimeDate, $calcPayloadItems, $splRequest->id);

        $calculation = $this->workflow->calculateWithRust(
            overtimeDate: $overtimeDate,
            dayType: $splRequest->day_type->value,
            rawItems: $calcPayloadItems,
            excludeSplId: $splRequest->id,
            failOnBlockingWarnings: true,
        );
        $calcByEmp = $calculation['items_by_employee'];

        DB::transaction(function () use ($request, $splRequest, $submittedItems, $existingById, $calcByEmp, $validated): void {
            $now = now('Asia/Jakarta');
            $fromStatus = $splRequest->status;

            foreach ($submittedItems as $row) {
                /** @var SplItem $dbItem */
                $dbItem = $existingById->get((int) $row['spl_item_id']);
                $meta = $calcByEmp[$dbItem->employee_id] ?? [];

                $dbItem->update([
                    'actual_start' => $row['actual_start'],
                    'actual_end' => $row['actual_end'],
                    'actual_break_min' => (int) ($row['actual_break_min'] ?? $dbItem->planned_break_min),
                    'actual_hours' => (float) ($meta['actual_hours'] ?? 0),
                    'calculation_meta_json' => $meta,
                    'notes' => $row['notes'] ?? $dbItem->notes,
                ]);
            }

            $signatureToken = hash_hmac(
                'sha256',
                $splRequest->spl_number.'|'.$now->toIso8601String().'|'.Str::uuid(),
                (string) config('app.key')
            );

            $splRequest->update([
                'status' => SplStatus::VERIFIED_HR,
                'hr_verified_by' => $request->user()->id,
                'hr_verified_at' => $now,
                'digital_signature_token' => $signatureToken,
            ]);

            SplApprovalLog::create([
                'spl_request_id' => $splRequest->id,
                'actor_id' => $request->user()->id,
                'from_status' => $fromStatus,
                'to_status' => SplStatus::VERIFIED_HR,
                'notes' => trim((string) ($validated['notes'] ?? '')) ?: 'Realisasi jam diverifikasi oleh HR dan dokumen dikunci (VERIFIED_HR).',
                'ip_address' => $request->ip(),
                'acted_at' => $now,
            ]);
        });

        if ($request->expectsJson()) {
            $splRequest->refresh()->load(['items.employee', 'hrVerifier', 'approvalLogs.actor']);

            return response()->json([
                'message' => 'SPL berhasil diverifikasi HR dan dikunci permanen (VERIFIED_HR).',
                'data' => $splRequest,
            ]);
        }

        return redirect()->route('spl.show', $splRequest)
            ->with('success', "SPL {$splRequest->spl_number} berhasil diverifikasi HR dan dikunci permanen (VERIFIED_HR).");
    }

    /**
     * Download laporan Excel (.xlsx) HR melalui Rust POST /internal/export (PostgreSQL)
     * atau POST /internal/export-rows (SQLite / driver lain).
     */
    public function exportExcel(ExportSplRequest $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isHrVerifier() && ! $user->isSuperAdmin() && ! $user->hasPermission('hr.export'))) {
            abort(403, 'Hanya Verifikator HR atau Super Admin yang berwenang mengunduh laporan Excel HR.');
        }

        $validated = $request->validated();
        $filters = [
            'cutoff_year' => isset($validated['cutoff_year']) ? (int) $validated['cutoff_year'] : null,
            'cutoff_month' => isset($validated['cutoff_month']) ? (int) $validated['cutoff_month'] : null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'department_id' => isset($validated['department_id']) ? (int) $validated['department_id'] : null,
            'status' => $validated['status'] ?? null,
            'search' => $validated['search'] ?? null,
            'exported_by' => $user->name,
        ];

        try {
            if (config('database.default') === 'pgsql') {
                $export = $this->rustEngine->exportXlsx($filters);
            } else {
                [$rows, $metadata] = $this->buildLocalExportPayload($filters);
                $export = $this->rustEngine->exportXlsxFromRows($rows, $metadata);
            }
        } catch (RustEngineValidationException|RustEngineUnavailableException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect()->back()->withErrors(['export' => $e->getMessage()]);
        }

        return response($export['bytes'], 200, [
            'Content-Type' => $export['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$export['filename'].'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>}
     */
    private function buildLocalExportPayload(array $filters): array
    {
        $periodLabel = '-';
        $startDate = null;
        $endDate = null;

        if (! empty($filters['cutoff_year']) && ! empty($filters['cutoff_month'])) {
            $year = (int) $filters['cutoff_year'];
            $month = (int) $filters['cutoff_month'];
            $end = Carbon::create($year, $month, 15, 0, 0, 0, 'Asia/Jakarta');
            $start = $end->copy()->subMonthNoOverflow()->day(16);
            $startDate = $start->toDateString();
            $endDate = $end->toDateString();
            $periodLabel = sprintf('%02d/%04d (Cut-off 16-15)', $month, $year);
        } elseif (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = (string) $filters['start_date'];
            $endDate = (string) $filters['end_date'];
        }

        $query = SplRequest::query()
            ->with(['department', 'items.employee'])
            ->orderBy('overtime_date')
            ->orderBy('id');

        if ($startDate !== null && $endDate !== null) {
            $query->whereDate('overtime_date', '>=', $startDate)
                ->whereDate('overtime_date', '<=', $endDate);
        }

        $deptLabel = 'ALL';
        if (! empty($filters['department_id'])) {
            $deptId = (int) $filters['department_id'];
            $query->where('department_id', $deptId);
            $dept = Department::find($deptId);
            if ($dept) {
                $deptLabel = "{$dept->code} - {$dept->name}";
            }
        }

        $statusFilter = strtoupper(trim((string) ($filters['status'] ?? 'ALL')));
        if ($statusFilter !== '' && $statusFilter !== 'ALL') {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = 'ALL';
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('spl_number', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('items.employee', function ($eq) use ($search): void {
                        $eq->where('full_name', 'like', "%{$search}%")
                            ->orWhere('employee_code', 'like', "%{$search}%");
                    });
            });
        }

        $rows = [];
        foreach ($query->get() as $spl) {
            $section = $spl->department ? "{$spl->department->code} - {$spl->department->name}" : '-';
            foreach ($spl->items as $item) {
                $emp = $item->employee;
                $meta = is_array($item->calculation_meta_json) ? $item->calculation_meta_json : [];
                $actualHours = (float) ($item->actual_hours ?? $item->planned_hours ?? 0);
                $breakMin = (int) ($item->actual_break_min ?? $item->planned_break_min ?? 0);
                $breakHours = isset($meta['break_hours']) ? (float) $meta['break_hours'] : round($breakMin / 60, 2);
                $grossHours = isset($meta['gross_hours']) ? (float) $meta['gross_hours'] : round($actualHours + $breakHours, 2);

                $rows[] = [
                    'spl_number' => $spl->spl_number,
                    'overtime_date' => $spl->overtime_date->toDateString(),
                    'day_type' => $spl->day_type->value,
                    'employee_code' => $emp?->employee_code ?? '-',
                    'full_name' => $emp?->full_name ?? '-',
                    'position' => $emp?->position ?? '-',
                    'section' => $section,
                    'group_shift' => $spl->shift ?: ($emp?->group_shift ?? 'Non-Shift'),
                    'overtime_scheme' => $emp?->overtime_scheme?->value ?? ($meta['overtime_scheme'] ?? 'INDEX'),
                    'start_time' => $item->actual_start ?: $item->planned_start,
                    'finish_time' => $item->actual_end ?: $item->planned_end,
                    'is_no_break' => (bool) $item->is_no_break,
                    'gross_hours' => $grossHours,
                    'break_hours' => $breakHours,
                    'actual_hours' => $actualHours,
                    'idx_1_5x' => (float) ($meta['idx_1_5x'] ?? 0),
                    'idx_2x' => (float) ($meta['idx_2x'] ?? 0),
                    'idx_3x' => (float) ($meta['idx_3x'] ?? 0),
                    'idx_4x' => (float) ($meta['idx_4x'] ?? 0),
                    'total_index' => (float) ($meta['total_index'] ?? 0),
                    'reason' => $spl->reason,
                    'notes' => (string) ($item->notes ?? ''),
                    'status' => $spl->status->value,
                ];
            }
        }

        $dateRangeLabel = ($startDate && $endDate) ? "{$startDate} s/d {$endDate}" : '-';
        $fileName = sprintf(
            'SPL-Export_%s_%s.xlsx',
            now('Asia/Jakarta')->format('Y-m-d'),
            $statusFilter
        );

        return [$rows, [
            'exported_by' => (string) ($filters['exported_by'] ?? 'HR Verifier'),
            'filter_status' => $statusFilter,
            'filter_section' => $deptLabel,
            'filter_date_range' => $dateRangeLabel,
            'filter_period' => $periodLabel,
            'filter_employee' => 'ALL',
            'filter_search' => $search !== '' ? $search : '-',
            'file_name' => $fileName,
        ]];
    }
}
