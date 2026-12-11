<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\ShiftSchedule;
use App\Support\CsvImportHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ShiftScheduleController extends Controller
{
    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPermission('shift.manage')) {
            abort(403, 'Anda tidak memiliki izin mengelola jadwal shift karyawan.');
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();

        $query = ShiftSchedule::query()
            ->with(['employee', 'department', 'updater'])
            ->orderByDesc('shift_date')
            ->orderBy('employee_id');

        if (! $isGlobal) {
            $query->where('department_id', $user->department_id);
        } elseif ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($date = $request->query('shift_date')) {
            $query->whereDate('shift_date', (string) $date);
        }

        $employeesQuery = Employee::query()->active()->orderBy('full_name');
        if (! $isGlobal) {
            $employeesQuery->where('department_id', $user->department_id);
        }

        $departments = $isGlobal
            ? Department::active()->orderBy('name')->get()
            : Department::where('id', $user->department_id)->get();

        $employees = $employeesQuery->get();

        $shiftOptions = $employees
            ->pluck('group_shift')
            ->merge(['Non-Shift', 'A', 'B', 'C'])
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn ($v) => trim($v))
            ->unique()
            ->sort()
            ->values();

        return view('shifts.index', [
            'schedules' => $query->paginate(20)->withQueryString(),
            'employees' => $employees,
            'shiftOptions' => $shiftOptions,
            'departments' => $departments,
            'isGlobal' => $isGlobal,
            'filters' => [
                'shift_date' => $request->query('shift_date', ''),
                'department_id' => $request->query('department_id', ''),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'shift_date' => ['required', 'date_format:Y-m-d'],
            'shift_code' => ['required', 'string', 'max:32'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:255'],
            'sync_default_shift' => ['nullable', 'boolean'],
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        if (! $user->isSuperAdmin() && ! $user->isHrVerifier() && $employee->department_id !== $user->department_id) {
            abort(403, 'Anda hanya dapat mengatur jadwal shift karyawan departemen sendiri.');
        }

        $shiftCode = trim($validated['shift_code']);
        ShiftSchedule::updateOrCreate(
            [
                'employee_id' => $employee->id,
                'shift_date' => $validated['shift_date'],
            ],
            [
                'department_id' => $employee->department_id,
                'shift_code' => $shiftCode,
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $user->id,
            ]
        );

        if ($request->boolean('sync_default_shift')) {
            $employee->update(['group_shift' => $shiftCode]);
        }

        return back()->with('success', "Jadwal shift {$employee->full_name} ({$validated['shift_date']}) berhasil disimpan.");
    }

    public function import(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'sync_default_shift' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();
        $syncDefault = $request->boolean('sync_default_shift');

        $rows = CsvImportHelper::parseFile($request->file('csv_file')->getRealPath());
        if ($rows === []) {
            return back()->withErrors(['csv_file' => 'File CSV jadwal shift kosong atau tidak dapat dibaca.']);
        }

        $firstHeader = CsvImportHelper::mapHeaderColumns($rows[0]);
        $hasHeader = isset($firstHeader['nik'])
            || isset($firstHeader['employee_code'])
            || isset($firstHeader['tanggal'])
            || isset($firstHeader['shift']);

        $colNik = $firstHeader['nik'] ?? $firstHeader['employee_code'] ?? 0;
        $colDate = $firstHeader['tanggal'] ?? $firstHeader['date'] ?? $firstHeader['shift_date'] ?? 1;
        $colShift = $firstHeader['shift'] ?? $firstHeader['shift_code'] ?? 2;
        $colStart = $firstHeader['jam_mulai'] ?? $firstHeader['start_time'] ?? $firstHeader['jam_masuk'] ?? 3;
        $colEnd = $firstHeader['jam_selesai'] ?? $firstHeader['end_time'] ?? $firstHeader['jam_pulang'] ?? 4;
        $colNotes = $firstHeader['catatan'] ?? $firstHeader['notes'] ?? 5;

        $dataRows = $hasHeader ? array_slice($rows, 1) : $rows;

        $imported = 0;
        $skipped = 0;

        foreach ($dataRows as $cols) {
            $empCode = trim((string) ($cols[$colNik] ?? ''));
            $rawDate = trim((string) ($cols[$colDate] ?? ''));
            $shiftCode = trim((string) ($cols[$colShift] ?? ''));

            if ($empCode === '' || $rawDate === '' || $shiftCode === '') {
                $skipped++;
                continue;
            }

            $shiftDate = CsvImportHelper::parseDate($rawDate);
            if ($shiftDate === null) {
                $skipped++;
                continue;
            }

            $employee = Employee::where('employee_code', $empCode)->first();
            if (! $employee || (! $isGlobal && $employee->department_id !== $user->department_id)) {
                $skipped++;
                continue;
            }

            $startTime = CsvImportHelper::parseTime((string) ($cols[$colStart] ?? ''));
            $endTime = CsvImportHelper::parseTime((string) ($cols[$colEnd] ?? ''));
            $notes = trim((string) ($cols[$colNotes] ?? ''));

            ShiftSchedule::updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'shift_date' => $shiftDate,
                ],
                [
                    'department_id' => $employee->department_id,
                    'shift_code' => mb_substr($shiftCode, 0, 32),
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'notes' => $notes !== '' ? mb_substr($notes, 0, 255) : null,
                    'updated_by' => $user->id,
                ]
            );

            if ($syncDefault) {
                $employee->update(['group_shift' => mb_substr($shiftCode, 0, 32)]);
            }

            $imported++;
        }

        if ($imported === 0 && $skipped > 0) {
            return back()->withErrors([
                'csv_file' => "Tidak ada jadwal shift yang berhasil diimpor ({$skipped} baris dilewati). Pastikan NIK karyawan aktif sesuai departemen dan format tanggal valid.",
            ]);
        }

        return back()->with('success', "Import jadwal shift selesai: {$imported} baris disimpan, {$skipped} baris dilewati.");
    }

    public function downloadTemplate(Request $request): Response
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();
        $deptFilter = $isGlobal ? $request->integer('department_id') : (int) $user->department_id;
        $targetDate = CsvImportHelper::parseDate((string) $request->query('shift_date', ''))
            ?? now('Asia/Jakarta')->toDateString();

        $empQuery = Employee::query()
            ->with('department')
            ->active()
            ->orderBy('department_id')
            ->orderBy('employee_code');

        if ($deptFilter > 0) {
            $empQuery->where('department_id', $deptFilter);
        }

        $employees = $empQuery->get();
        $lines = ['NIK,Nama_Karyawan,Departemen,Tanggal,Shift,Jam_Mulai,Jam_Selesai,Catatan'];

        if ($employees->isNotEmpty()) {
            foreach ($employees as $emp) {
                $shift = $emp->group_shift ?: 'Non-Shift';
                [$start, $end] = match (strtoupper($shift)) {
                    'A' => ['07:00', '16:00'],
                    'B' => ['15:00', '23:00'],
                    'C' => ['23:00', '07:00'],
                    default => ['08:00', '17:00'],
                };

                $lines[] = implode(',', [
                    $emp->employee_code,
                    '"'.str_replace('"', '""', $emp->full_name).'"',
                    $emp->department?->code ?? '-',
                    $targetDate,
                    $shift,
                    $start,
                    $end,
                    '',
                ]);
            }
        } else {
            $deptCode = $user->department?->code ?? 'CUTTING';
            $lines[] = "100142,Contoh Karyawan,{$deptCode},{$targetDate},A,07:00,16:00,Shift Pagi";
        }

        $deptSuffix = $deptFilter > 0
            ? '-'.(Department::where('id', $deptFilter)->value('code') ?? 'DEPT')
            : '';
        $csv = CsvImportHelper::withUtf8Bom(implode("\r\n", $lines)."\r\n");

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"template-jadwal-shift{$deptSuffix}.csv\"",
        ]);
    }
}
