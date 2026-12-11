@extends('layouts.app')

@section('title', 'Jadwal Shift Karyawan — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Jadwal Shift Karyawan</h2>
            <div class="text-muted small">
                Input manual atau import CSV jadwal shift terbaru per karyawan &amp; tanggal.
            </div>
        </div>
        <a href="{{ route('shifts.template', ['department_id' => $filters['department_id'], 'shift_date' => $filters['shift_date']]) }}" class="btn btn-default btn-sm">
            <i class="fa-solid fa-download me-1"></i> Download Template CSV
        </a>
    </div>

    <div class="row g-3 mb-3">
        <!-- Input Manual Shift -->
        <div class="col-12 col-lg-7">
            <div class="espl-card p-3 h-100">
                <h6 class="fw-bold mb-2"><i class="fa-solid fa-pen-to-square text-primary me-1"></i> Input / Update Shift Manual</h6>
                <form method="POST" action="{{ route('shifts.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label small fw-bold mb-1">Karyawan</label>
                        <select name="employee_id" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Karyawan --</option>
                            @foreach($employees as $emp)
                                <option value="{{ $emp->id }}">{{ $emp->employee_code }} — {{ $emp->full_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold mb-1">Tanggal</label>
                        <input type="date" name="shift_date" value="{{ now('Asia/Jakarta')->toDateString() }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Shift</label>
                        <select name="shift_code" class="form-select form-select-sm" required>
                            @foreach($shiftOptions ?? ['Non-Shift', 'A', 'B', 'C'] as $shiftOpt)
                                <option value="{{ $shiftOpt }}">{{ $shiftOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100">Simpan</button>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold mb-1">Jam Masuk</label>
                        <input type="time" name="start_time" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold mb-1">Jam Pulang</label>
                        <input type="time" name="end_time" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check mt-2">
                            <input type="hidden" name="sync_default_shift" value="0">
                            <input type="checkbox" name="sync_default_shift" value="1" id="syncShiftManual" class="form-check-input">
                            <label class="form-check-label small" for="syncShiftManual">Sinkronkan juga ke Shift Default Master Karyawan (opsional)</label>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Import CSV Shift -->
        <div class="col-12 col-lg-5">
            <div class="espl-card p-3 h-100">
                <h6 class="fw-bold mb-2"><i class="fa-solid fa-file-csv text-success me-1"></i> Import Jadwal Shift (CSV)</h6>
                <form method="POST" action="{{ route('shifts.import') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-2">
                        <input type="file" name="csv_file" accept=".csv,.txt" class="form-control form-control-sm" required>
                        <div class="form-text small">Gunakan Template CSV standar admin (mendukung delimiter <code>,</code> atau <code>;</code>, format tanggal <code>YYYY-MM-DD</code> atau <code>DD/MM/YYYY</code>).</div>
                    </div>
                    <div class="form-check mb-2">
                        <input type="hidden" name="sync_default_shift" value="0">
                        <input type="checkbox" name="sync_default_shift" value="1" id="syncShiftCsv" class="form-check-input">
                        <label class="form-check-label small" for="syncShiftCsv">Update juga Shift Default Karyawan (opsional)</label>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fa-solid fa-upload me-1"></i> Upload &amp; Import CSV
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Tabel Jadwal Shift -->
    <div class="espl-card p-3">
        <form method="GET" action="{{ route('shifts.index') }}" class="row g-2 align-items-end mb-3">
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Filter Tanggal</label>
                <input type="date" name="shift_date" value="{{ $filters['shift_date'] }}" class="form-control form-control-sm">
            </div>
            @if($isGlobal)
                <div class="col-md-4">
                    <label class="form-label small fw-bold mb-1">Departemen</label>
                    <select name="department_id" class="form-select form-select-sm">
                        <option value="">Semua Departemen</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" @selected((string) $filters['department_id'] === (string) $dept->id)>
                                {{ $dept->code }} — {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                <a href="{{ route('shifts.index') }}" class="btn btn-default btn-sm">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover table-stock mb-2">
                <thead>
                    <tr>
                        <th class="text-center">Tanggal</th>
                        <th class="text-center">NIK</th>
                        <th>Nama Karyawan</th>
                        <th class="text-center">Departemen</th>
                        <th class="text-center">Shift</th>
                        <th class="text-center">Jam Kerja</th>
                        <th>Diperbarui Oleh</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($schedules as $sch)
                        <tr>
                            <td class="text-center font-mono-code">{{ $sch->shift_date->format('Y-m-d') }}</td>
                            <td class="text-center font-mono-code">{{ $sch->employee?->employee_code }}</td>
                            <td class="fw-bold">{{ $sch->employee?->full_name }}</td>
                            <td class="text-center">{{ $sch->department?->code }}</td>
                            <td class="text-center"><span class="badge badge-primary">{{ $sch->shift_code }}</span></td>
                            <td class="text-center font-mono-code">
                                {{ $sch->start_time && $sch->end_time ? $sch->start_time . ' - ' . $sch->end_time : '-' }}
                            </td>
                            <td class="small">{{ $sch->updater?->name ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Belum ada jadwal shift tersimpan. Gunakan form input atau import CSV di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $schedules->links('pagination::bootstrap-5') }}
    </div>
@endsection
