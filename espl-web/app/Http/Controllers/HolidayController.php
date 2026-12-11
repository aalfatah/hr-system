<?php

namespace App\Http\Controllers;

use App\Enums\HolidayType;
use App\Models\Holiday;
use App\Support\CsvImportHelper;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HolidayController extends Controller
{
    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin yang berwenang mengelola Master Hari Libur.');
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $currentYear = (int) now('Asia/Jakarta')->format('Y');
        $selectedYear = (string) $request->query('year', (string) $currentYear);
        $selectedType = strtoupper(trim((string) $request->query('type', 'ALL')));
        $search = trim((string) $request->query('q', ''));

        $query = Holiday::query()->orderBy('holiday_date');

        if ($selectedYear !== '' && strtoupper($selectedYear) !== 'ALL' && ctype_digit($selectedYear)) {
            $yearInt = (int) $selectedYear;
            $query->whereDate('holiday_date', '>=', sprintf('%04d-01-01', $yearInt))
                ->whereDate('holiday_date', '<=', sprintf('%04d-12-31', $yearInt));
        } else {
            $selectedYear = 'ALL';
        }

        if ($selectedType !== '' && $selectedType !== 'ALL') {
            $query->where('type', $selectedType);
        } else {
            $selectedType = 'ALL';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $holidays = $query->paginate(25)->withQueryString();

        $dbYears = Holiday::query()
            ->pluck('holiday_date')
            ->map(fn ($d): int => (int) Carbon::parse((string) $d)->format('Y'))
            ->unique()
            ->all();

        $availableYears = collect(array_merge(
            [$currentYear - 1, $currentYear, $currentYear + 1],
            $dbYears
        ))
            ->unique()
            ->sortDesc()
            ->values();

        $statsQuery = Holiday::query();
        if ($selectedYear !== 'ALL' && ctype_digit($selectedYear)) {
            $yearInt = (int) $selectedYear;
            $statsQuery->whereDate('holiday_date', '>=', sprintf('%04d-01-01', $yearInt))
                ->whereDate('holiday_date', '<=', sprintf('%04d-12-31', $yearInt));
        }
        $allMatchingForStats = $statsQuery->get(['type']);

        return view('holidays.index', [
            'holidays' => $holidays,
            'availableYears' => $availableYears,
            'holidayTypes' => HolidayType::cases(),
            'filters' => [
                'year' => $selectedYear,
                'type' => $selectedType,
                'q' => $search,
            ],
            'stats' => [
                'total' => $allMatchingForStats->count(),
                'national' => $allMatchingForStats->where('type', HolidayType::NATIONAL)->count(),
                'company' => $allMatchingForStats->where('type', HolidayType::COMPANY)->count(),
                'collective' => $allMatchingForStats->where('type', HolidayType::COLLECTIVE_LEAVE)->count(),
            ],
            'presetYears' => [2025, 2026, 2027],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'holiday_date' => ['required', 'date_format:Y-m-d', 'unique:holidays,holiday_date'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(HolidayType::class)],
            'is_recurring' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        Holiday::create([
            'holiday_date' => $validated['holiday_date'],
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'is_recurring' => $request->boolean('is_recurring', false),
            'notes' => isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null,
        ]);

        return back()->with('success', "Hari libur {$validated['holiday_date']} ({$validated['name']}) berhasil ditambahkan.");
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'holiday_date' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique('holidays', 'holiday_date')->ignore($holiday->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(HolidayType::class)],
            'is_recurring' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $holiday->update([
            'holiday_date' => $validated['holiday_date'],
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'is_recurring' => $request->boolean('is_recurring', false),
            'notes' => isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null,
        ]);

        return back()->with('success', "Hari libur {$validated['holiday_date']} berhasil diperbarui.");
    }

    public function destroy(Request $request, Holiday $holiday): RedirectResponse
    {
        $this->authorizeManage($request);

        $label = $holiday->holiday_date->format('Y-m-d').' — '.$holiday->name;
        $holiday->delete();

        return back()->with('success', "Hari libur {$label} berhasil dihapus.");
    }

    public function importPreset(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'preset_year' => ['required', 'integer', Rule::in([2025, 2026, 2027])],
        ]);

        $year = (int) $validated['preset_year'];
        $presets = $this->nationalHolidayPresets($year);
        $inserted = 0;
        $skipped = 0;

        foreach ($presets as $row) {
            $exists = Holiday::query()->whereDate('holiday_date', $row['holiday_date'])->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            Holiday::create($row);
            $inserted++;
        }

        return redirect()
            ->route('holidays.index', ['year' => (string) $year])
            ->with('success', "Preset hari libur nasional {$year}: {$inserted} tanggal ditambahkan, {$skipped} tanggal sudah ada.");
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $rows = CsvImportHelper::parseFile($request->file('csv_file')->getRealPath());
        if ($rows === []) {
            return back()->withErrors(['csv_file' => 'File CSV hari libur kosong atau tidak dapat dibaca.']);
        }

        $firstHeader = CsvImportHelper::mapHeaderColumns($rows[0]);
        $hasHeader = isset($firstHeader['tanggal'])
            || isset($firstHeader['date'])
            || isset($firstHeader['holiday_date'])
            || isset($firstHeader['nama_libur'])
            || isset($firstHeader['name']);

        $colDate = $firstHeader['tanggal'] ?? $firstHeader['date'] ?? $firstHeader['holiday_date'] ?? 0;
        $colName = $firstHeader['nama_libur'] ?? $firstHeader['nama'] ?? $firstHeader['name'] ?? 1;
        $colType = $firstHeader['tipe'] ?? $firstHeader['type'] ?? 2;
        $colRec = $firstHeader['berulang'] ?? $firstHeader['is_recurring'] ?? $firstHeader['recurring'] ?? 3;
        $colNotes = $firstHeader['catatan'] ?? $firstHeader['notes'] ?? 4;

        $dataRows = $hasHeader ? array_slice($rows, 1) : $rows;

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($dataRows as $cols) {
            $rawDate = trim((string) ($cols[$colDate] ?? ''));
            $name = trim((string) ($cols[$colName] ?? ''));
            if ($rawDate === '' || $name === '') {
                $skipped++;
                continue;
            }

            $dateStr = CsvImportHelper::parseDate($rawDate);
            if ($dateStr === null) {
                $skipped++;
                continue;
            }

            $rawType = strtoupper(trim((string) ($cols[$colType] ?? 'NATIONAL')));
            $type = match ($rawType) {
                'NATIONAL', 'NASIONAL', 'LIBUR NASIONAL' => HolidayType::NATIONAL,
                'COLLECTIVE_LEAVE', 'CUTI BERSAMA', 'CUTI_BERSAMA' => HolidayType::COLLECTIVE_LEAVE,
                'COMPANY', 'PERUSAHAAN', 'INTERNAL' => HolidayType::COMPANY,
                default => HolidayType::tryFrom($rawType) ?? HolidayType::NATIONAL,
            };

            $isRecurring = in_array(
                strtolower(trim((string) ($cols[$colRec] ?? '0'))),
                ['1', 'true', 'ya', 'yes', 'y'],
                true
            );
            $notes = trim((string) ($cols[$colNotes] ?? ''));

            $existing = Holiday::query()->whereDate('holiday_date', $dateStr)->first();
            if ($existing) {
                $existing->update([
                    'holiday_date' => $dateStr,
                    'name' => mb_substr($name, 0, 150),
                    'type' => $type,
                    'is_recurring' => $isRecurring,
                    'notes' => $notes !== '' ? mb_substr($notes, 0, 255) : null,
                ]);
                $updated++;
            } else {
                Holiday::create([
                    'holiday_date' => $dateStr,
                    'name' => mb_substr($name, 0, 150),
                    'type' => $type,
                    'is_recurring' => $isRecurring,
                    'notes' => $notes !== '' ? mb_substr($notes, 0, 255) : null,
                ]);
                $created++;
            }
        }

        if ($created === 0 && $updated === 0 && $skipped > 0) {
            return back()->withErrors([
                'csv_file' => "Tidak ada baris valid yang dapat diimpor ({$skipped} baris dilewati). Pastikan format kolom: Tanggal,Nama_Libur,Tipe,Berulang,Catatan.",
            ]);
        }

        return back()->with('success', "Import CSV hari libur selesai: {$created} baru, {$updated} diperbarui, {$skipped} baris dilewati.");
    }

    public function downloadTemplate(Request $request): Response
    {
        $this->authorizeManage($request);

        $lines = ['Tanggal,Nama_Libur,Tipe,Berulang,Catatan'];
        $existing = Holiday::query()->orderBy('holiday_date')->limit(50)->get();

        if ($existing->isNotEmpty()) {
            foreach ($existing as $h) {
                $lines[] = implode(',', [
                    $h->holiday_date->format('Y-m-d'),
                    '"'.str_replace('"', '""', $h->name).'"',
                    $h->type->value,
                    $h->is_recurring ? '1' : '0',
                    '"'.str_replace('"', '""', (string) ($h->notes ?? '')).'"',
                ]);
            }
        } else {
            $lines[] = '2026-12-25,Hari Raya Natal,NATIONAL,1,Libur Nasional';
            $lines[] = '2026-12-26,Cuti Bersama Natal,COLLECTIVE_LEAVE,0,Cuti Bersama';
            $lines[] = '2026-08-18,Hari Ulang Tahun Perusahaan,COMPANY,1,Libur Internal KCC';
        }

        $csv = CsvImportHelper::withUtf8Bom(implode("\r\n", $lines)."\r\n");

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-hari-libur.csv"',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function nationalHolidayPresets(int $year): array
    {
        $catalog = [
            2025 => [
                ['2025-01-01', 'Tahun Baru 2025 Masehi', 'NATIONAL', true],
                ['2025-01-27', 'Isra Mikraj Nabi Muhammad SAW', 'NATIONAL', false],
                ['2025-01-29', 'Tahun Baru Imlek 2576 Kongzili', 'NATIONAL', false],
                ['2025-03-29', 'Hari Suci Nyepi (Tahun Baru Saka 1947)', 'NATIONAL', false],
                ['2025-03-31', 'Hari Raya Idul Fitri 1446 Hijriah', 'NATIONAL', false],
                ['2025-04-01', 'Hari Raya Idul Fitri 1446 Hijriah (Hari Kedua)', 'NATIONAL', false],
                ['2025-04-18', 'Wafat Yesus Kristus', 'NATIONAL', false],
                ['2025-05-01', 'Hari Buruh Internasional', 'NATIONAL', true],
                ['2025-05-12', 'Hari Raya Waisak 2569 BE', 'NATIONAL', false],
                ['2025-05-29', 'Kenaikan Yesus Kristus', 'NATIONAL', false],
                ['2025-06-01', 'Hari Lahir Pancasila', 'NATIONAL', true],
                ['2025-06-06', 'Hari Raya Idul Adha 1446 Hijriah', 'NATIONAL', false],
                ['2025-06-27', '1 Muharam Tahun Baru Islam 1447 Hijriah', 'NATIONAL', false],
                ['2025-08-17', 'Hari Proklamasi Kemerdekaan RI', 'NATIONAL', true],
                ['2025-09-05', 'Maulid Nabi Muhammad SAW', 'NATIONAL', false],
                ['2025-12-25', 'Kelahiran Yesus Kristus (Natal)', 'NATIONAL', true],
            ],
            2026 => [
                ['2026-01-01', 'Tahun Baru 2026 Masehi', 'NATIONAL', true],
                ['2026-01-16', 'Isra Mikraj Nabi Muhammad SAW', 'NATIONAL', false],
                ['2026-02-17', 'Tahun Baru Imlek 2577 Kongzili', 'NATIONAL', false],
                ['2026-03-19', 'Hari Suci Nyepi (Tahun Baru Saka 1948)', 'NATIONAL', false],
                ['2026-03-20', 'Hari Raya Idul Fitri 1447 Hijriah', 'NATIONAL', false],
                ['2026-03-21', 'Hari Raya Idul Fitri 1447 Hijriah (Hari Kedua)', 'NATIONAL', false],
                ['2026-04-03', 'Wafat Yesus Kristus', 'NATIONAL', false],
                ['2026-05-01', 'Hari Buruh Internasional', 'NATIONAL', true],
                ['2026-05-14', 'Kenaikan Yesus Kristus', 'NATIONAL', false],
                ['2026-05-27', 'Hari Raya Idul Adha 1447 Hijriah', 'NATIONAL', false],
                ['2026-05-31', 'Hari Raya Waisak 2570 BE', 'NATIONAL', false],
                ['2026-06-01', 'Hari Lahir Pancasila', 'NATIONAL', true],
                ['2026-06-16', '1 Muharam Tahun Baru Islam 1448 Hijriah', 'NATIONAL', false],
                ['2026-08-17', 'Hari Proklamasi Kemerdekaan RI', 'NATIONAL', true],
                ['2026-08-25', 'Maulid Nabi Muhammad SAW', 'NATIONAL', false],
                ['2026-12-25', 'Kelahiran Yesus Kristus (Natal)', 'NATIONAL', true],
            ],
            2027 => [
                ['2027-01-01', 'Tahun Baru 2027 Masehi', 'NATIONAL', true],
                ['2027-01-05', 'Isra Mikraj Nabi Muhammad SAW', 'NATIONAL', false],
                ['2027-02-06', 'Tahun Baru Imlek 2578 Kongzili', 'NATIONAL', false],
                ['2027-03-09', 'Hari Raya Idul Fitri 1448 Hijriah', 'NATIONAL', false],
                ['2027-03-10', 'Hari Raya Idul Fitri 1448 Hijriah (Hari Kedua)', 'NATIONAL', false],
                ['2027-03-26', 'Wafat Yesus Kristus', 'NATIONAL', false],
                ['2027-04-08', 'Hari Suci Nyepi (Tahun Baru Saka 1949)', 'NATIONAL', false],
                ['2027-05-01', 'Hari Buruh Internasional', 'NATIONAL', true],
                ['2027-05-06', 'Kenaikan Yesus Kristus', 'NATIONAL', false],
                ['2027-05-16', 'Hari Raya Idul Adha 1448 Hijriah', 'NATIONAL', false],
                ['2027-05-20', 'Hari Raya Waisak 2571 BE', 'NATIONAL', false],
                ['2027-06-01', 'Hari Lahir Pancasila', 'NATIONAL', true],
                ['2027-06-06', '1 Muharam Tahun Baru Islam 1449 Hijriah', 'NATIONAL', false],
                ['2027-08-15', 'Maulid Nabi Muhammad SAW', 'NATIONAL', false],
                ['2027-08-17', 'Hari Proklamasi Kemerdekaan RI', 'NATIONAL', true],
                ['2027-12-25', 'Kelahiran Yesus Kristus (Natal)', 'NATIONAL', true],
            ],
        ];

        return array_map(fn (array $item): array => [
            'holiday_date' => $item[0],
            'name' => $item[1],
            'type' => $item[2],
            'is_recurring' => $item[3],
            'notes' => "Preset Hari Libur Nasional {$year}",
        ], $catalog[$year] ?? []);
    }
}
