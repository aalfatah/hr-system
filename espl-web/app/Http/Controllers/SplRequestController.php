<?php

namespace App\Http\Controllers;

use App\Enums\SplStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreSplRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\SplApprovalLog;
use App\Models\SplItem;
use App\Models\SplRequest;
use App\Models\User;
use App\Services\SplWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SplRequestController extends Controller
{
    public function __construct(
        private readonly SplWorkflowService $workflow
    ) {}

    public function index(Request $request): JsonResponse|View
    {
        $this->authorize('viewAny', SplRequest::class);

        $user = $request->user();
        $query = SplRequest::query()
            ->with(['department', 'creator', 'items.employee'])
            ->visibleTo($user)
            ->orderByDesc('overtime_date')
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $statusUpper = strtoupper((string) $status);
            if ($statusUpper !== 'ALL') {
                $query->where('status', $statusUpper);
            }
        }

        if ($date = $request->query('overtime_date')) {
            $query->whereDate('overtime_date', (string) $date);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('spl_number', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
            });
        }

        $splRequests = $query->paginate(15)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $splRequests,
            ]);
        }

        if ($user->isHrVerifier() || $user->isSuperAdmin()) {
            $departments = Department::active()->orderBy('name')->get();
        } else {
            $visibleDeptIds = SplRequest::query()
                ->visibleTo($user)
                ->distinct()
                ->pluck('department_id')
                ->push($user->department_id)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $departments = Department::whereIn('id', $visibleDeptIds)->orderBy('name')->get();
        }

        return view('spl.index', [
            'splRequests' => $splRequests,
            'departments' => $departments,
            'statuses' => SplStatus::cases(),
            'filters' => [
                'status' => $request->query('status', 'ALL'),
                'overtime_date' => $request->query('overtime_date', ''),
                'department_id' => $request->query('department_id', ''),
                'q' => $request->query('q', ''),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $isSuperAdmin = $user->isSuperAdmin();
        $departments = $isSuperAdmin
            ? Department::active()->orderBy('name')->get()
            : collect();

        $departmentId = $isSuperAdmin
            ? ($request->integer('department_id') ?: ($departments->first()?->id ?? 0))
            : (int) $user->department_id;

        $this->authorize('create', [SplRequest::class, $departmentId ?: null]);

        $department = $isSuperAdmin
            ? $departments->firstWhere('id', $departmentId)
            : $user->department;

        $employees = Employee::query()
            ->active()
            ->where('department_id', $departmentId)
            ->orderBy('full_name')
            ->get();

        $holidays = Holiday::query()
            ->pluck('holiday_date')
            ->map(fn ($d): string => $d instanceof Carbon ? $d->toDateString() : Carbon::parse((string) $d)->toDateString())
            ->values()
            ->all();

        $approverGroups = $this->getGroupedApproverCandidates($departmentId);

        return view('spl.create', [
            'department' => $department,
            'departments' => $departments,
            'employees' => $employees,
            'holidays' => $holidays,
            'approverCandidates' => $approverGroups['all_flat'],
            'approverGroups' => $approverGroups,
        ]);
    }

    public function show(Request $request, SplRequest $splRequest): JsonResponse|View
    {
        $this->authorize('view', $splRequest);

        $splRequest->load([
            'department',
            'creator',
            'orderBy1User',
            'orderBy2User',
            'approvedBy1User',
            'approvedBy2User',
            'managerApprover',
            'rejector',
            'hrVerifier',
            'items.employee',
            'approvalLogs.actor',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $splRequest,
            ]);
        }

        $approverGroups = $this->getGroupedApproverCandidates($splRequest->department_id);

        return view('spl.show', [
            'splRequest' => $splRequest,
            'approverCandidates' => $approverGroups['all_flat'],
            'approverGroups' => $approverGroups,
        ]);
    }

    public function edit(SplRequest $splRequest): View
    {
        $this->authorize('update', $splRequest);

        $splRequest->load(['department', 'items.employee']);

        $employees = Employee::query()
            ->active()
            ->where('department_id', $splRequest->department_id)
            ->orderBy('full_name')
            ->get();

        $holidays = Holiday::query()
            ->pluck('holiday_date')
            ->map(fn ($d): string => $d instanceof Carbon ? $d->toDateString() : Carbon::parse((string) $d)->toDateString())
            ->values()
            ->all();

        $approverGroups = $this->getGroupedApproverCandidates($splRequest->department_id);

        return view('spl.edit', [
            'splRequest' => $splRequest,
            'department' => $splRequest->department,
            'employees' => $employees,
            'holidays' => $holidays,
            'approverCandidates' => $approverGroups['all_flat'],
            'approverGroups' => $approverGroups,
        ]);
    }

    public function store(StoreSplRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $departmentId = $request->integer('department_id') ?: (int) $user->department_id;
        if ($departmentId === 0 && $user->isSuperAdmin() && ! empty($validated['items'][0]['employee_id'])) {
            $departmentId = (int) (Employee::where('id', (int) $validated['items'][0]['employee_id'])->value('department_id') ?? 0);
        }

        $this->authorize('create', [SplRequest::class, $departmentId ?: null]);

        if ($departmentId <= 0) {
            throw ValidationException::withMessages([
                'department_id' => ['Departemen harus dipilih untuk pengajuan SPL.'],
            ]);
        }

        $this->validateDepartmentApprovers($validated, $departmentId);
        $normalizedItems = $this->validateDepartmentEmployees($validated['items'], $departmentId);
        $overtimeDate = (string) $validated['overtime_date'];
        $dayType = $validated['day_type'] ?? null;

        $this->workflow->assertNoTimeConflicts($overtimeDate, $normalizedItems);
        $calculation = $this->workflow->calculateWithRust($overtimeDate, $dayType, $normalizedItems);
        $resolvedDayType = $calculation['resolved_day_type'];
        $calcByEmp = $calculation['items_by_employee'];
        $shouldSubmit = ($validated['action'] ?? 'draft') === 'submit';

        $splRequest = DB::transaction(function () use (
            $user,
            $departmentId,
            $validated,
            $normalizedItems,
            $overtimeDate,
            $resolvedDayType,
            $calcByEmp,
            $shouldSubmit,
            $request
        ): SplRequest {
            $now = now('Asia/Jakarta');
            $initialStatus = $shouldSubmit ? SplStatus::SUBMITTED : SplStatus::DRAFT;
            $approvalFields = $this->resolveApprovalStageFields($validated, $user, $shouldSubmit, $now);

            $spl = SplRequest::create(array_merge([
                'spl_number' => $this->workflow->generateSplNumber(),
                'department_id' => $departmentId,
                'overtime_date' => $overtimeDate,
                'day_type' => $resolvedDayType,
                'shift' => $validated['shift'] ?? null,
                'reason' => $validated['reason'],
                'status' => $initialStatus,
                'created_by' => $user->id,
                'submitted_at' => $shouldSubmit ? $now : null,
            ], $approvalFields));

            foreach ($normalizedItems as $item) {
                $empId = (int) $item['employee_id'];
                $meta = $calcByEmp[$empId] ?? [];

                SplItem::create([
                    'spl_request_id' => $spl->id,
                    'employee_id' => $empId,
                    'is_no_break' => (bool) ($item['is_no_break'] ?? false),
                    'has_manual_break_override' => (bool) ($item['has_manual_break_override'] ?? false),
                    'planned_start' => $item['planned_start'],
                    'planned_end' => $item['planned_end'],
                    'planned_break_min' => (int) ($item['planned_break_min'] ?? 0),
                    'planned_hours' => (float) ($meta['actual_hours'] ?? 0),
                    'calculation_meta_json' => $meta,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            SplApprovalLog::create([
                'spl_request_id' => $spl->id,
                'actor_id' => $user->id,
                'from_status' => null,
                'to_status' => SplStatus::DRAFT,
                'notes' => 'Pengajuan SPL dibuat oleh Admin Departemen.',
                'ip_address' => $request->ip(),
                'acted_at' => $now,
            ]);

            if ($shouldSubmit) {
                SplApprovalLog::create([
                    'spl_request_id' => $spl->id,
                    'actor_id' => $user->id,
                    'from_status' => SplStatus::DRAFT,
                    'to_status' => SplStatus::SUBMITTED,
                    'notes' => 'SPL diajukan ke Manajer Departemen.',
                    'ip_address' => $request->ip(),
                    'acted_at' => $now,
                ]);
            }

            return $spl;
        });

        $message = $shouldSubmit
            ? 'SPL berhasil diajukan ke Manajer Departemen.'
            : 'Draft SPL berhasil disimpan.';

        if ($request->expectsJson()) {
            $splRequest->load(['items.employee', 'approvalLogs.actor']);

            return response()->json([
                'message' => $message,
                'data' => $splRequest,
                'calculation_summary' => $calculation['engine_response']['summary'] ?? null,
            ], 201);
        }

        return redirect()->route('spl.show', $splRequest)->with('success', $message);
    }

    public function update(StoreSplRequest $request, SplRequest $splRequest): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $splRequest);

        $validated = $request->validated();
        $this->validateDepartmentApprovers($validated, $splRequest->department_id);
        $normalizedItems = $this->validateDepartmentEmployees($validated['items'], $splRequest->department_id);
        $overtimeDate = (string) $validated['overtime_date'];
        $dayType = $validated['day_type'] ?? null;

        $this->workflow->assertNoTimeConflicts($overtimeDate, $normalizedItems, $splRequest->id);
        $calculation = $this->workflow->calculateWithRust($overtimeDate, $dayType, $normalizedItems, $splRequest->id);

        $resolvedDayType = $calculation['resolved_day_type'];
        $calcByEmp = $calculation['items_by_employee'];
        $shouldSubmit = ($validated['action'] ?? 'draft') === 'submit';

        DB::transaction(function () use (
            $request,
            $splRequest,
            $validated,
            $normalizedItems,
            $overtimeDate,
            $resolvedDayType,
            $calcByEmp,
            $shouldSubmit
        ): void {
            $now = now('Asia/Jakarta');
            $fromStatus = $splRequest->status;
            $toStatus = $shouldSubmit ? SplStatus::SUBMITTED : SplStatus::DRAFT;
            $approvalFields = $this->resolveApprovalStageFields($validated, $request->user(), $shouldSubmit, $now);

            $splRequest->update(array_merge([
                'overtime_date' => $overtimeDate,
                'day_type' => $resolvedDayType,
                'shift' => $validated['shift'] ?? null,
                'reason' => $validated['reason'],
                'status' => $toStatus,
                'submitted_at' => $shouldSubmit ? $now : null,
            ], $approvalFields));

            $splRequest->items()->delete();

            foreach ($normalizedItems as $item) {
                $empId = (int) $item['employee_id'];
                $meta = $calcByEmp[$empId] ?? [];

                SplItem::create([
                    'spl_request_id' => $splRequest->id,
                    'employee_id' => $empId,
                    'is_no_break' => (bool) ($item['is_no_break'] ?? false),
                    'has_manual_break_override' => (bool) ($item['has_manual_break_override'] ?? false),
                    'planned_start' => $item['planned_start'],
                    'planned_end' => $item['planned_end'],
                    'planned_break_min' => (int) ($item['planned_break_min'] ?? 0),
                    'planned_hours' => (float) ($meta['actual_hours'] ?? 0),
                    'calculation_meta_json' => $meta,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            SplApprovalLog::create([
                'spl_request_id' => $splRequest->id,
                'actor_id' => $request->user()->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'notes' => $shouldSubmit
                    ? 'SPL direvisi dan diajukan ulang ke Manajer.'
                    : 'SPL diperbarui sebagai draft.',
                'ip_address' => $request->ip(),
                'acted_at' => $now,
            ]);
        });

        $message = $shouldSubmit
            ? 'Revisi SPL berhasil diajukan ulang ke Manajer.'
            : 'SPL berhasil diperbarui.';

        if ($request->expectsJson()) {
            $splRequest->refresh()->load(['items.employee', 'approvalLogs.actor']);

            return response()->json([
                'message' => $message,
                'data' => $splRequest,
            ]);
        }

        return redirect()->route('spl.show', $splRequest)->with('success', $message);
    }

    public function submit(Request $request, SplRequest $splRequest): JsonResponse|RedirectResponse
    {
        $this->authorize('submit', $splRequest);

        $approverValidated = $request->validate([
            'order_by_1_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'order_by_2_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'approved_by_1_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'approved_by_2_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $this->validateDepartmentApprovers($approverValidated, $splRequest->department_id);

        $splRequest->load('items');
        $itemsPayload = $splRequest->items->map(fn (SplItem $item): array => [
            'employee_id' => $item->employee_id,
            'start_time' => $item->planned_start,
            'finish_time' => $item->planned_end,
            'break_min' => $item->planned_break_min,
            'is_no_break' => $item->is_no_break,
            'has_manual_break_override' => $item->has_manual_break_override,
        ])->all();

        $date = $splRequest->overtime_date->toDateString();
        $this->workflow->assertNoTimeConflicts($date, $itemsPayload, $splRequest->id);
        $calculation = $this->workflow->calculateWithRust(
            $date,
            $splRequest->day_type->value,
            $itemsPayload,
            $splRequest->id
        );
        $calcByEmp = $calculation['items_by_employee'];

        DB::transaction(function () use ($request, $splRequest, $calcByEmp, $approverValidated): void {
            $now = now('Asia/Jakarta');
            $fromStatus = $splRequest->status;
            $actor = $request->user();

            foreach ($splRequest->items as $item) {
                $meta = $calcByEmp[$item->employee_id] ?? [];
                $item->update([
                    'planned_hours' => (float) ($meta['actual_hours'] ?? $item->planned_hours),
                    'calculation_meta_json' => $meta !== [] ? $meta : $item->calculation_meta_json,
                ]);
            }

            $hasExplicitApprovers = $request->hasAny([
                'order_by_1_user_id',
                'order_by_2_user_id',
                'approved_by_1_user_id',
                'approved_by_2_user_id',
            ]);

            $stageInput = $hasExplicitApprovers
                ? $approverValidated
                : [
                    'order_by_1_user_id' => $splRequest->order_by_1_user_id,
                    'order_by_2_user_id' => $splRequest->order_by_2_user_id,
                    'approved_by_1_user_id' => $splRequest->approved_by_1_user_id,
                    'approved_by_2_user_id' => $splRequest->approved_by_2_user_id,
                ];

            $approvalFields = $this->resolveApprovalStageFields($stageInput, $actor, true, $now);

            $splRequest->update(array_merge([
                'status' => SplStatus::SUBMITTED,
                'submitted_at' => $now,
            ], $approvalFields));

            SplApprovalLog::create([
                'spl_request_id' => $splRequest->id,
                'actor_id' => $request->user()->id,
                'from_status' => $fromStatus,
                'to_status' => SplStatus::SUBMITTED,
                'notes' => 'SPL diajukan ke Manajer Departemen.',
                'ip_address' => $request->ip(),
                'acted_at' => $now,
            ]);
        });

        if ($request->expectsJson()) {
            $splRequest->refresh()->load(['items.employee', 'approvalLogs.actor']);

            return response()->json([
                'message' => 'SPL berhasil disubmit untuk approval Manajer.',
                'data' => $splRequest,
            ]);
        }

        return redirect()->route('spl.show', $splRequest)
            ->with('success', 'SPL berhasil disubmit untuk approval Manajer.');
    }

    public function destroy(Request $request, SplRequest $splRequest): JsonResponse|RedirectResponse
    {
        $this->authorize('delete', $splRequest);

        $splNumber = $splRequest->spl_number;
        $splRequest->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'SPL berhasil dihapus.',
            ]);
        }

        return redirect()->route('spl.index')
            ->with('success', "Dokumen {$splNumber} berhasil dihapus.");
    }

    /**
     * @return array{
     *     order_own: \Illuminate\Support\Collection<int, User>,
     *     order_cross: \Illuminate\Support\Collection<int, User>,
     *     approve_own: \Illuminate\Support\Collection<int, User>,
     *     approve_cross: \Illuminate\Support\Collection<int, User>,
     *     all_flat: \Illuminate\Support\Collection<int, User>
     * }
     */
    private function getGroupedApproverCandidates(int $departmentId): array
    {
        if ($departmentId <= 0) {
            return [
                'order_own' => collect(),
                'order_cross' => collect(),
                'approve_own' => collect(),
                'approve_cross' => collect(),
                'all_flat' => collect(),
            ];
        }

        $activeUsers = User::query()
            ->with('department')
            ->where('is_active', true)
            ->where('role', '!=', UserRole::SUPER_ADMIN->value)
            ->orderBy('name')
            ->get(['id', 'name', 'position', 'role', 'permissions', 'department_id', 'is_active']);

        $ownUsers = $activeUsers
            ->where('department_id', $departmentId)
            ->values();

        $crossApprovers = $activeUsers
            ->filter(fn (User $u): bool => $u->department_id !== null
                && $u->department_id !== $departmentId
                && $u->hasPermission('spl.approve'))
            ->sortBy(fn (User $u): string => ($u->department?->code ?? 'ZZZ').'|'.$u->name)
            ->values();

        $ownApprovers = $ownUsers
            ->filter(fn (User $u): bool => $u->hasPermission('spl.approve'))
            ->values();

        return [
            'order_own' => $ownUsers,
            'order_cross' => $crossApprovers,
            'approve_own' => $ownApprovers,
            'approve_cross' => $crossApprovers,
            'all_flat' => $ownUsers->merge($crossApprovers)->values(),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function validateDepartmentApprovers(array $validated, int $departmentId): void
    {
        $orderFields = ['order_by_1_user_id', 'order_by_2_user_id'];
        $approveFields = ['approved_by_1_user_id', 'approved_by_2_user_id'];
        $allFields = array_merge($orderFields, $approveFields);

        $selectedIds = [];
        foreach ($allFields as $field) {
            if (! empty($validated[$field])) {
                $selectedIds[$field] = (int) $validated[$field];
            }
        }

        if ($selectedIds === []) {
            return;
        }

        $candidates = User::query()
            ->where('is_active', true)
            ->whereIn('id', array_values($selectedIds))
            ->get(['id', 'name', 'role', 'permissions', 'department_id', 'is_active'])
            ->keyBy('id');

        $errors = [];

        foreach ($orderFields as $field) {
            if (! isset($selectedIds[$field])) {
                continue;
            }
            $cand = $candidates->get($selectedIds[$field]);
            $isValid = $cand
                && ! $cand->isSuperAdmin()
                && (
                    $cand->department_id === $departmentId
                    || ($cand->department_id !== null && $cand->hasPermission('spl.approve'))
                );
            if (! $isValid) {
                $errors[$field] = ['Approver pada Diperintahkan Oleh harus aktif dari departemen SPL atau pemberi persetujuan lintas departemen.'];
            }
        }

        foreach ($approveFields as $field) {
            if (! isset($selectedIds[$field])) {
                continue;
            }
            $cand = $candidates->get($selectedIds[$field]);
            $isValid = $cand
                && ! $cand->isSuperAdmin()
                && $cand->department_id !== null
                && $cand->hasPermission('spl.approve');
            if (! $isValid) {
                $errors[$field] = ['Approver pada Disetujui Oleh harus pengguna aktif yang memiliki izin persetujuan (Manajer / Approver).'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function resolveApprovalStageFields(array $validated, User $actor, bool $shouldSubmit, \Carbon\CarbonInterface $now): array
    {
        $ob1 = ! empty($validated['order_by_1_user_id']) ? User::find($validated['order_by_1_user_id']) : null;
        $ob2 = ! empty($validated['order_by_2_user_id']) ? User::find($validated['order_by_2_user_id']) : null;
        $ap1 = ! empty($validated['approved_by_1_user_id']) ? User::find($validated['approved_by_1_user_id']) : null;
        $ap2 = ! empty($validated['approved_by_2_user_id']) ? User::find($validated['approved_by_2_user_id']) : null;

        $ob1User = $ob1 ?: $actor;
        $ob1At = $shouldSubmit && $ob1User->id === $actor->id ? $now : null;

        $nextStep = null;
        if ($shouldSubmit) {
            if ($ob1At === null) {
                $nextStep = 'ORDER_BY_1';
            } elseif ($ob2 !== null) {
                $nextStep = 'ORDER_BY_2';
            } else {
                $nextStep = 'APPROVED_BY_1';
            }
        }

        return [
            'current_approval_step' => $nextStep,
            'order_by_1_user_id' => $ob1User->id,
            'order_by_1_name' => $ob1User->name,
            'order_by_1_pos' => $ob1User->position ?: $ob1User->role->label(),
            'order_by_1_at' => $ob1At,
            'order_by_2_user_id' => $ob2?->id,
            'order_by_2_name' => $ob2?->name,
            'order_by_2_pos' => $ob2 ? ($ob2->position ?: $ob2->role->label()) : null,
            'order_by_2_at' => null,
            'approved_by_1_user_id' => $ap1?->id,
            'approved_by_1_name' => $ap1?->name,
            'approved_by_1_pos' => $ap1 ? ($ap1->position ?: $ap1->role->label()) : null,
            'approved_by_1_at' => null,
            'approved_by_2_user_id' => $ap2?->id,
            'approved_by_2_name' => $ap2?->name,
            'approved_by_2_pos' => $ap2 ? ($ap2->position ?: $ap2->role->label()) : null,
            'approved_by_2_at' => null,
            'manager_approved_by' => null,
            'manager_approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_note' => null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function validateDepartmentEmployees(array $rawItems, int $departmentId): array
    {
        $empIds = array_values(array_unique(array_map(
            fn (array $item): int => (int) $item['employee_id'],
            $rawItems
        )));

        $validCount = Employee::query()
            ->active()
            ->where('department_id', $departmentId)
            ->whereIn('id', $empIds)
            ->count();

        if ($validCount !== count($empIds)) {
            throw ValidationException::withMessages([
                'items' => ['Seluruh karyawan pada SPL harus aktif dan berasal dari departemen terkait.'],
            ]);
        }

        return array_map(fn (array $item): array => [
            'employee_id' => (int) $item['employee_id'],
            'planned_start' => (string) $item['planned_start'],
            'planned_end' => (string) $item['planned_end'],
            'planned_break_min' => (int) ($item['planned_break_min'] ?? 0),
            'is_no_break' => (bool) ($item['is_no_break'] ?? false),
            'has_manual_break_override' => (bool) ($item['has_manual_break_override'] ?? false),
            'notes' => $item['notes'] ?? null,
        ], $rawItems);
    }
}
