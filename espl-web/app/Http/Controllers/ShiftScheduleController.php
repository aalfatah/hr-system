<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\ShiftSchedule;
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

        return view('shifts.index', [
            'schedules' => $query->paginate(20)->withQueryString(),
            'employees' => $employeesQuery->get(),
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

        $lines = file($request->file('csv_file')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lines) {
            return back()->withErrors(['csv_file' => 'File CSV kosong.']);
        }

        $imported = 0;
        $skipped = 0;

        foreach ($lines as $idx => $line) {
            $cols = str_getcsv($line);
            if ($idx === 0 && isset($cols[0]) && stripos($cols[0], 'nik') !== false) {
                continue;
            }
            if (count($cols) < 3) {
                $skipped++;
                continue;
            }

            $empCode = trim($cols[0]);
            $shiftDate = trim($cols[1]);
            $shiftCode = trim($cols[2]);
            $startTime = isset($cols[3]) && trim($cols[3]) !== '' ? trim($cols[3]) : null;
            $endTime = isset($cols[4]) && trim($cols[4]) !== '' ? trim($cols[4]) : null;
            $notes = isset($cols[5]) && trim($cols[5]) !== '' ? trim($cols[5]) : null;

            $employee = Employee::where('employee_code', $empCode)->first();
            if (! $employee || (! $isGlobal && $employee->department_id !== $user->department_id)) {
                $skipped++;
                continue;
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $shiftDate) !== 1 || $shiftCode === '') {
                $skipped++;
                continue;
            }

            ShiftSchedule::updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'shift_date' => $shiftDate,
                ],
                [
                    'department_id' => $employee->department_id,
                    'shift_code' => $shiftCode,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'notes' => $notes,
                    'updated_by' => $user->id,
                ]
            );

            if ($syncDefault) {
                $employee->update(['group_shift' => $shiftCode]);
            }

            $imported++;
        }

        return back()->with('success', "Import jadwal shift selesai: {$imported} baris disimpan, {$skipped} baris dilewati.");
    }

    public function downloadTemplate(Request $request): Response
    {
        $this->authorizeManage($request);

        $csv = "NIK,Tanggal,Shift,Jam_Mulai,Jam_Selesai,Catatan\n"
            ."100142,2026-12-10,A,07:00,16:00,Shift Pagi Cutting\n"
            ."100408,2026-12-10,B,15:00,23:00,Shift Siang Cutting\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-import-shift.csv"',
        ]);
    }
}
