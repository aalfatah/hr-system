<?php

namespace App\Services;

use App\Enums\DayType;
use App\Enums\OvertimeScheme;
use App\Enums\SplStatus;
use App\Exceptions\RustEngineValidationException;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\SplItem;
use App\Models\SplRequest;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SplWorkflowService
{
    public function __construct(
        private readonly RustEngineService $rustEngine
    ) {}

    /**
     * Hitung rentang cut-off 16 bulan lalu s/d 15 bulan target berdasarkan tanggal WIB.
     *
     * @return array{start_date: string, end_date: string, period_year: int, period_month: int, display_range: string}
     */
    public function getCutoffDateRange(string $overtimeDate): array
    {
        $date = Carbon::parse($overtimeDate, 'Asia/Jakarta');
        $year = $date->year;
        $month = $date->month;

        if ($date->day >= 16) {
            $month++;
            if ($month > 12) {
                $month = 1;
                $year++;
            }
        }

        return $this->getCutoffRangeForPeriod($year, $month);
    }

    /**
     * Hitung rentang cut-off eksplisit dari pasangan tahun & bulan target.
     *
     * @return array{start_date: string, end_date: string, period_year: int, period_month: int, display_range: string}
     */
    public function getCutoffRangeForPeriod(int $year, int $month): array
    {
        $prevYear = $year;
        $prevMonth = $month - 1;
        if ($prevMonth < 1) {
            $prevMonth = 12;
            $prevYear--;
        }

        $startDate = sprintf('%04d-%02d-16', $prevYear, $prevMonth);
        $endDate = sprintf('%04d-%02d-15', $year, $month);

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'period_year' => $year,
            'period_month' => $month,
            'display_range' => sprintf('16/%02d/%04d - 15/%02d/%04d', $prevMonth, $prevYear, $month, $year),
        ];
    }

    /**
     * Hitung akumulasi jam lembur karyawan dalam periode cut-off yang sama (mengecualikan REJECTED).
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, float>
     */
    public function getUsedMonthlyHoursBatch(
        array $employeeIds,
        string $overtimeDate,
        ?int $excludeSplId = null
    ): array {
        if ($employeeIds === []) {
            return [];
        }

        $range = $this->getCutoffDateRange($overtimeDate);

        $query = SplItem::query()
            ->join('spl_requests', 'spl_requests.id', '=', 'spl_items.spl_request_id')
            ->whereIn('spl_items.employee_id', $employeeIds)
            ->whereDate('spl_requests.overtime_date', '>=', $range['start_date'])
            ->whereDate('spl_requests.overtime_date', '<=', $range['end_date'])
            ->where('spl_requests.status', '!=', SplStatus::REJECTED->value);

        if ($excludeSplId !== null) {
            $query->where('spl_requests.id', '!=', $excludeSplId);
        }

        $rows = $query
            ->select(
                'spl_items.employee_id',
                DB::raw('SUM(COALESCE(spl_items.actual_hours, spl_items.planned_hours)) as total_hours')
            )
            ->groupBy('spl_items.employee_id')
            ->get();

        $used = [];
        foreach ($rows as $row) {
            $used[(int) $row->employee_id] = round((float) $row->total_hours, 2);
        }

        return $used;
    }

    /**
     * Deteksi duplikasi atau bentrok rentang jam untuk karyawan yang sama pada tanggal yang sama.
     * Memicu pop-up error handling (HTTP 422 DUPLICATE_OVERTIME_SLOT) bila terjadi overlap.
     *
     * @param  array<int, array<string, mixed>>  $items
     *
     * @throws RustEngineValidationException
     */
    public function assertNoTimeConflicts(
        string $overtimeDate,
        array $items,
        ?int $excludeSplId = null
    ): void {
        $employeeIds = array_values(array_unique(array_map(
            fn (array $item): int => (int) $item['employee_id'],
            $items
        )));

        if ($employeeIds === []) {
            return;
        }

        /** @var Collection<int, SplItem> $existingItems */
        $existingItems = SplItem::query()
            ->with(['splRequest', 'employee'])
            ->whereIn('employee_id', $employeeIds)
            ->whereHas('splRequest', function ($q) use ($overtimeDate, $excludeSplId): void {
                $q->whereDate('overtime_date', $overtimeDate)
                    ->where('status', '!=', SplStatus::REJECTED->value);

                if ($excludeSplId !== null) {
                    $q->where('id', '!=', $excludeSplId);
                }
            })
            ->get();

        $existingByEmp = $existingItems->groupBy('employee_id');
        $seenInPayload = [];
        $conflicts = [];

        foreach ($items as $index => $item) {
            $empId = (int) $item['employee_id'];
            $start = (string) ($item['start_time'] ?? $item['planned_start'] ?? $item['actual_start'] ?? '');
            $end = (string) ($item['finish_time'] ?? $item['planned_end'] ?? $item['actual_end'] ?? '');

            [$newStartMin, $newEndAdj] = $this->parseWindow($start, $end);
            if ($newStartMin === null || $newEndAdj === null) {
                continue;
            }

            foreach ($seenInPayload[$empId] ?? [] as $prevWindow) {
                if ($this->windowsOverlap($newStartMin, $newEndAdj, $prevWindow['start'], $prevWindow['end'])) {
                    $conflicts[] = [
                        'index' => $index,
                        'employee_id' => (string) $empId,
                        'error_code' => 'DUPLICATE_OVERTIME_SLOT',
                        'message' => "Karyawan ID {$empId} terinput lebih dari satu kali pada tanggal {$overtimeDate} di jam yang sama/bertumpuk ({$start}-{$end}).",
                        'ui_error_popup' => true,
                    ];
                }
            }
            $seenInPayload[$empId][] = ['start' => $newStartMin, 'end' => $newEndAdj];

            foreach ($existingByEmp->get($empId, collect()) as $existing) {
                $exStart = $existing->actual_start ?? $existing->planned_start;
                $exEnd = $existing->actual_end ?? $existing->planned_end;
                [$exStartMin, $exEndAdj] = $this->parseWindow($exStart, $exEnd);

                if ($exStartMin !== null && $exEndAdj !== null && $this->windowsOverlap($newStartMin, $newEndAdj, $exStartMin, $exEndAdj)) {
                    $splNo = $existing->splRequest->spl_number;
                    $empName = $existing->employee->full_name ?? "ID {$empId}";
                    $conflicts[] = [
                        'index' => $index,
                        'employee_id' => (string) $empId,
                        'conflicting_spl_number' => $splNo,
                        'error_code' => 'DUPLICATE_OVERTIME_SLOT',
                        'message' => "{$empName} sudah terdaftar lembur pada tanggal {$overtimeDate} di jam yang sama/bertumpuk ({$exStart}-{$exEnd} pada {$splNo}).",
                        'ui_error_popup' => true,
                    ];
                }
            }
        }

        if ($conflicts !== []) {
            throw new RustEngineValidationException(
                message: $conflicts[0]['message'],
                errorCode: 'DUPLICATE_OVERTIME_SLOT',
                errors: $conflicts,
                payload: [
                    'valid' => false,
                    'error_code' => 'DUPLICATE_OVERTIME_SLOT',
                    'ui_error_popup' => true,
                    'errors' => $conflicts,
                ],
                uiErrorPopup: true,
            );
        }
    }

    /**
     * Siapkan payload dan panggil Rust POST /internal/calculate untuk menghitung jam & validasi kuota.
     *
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array{engine_response: array<string, mixed>, resolved_day_type: string, items_by_employee: array<int, array<string, mixed>>}
     *
     * @throws RustEngineValidationException
     */
    public function calculateWithRust(
        string $overtimeDate,
        ?string $dayType,
        array $rawItems,
        ?int $excludeSplId = null,
        bool $failOnBlockingWarnings = true
    ): array {
        $employeeIds = array_values(array_unique(array_map(
            fn (array $item): int => (int) $item['employee_id'],
            $rawItems
        )));

        /** @var Collection<int, Employee> $employees */
        $employees = Employee::whereIn('id', $employeeIds)->get()->keyBy('id');
        $usedMonthly = $this->getUsedMonthlyHoursBatch($employeeIds, $overtimeDate, $excludeSplId);
        $holidays = Holiday::query()
            ->pluck('holiday_date')
            ->map(fn ($d): string => $d instanceof Carbon ? $d->toDateString() : Carbon::parse((string) $d)->toDateString())
            ->values()
            ->all();

        $engineItems = [];
        foreach ($rawItems as $item) {
            $empId = (int) $item['employee_id'];
            $employee = $employees->get($empId);
            $scheme = $employee?->overtime_scheme instanceof OvertimeScheme
                ? $employee->overtime_scheme->value
                : OvertimeScheme::INDEX->value;

            $engineItems[] = [
                'employee_id' => (string) $empId,
                'employee_name' => $employee?->full_name,
                'overtime_date' => $overtimeDate,
                'day_type' => $dayType,
                'overtime_scheme' => $scheme,
                'start_time' => (string) ($item['start_time'] ?? $item['planned_start'] ?? $item['actual_start']),
                'finish_time' => (string) ($item['finish_time'] ?? $item['planned_end'] ?? $item['actual_end']),
                'is_no_break' => (bool) ($item['is_no_break'] ?? false),
                'has_manual_break_override' => (bool) ($item['has_manual_break_override'] ?? false),
                'break_minutes_input' => isset($item['break_min'])
                    ? (int) $item['break_min']
                    : (isset($item['planned_break_min'])
                        ? (int) $item['planned_break_min']
                        : (isset($item['actual_break_min']) ? (int) $item['actual_break_min'] : 0)),
                'used_monthly_hours' => $usedMonthly[$empId] ?? 0.0,
            ];
        }

        $result = $this->rustEngine->calculate([
            'overtime_date' => $overtimeDate,
            'day_type' => $dayType,
            'holidays' => $holidays,
            'items' => $engineItems,
        ]);

        $itemsByEmployee = [];
        $resolvedDayType = $dayType ?? DayType::REGULAR->value;
        $blockingMessages = [];

        foreach ($result['items'] ?? [] as $calcItem) {
            $empKey = (int) ($calcItem['employee_id'] ?? 0);
            $itemsByEmployee[$empKey] = $calcItem;

            if (isset($calcItem['day_type'])) {
                $resolvedDayType = (string) $calcItem['day_type'];
            }

            if ($failOnBlockingWarnings && ! empty($calcItem['submission_blocked'])) {
                foreach ($calcItem['warnings'] ?? [] as $w) {
                    if (($w['severity'] ?? '') === 'ERROR') {
                        $blockingMessages[] = [
                            'employee_id' => (string) $empKey,
                            'error_code' => (string) ($w['code'] ?? 'FLAT_QUOTA_EXCEEDED'),
                            'message' => (string) ($w['message'] ?? 'Kuota lembur bulanan FLAT terlampaui.'),
                            'ui_error_popup' => true,
                        ];
                    }
                }
            }
        }

        if ($blockingMessages !== []) {
            throw new RustEngineValidationException(
                message: $blockingMessages[0]['message'],
                errorCode: $blockingMessages[0]['error_code'],
                errors: $blockingMessages,
                payload: [
                    'valid' => false,
                    'ui_error_popup' => true,
                    'errors' => $blockingMessages,
                    'summary' => $result['summary'] ?? [],
                ],
                uiErrorPopup: true,
            );
        }

        return [
            'engine_response' => $result,
            'resolved_day_type' => $resolvedDayType,
            'items_by_employee' => $itemsByEmployee,
        ];
    }

    /**
     * Hasilkan nomor SPL unik berurutan (KGI-FO-HR-0001, dst.).
     */
    public function generateSplNumber(): string
    {
        $numbers = SplRequest::query()->pluck('spl_number');
        $maxSeq = 0;

        foreach ($numbers as $num) {
            if (preg_match('/KGI-FO-HR-(\d+)$/i', (string) $num, $m) === 1) {
                $seq = (int) $m[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        return sprintf('KGI-FO-HR-%04d', $maxSeq + 1);
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function parseWindow(string $start, string $end): array
    {
        if (preg_match('/^(\d{2}):(\d{2})$/', trim($start), $sm) !== 1
            || preg_match('/^(\d{2}):(\d{2})$/', trim($end), $em) !== 1) {
            return [null, null];
        }

        $sMin = ((int) $sm[1]) * 60 + ((int) $sm[2]);
        $eMin = ((int) $em[1]) * 60 + ((int) $em[2]);

        if ($sMin === $eMin || (int) $sm[1] > 23 || (int) $sm[2] > 59 || (int) $em[1] > 23 || (int) $em[2] > 59) {
            return [null, null];
        }

        $eAdj = $eMin < $sMin ? $eMin + 1440 : $eMin;

        return [$sMin, $eAdj];
    }

    private function windowsOverlap(int $s1, int $e1, int $s2, int $e2): bool
    {
        return $s1 < $e2 && $s2 < $e1;
    }
}
