<?php

namespace App\Http\Controllers;

use App\Enums\OvertimeScheme;
use App\Enums\SplStatus;
use App\Models\SplItem;
use App\Models\SplRequest;
use App\Services\SplWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly SplWorkflowService $workflow
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $nowWib = now('Asia/Jakarta');
        $cutoff = $this->workflow->getCutoffDateRange($nowWib->toDateString());

        $baseQuery = SplRequest::query()->visibleTo($user);

        // KPI 1: Total Pengajuan (periode cut-off berjalan & keseluruhan)
        $totalRequestsAll = (clone $baseQuery)->count();
        $totalRequestsCutoff = (clone $baseQuery)
            ->whereDate('overtime_date', '>=', $cutoff['start_date'])
            ->whereDate('overtime_date', '<=', $cutoff['end_date'])
            ->count();

        // KPI 2: Menunggu Approval / Verifikasi
        $submittedCount = (clone $baseQuery)->where('status', SplStatus::SUBMITTED)->count();
        $readyVerifyHrCount = (clone $baseQuery)->where('status', SplStatus::APPROVED_MANAGER)->count();
        $draftOrRejectedCount = (clone $baseQuery)
            ->whereIn('status', [SplStatus::DRAFT, SplStatus::REJECTED])
            ->count();

        $pendingApprovalCount = $user->isHrVerifier()
            ? $readyVerifyHrCount
            : $submittedCount;

        // KPI 3: Total Jam Terverifikasi Bulan/Periode Berjalan (status VERIFIED_HR)
        $verifiedHoursQuery = SplItem::query()
            ->join('spl_requests', 'spl_requests.id', '=', 'spl_items.spl_request_id')
            ->join('employees', 'employees.id', '=', 'spl_items.employee_id')
            ->where('spl_requests.status', SplStatus::VERIFIED_HR->value)
            ->whereDate('spl_requests.overtime_date', '>=', $cutoff['start_date'])
            ->whereDate('spl_requests.overtime_date', '<=', $cutoff['end_date']);

        if (! $user->isHrVerifier()) {
            $verifiedHoursQuery->where('spl_requests.department_id', $user->department_id);
        }

        $verifiedByScheme = (clone $verifiedHoursQuery)
            ->select(
                'employees.overtime_scheme',
                DB::raw('SUM(COALESCE(spl_items.actual_hours, 0)) as sum_hours')
            )
            ->groupBy('employees.overtime_scheme')
            ->pluck('sum_hours', 'overtime_scheme');

        $verifiedIndexHours = (float) ($verifiedByScheme[OvertimeScheme::INDEX->value] ?? 0);
        $verifiedFlatHours = (float) ($verifiedByScheme[OvertimeScheme::FLAT->value] ?? 0);
        $verifiedHoursCurrentMonth = round($verifiedIndexHours + $verifiedFlatHours, 2);

        $recentSpls = (clone $baseQuery)
            ->with(['department', 'creator', 'items'])
            ->orderByDesc('overtime_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        // Chart 1: Distribusi Status SPL
        $statusRaw = (clone $baseQuery)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $chartStatusCounts = [];
        foreach (SplStatus::cases() as $st) {
            $chartStatusCounts[$st->value] = (int) ($statusRaw[$st->value] ?? 0);
        }

        // Chart 2: Jam Lembur per Tanggal pada periode cut-off berjalan
        $dailyRows = SplItem::query()
            ->join('spl_requests', 'spl_requests.id', '=', 'spl_items.spl_request_id')
            ->where('spl_requests.status', '!=', SplStatus::REJECTED->value)
            ->whereDate('spl_requests.overtime_date', '>=', $cutoff['start_date'])
            ->whereDate('spl_requests.overtime_date', '<=', $cutoff['end_date'])
            ->when(! $user->isSuperAdmin() && ! $user->isHrVerifier(), function ($q) use ($user): void {
                $q->where('spl_requests.department_id', $user->department_id);
            })
            ->select(
                DB::raw('DATE(spl_requests.overtime_date) as tgl'),
                DB::raw('SUM(COALESCE(spl_items.actual_hours, spl_items.planned_hours)) as total_jam')
            )
            ->groupBy('tgl')
            ->orderBy('tgl')
            ->limit(14)
            ->get();

        $chartDailyLabels = $dailyRows->pluck('tgl')->values()->all();
        $chartDailyHours = $dailyRows->pluck('total_jam')->map(fn ($v): float => round((float) $v, 1))->values()->all();

        return view('dashboard', [
            'user' => $user,
            'cutoff' => $cutoff,
            'totalRequestsAll' => $totalRequestsAll,
            'totalRequestsCutoff' => $totalRequestsCutoff,
            'pendingApprovalCount' => $pendingApprovalCount,
            'submittedCount' => $submittedCount,
            'readyVerifyHrCount' => $readyVerifyHrCount,
            'draftOrRejectedCount' => $draftOrRejectedCount,
            'verifiedHoursCurrentMonth' => $verifiedHoursCurrentMonth,
            'verifiedIndexHours' => $verifiedIndexHours,
            'verifiedFlatHours' => $verifiedFlatHours,
            'recentSpls' => $recentSpls,
            'chartStatusCounts' => $chartStatusCounts,
            'chartDailyLabels' => $chartDailyLabels,
            'chartDailyHours' => $chartDailyHours,
        ]);
    }
}
