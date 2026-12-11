<?php

namespace App\Http\Controllers;

use App\Enums\OvertimeScheme;
use App\Models\Department;
use App\Models\Employee;
use App\Support\CsvImportHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin yang berwenang mengelola Master Karyawan Lembur.');
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();

        $query = Employee::query()
            ->with('department')
            ->withCount(['splItems', 'shiftSchedules'])
            ->orderBy('department_id')
            ->orderBy('full_name');

        if (! $isGlobal) {
            $query->where('department_id', $user->department_id);
        } elseif ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        $statusFilter = strtoupper(trim((string) $request->query('status', 'ALL')));
        if ($statusFilter === 'ACTIVE') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'INACTIVE') {
            $query->where('is_active', false);
        } else {
            $statusFilter = 'ALL';
        }

        $shiftFilter = trim((string) $request->query('shift', 'ALL'));
        if ($shiftFilter !== '' && strtoupper($shiftFilter) !== 'ALL') {
            $query->where('group_shift', $shiftFilter);
        } else {
            $shiftFilter = 'ALL';
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('employee_code', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%");
            });
        }

        $employees = $query->paginate(20)->withQueryString();

        $departments = $isGlobal
            ? Department::active()->orderBy('name')->get()
            : Department::where('id', $user->department_id)->get();

        $shiftOptions = Employee::query()
            ->when(! $isGlobal, fn ($q) => $q->where('department_id', $user->department_id))
            ->pluck('group_shift')
            ->merge(['Non-Shift', 'A', 'B', 'C'])
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn ($v) => trim($v))
            ->unique()
            ->sort()
            ->values();

        $statsQuery = Employee::query()
            ->when(! $isGlobal, fn ($q) => $q->where('department_id', $user->department_id));

        return view('employees.index', [
            'employees' => $employees,
            'departments' => $departments,
            'shiftOptions' => $shiftOptions,
            'overtimeSchemes' => OvertimeScheme::cases(),
            'isGlobal' => $isGlobal,
            'filters' => [
                'department_id' => $request->query('department_id', ''),
                'status' => $statusFilter,
                'shift' => $shiftFilter,
                'q' => $search,
            ],
            'stats' => [
                'total' => (clone $statsQuery)->count(),
                'active' => (clone $statsQuery)->where('is_active', true)->count(),
                'inactive' => (clone $statsQuery)->where('is_active', false)->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();

        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:32', 'unique:employees,employee_code'],
            'full_name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:100'],
            'department_id' => [$isGlobal ? 'required' : 'nullable', 'integer', 'exists:departments,id'],
            'group_shift' => ['required', 'string', 'max:32'],
            'overtime_scheme' => ['required', Rule::enum(OvertimeScheme::class)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $departmentId = $isGlobal ? (int) $validated['department_id'] : (int) $user->department_id;
        if ($departmentId <= 0) {
            return back()->withErrors(['department_id' => 'Departemen karyawan wajib dipilih.']);
        }

        Employee::create([
            'department_id' => $departmentId,
            'employee_code' => trim($validated['employee_code']),
            'full_name' => trim($validated['full_name']),
            'position' => trim($validated['position']),
            'group_shift' => trim($validated['group_shift']),
            'overtime_scheme' => $validated['overtime_scheme'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Karyawan {$validated['full_name']} (NIK: {$validated['employee_code']}) berhasil ditambahkan.");
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();
        if (! $isGlobal && $employee->department_id !== $user->department_id) {
            abort(403, 'Anda hanya dapat mengubah data karyawan departemen sendiri.');
        }

        $validated = $request->validate([
            'employee_code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('employees', 'employee_code')->ignore($employee->id),
            ],
            'full_name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:100'],
            'department_id' => [$isGlobal ? 'required' : 'nullable', 'integer', 'exists:departments,id'],
            'group_shift' => ['required', 'string', 'max:32'],
            'overtime_scheme' => ['required', Rule::enum(OvertimeScheme::class)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $departmentId = $isGlobal ? (int) $validated['department_id'] : $employee->department_id;

        $employee->update([
            'department_id' => $departmentId,
            'employee_code' => trim($validated['employee_code']),
            'full_name' => trim($validated['full_name']),
            'position' => trim($validated['position']),
            'group_shift' => trim($validated['group_shift']),
            'overtime_scheme' => $validated['overtime_scheme'],
            'is_active' => $request->boolean('is_active', false),
        ]);

        return back()->with('success', "Data karyawan {$employee->full_name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();
        if (! $isGlobal && $employee->department_id !== $user->department_id) {
            abort(403, 'Anda hanya dapat menghapus data karyawan departemen sendiri.');
        }

        if ($employee->splItems()->exists()) {
            return back()->withErrors([
                'employee' => "Karyawan {$employee->full_name} sudah memiliki riwayat SPL sehingga tidak dapat dihapus. Ubah status menjadi Non-Aktif melalui tombol Edit.",
            ]);
        }

        $name = $employee->full_name;
        $employee->shiftSchedules()->delete();
        $employee->delete();

        return back()->with('success', "Karyawan {$name} berhasil dihapus.");
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $rows = CsvImportHelper::parseFile($request->file('csv_file')->getRealPath());
        if ($rows === []) {
            return back()->withErrors(['csv_file' => 'File CSV karyawan kosong atau tidak dapat dibaca.']);
        }

        $firstHeader = CsvImportHelper::mapHeaderColumns($rows[0]);
        $hasHeader = isset($firstHeader['nik'])
            || isset($firstHeader['employee_code'])
            || isset($firstHeader['nama_lengkap'])
            || isset($firstHeader['full_name']);

        $colNik = $firstHeader['nik'] ?? $firstHeader['employee_code'] ?? 0;
        $colName = $firstHeader['nama_lengkap'] ?? $firstHeader['nama'] ?? $firstHeader['full_name'] ?? 1;
        $colDept = $firstHeader['kode_departemen'] ?? $firstHeader['departemen'] ?? $firstHeader['department_code'] ?? 2;
        $colPos = $firstHeader['jabatan'] ?? $firstHeader['position'] ?? 3;
        $colShift = $firstHeader['shift_default'] ?? $firstHeader['shift'] ?? $firstHeader['group_shift'] ?? 4;
        $colScheme = $firstHeader['skema_lembur'] ?? $firstHeader['overtime_scheme'] ?? 5;
        $colActive = $firstHeader['status_aktif'] ?? $firstHeader['is_active'] ?? $firstHeader['aktif'] ?? 6;

        $dataRows = $hasHeader ? array_slice($rows, 1) : $rows;
        $user = $request->user();
        $isGlobal = $user->isSuperAdmin() || $user->isHrVerifier();

        $deptByCode = Department::query()
            ->get(['id', 'code'])
            ->mapWithKeys(fn (Department $d): array => [strtoupper(trim($d->code)) => $d->id])
            ->all();

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($dataRows as $cols) {
            $nik = trim((string) ($cols[$colNik] ?? ''));
            $fullName = trim((string) ($cols[$colName] ?? ''));
            if ($nik === '' || $fullName === '') {
                $skipped++;
                continue;
            }

            $rawDeptCode = strtoupper(trim((string) ($cols[$colDept] ?? '')));
            if ($isGlobal) {
                $deptId = $deptByCode[$rawDeptCode] ?? null;
                if ($deptId === null) {
                    $skipped++;
                    continue;
                }
            } else {
                if ($rawDeptCode !== '' && isset($deptByCode[$rawDeptCode]) && $deptByCode[$rawDeptCode] !== $user->department_id) {
                    $skipped++;
                    continue;
                }
                $deptId = (int) $user->department_id;
            }

            $position = trim((string) ($cols[$colPos] ?? '')) ?: 'Operator';
            $shift = trim((string) ($cols[$colShift] ?? '')) ?: 'Non-Shift';
            $rawScheme = strtoupper(trim((string) ($cols[$colScheme] ?? 'INDEX')));
            $scheme = OvertimeScheme::tryFrom($rawScheme) ?? OvertimeScheme::INDEX;
            $rawActive = strtolower(trim((string) ($cols[$colActive] ?? '1')));
            $isActive = ! in_array($rawActive, ['0', 'false', 'nonaktif', 'tidak', 'no'], true);

            $existing = Employee::query()->where('employee_code', $nik)->first();
            if ($existing) {
                if (! $isGlobal && $existing->department_id !== $user->department_id) {
                    $skipped++;
                    continue;
                }

                $existing->update([
                    'department_id' => $deptId,
                    'full_name' => mb_substr($fullName, 0, 150),
                    'position' => mb_substr($position, 0, 100),
                    'group_shift' => mb_substr($shift, 0, 32),
                    'overtime_scheme' => $scheme,
                    'is_active' => $isActive,
                ]);
                $updated++;
            } else {
                Employee::create([
                    'department_id' => $deptId,
                    'employee_code' => mb_substr($nik, 0, 32),
                    'full_name' => mb_substr($fullName, 0, 150),
                    'position' => mb_substr($position, 0, 100),
                    'group_shift' => mb_substr($shift, 0, 32),
                    'overtime_scheme' => $scheme,
                    'is_active' => $isActive,
                ]);
                $created++;
            }
        }

        if ($created === 0 && $updated === 0 && $skipped > 0) {
            return back()->withErrors([
                'csv_file' => "Tidak ada data karyawan yang valid diimpor ({$skipped} baris dilewati). Pastikan Kode_Departemen dan NIK sesuai.",
            ]);
        }

        return back()->with('success', "Import CSV karyawan selesai: {$created} baru, {$updated} diperbarui, {$skipped} baris dilewati.");
    }

    public function downloadTemplate(Request $request): Response
    {
        $this->authorizeManage($request);

        $user = $request->user();
        $deptCode = $user->department?->code
            ?? Department::active()->orderBy('id')->value('code')
            ?? 'CUTTING';

        $lines = [
            'NIK,Nama_Lengkap,Kode_Departemen,Jabatan,Shift_Default,Skema_Lembur,Status_Aktif',
            "100901,Budi Santoso,{$deptCode},Operator Produksi,A,INDEX,1",
            "100902,Siti Rahmawati,{$deptCode},Leader Shift,Non-Shift,INDEX,1",
        ];

        $csv = CsvImportHelper::withUtf8Bom(implode("\r\n", $lines)."\r\n");

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-master-karyawan.csv"',
        ]);
    }
}
