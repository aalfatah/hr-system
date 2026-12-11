@extends('layouts.app')

@section('title', 'Master Hari Libur — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Master Hari Libur</h2>
            <div class="text-muted small">
                Kelola tanggal libur nasional, cuti bersama, dan libur perusahaan yang otomatis menentukan tipe hari <code>HOLIDAY</code> saat pengajuan e-SPL.
            </div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createHolidayModal">
            <i class="fa-solid fa-plus me-1"></i> Tambah Hari Libur
        </button>
    </div>

    <!-- KPI Ringkas -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Total ({{ $filters['year'] === 'ALL' ? 'Semua Tahun' : $filters['year'] }})</div>
                <div class="fs-5 fw-bold text-primary">{{ $stats['total'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Libur Nasional</div>
                <div class="fs-5 fw-bold text-danger">{{ $stats['national'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Cuti Bersama</div>
                <div class="fs-5 fw-bold text-warning">{{ $stats['collective'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Libur Perusahaan</div>
                <div class="fs-5 fw-bold text-info">{{ $stats['company'] }}</div>
            </div>
        </div>
    </div>

    <!-- Filter Tahun + Preset Nasional + Import CSV -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="espl-card p-3 h-100">
                <h6 class="fw-bold small text-uppercase text-primary mb-2">
                    <i class="fa-solid fa-filter me-1"></i> Filter Daftar Hari Libur
                </h6>
                <form method="GET" action="{{ route('holidays.index') }}" class="row g-2 align-items-end">
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold mb-1">Tahun</label>
                        <select name="year" class="form-select form-select-sm">
                            <option value="ALL" @selected($filters['year'] === 'ALL')>Semua Tahun</option>
                            @foreach($availableYears as $yr)
                                <option value="{{ $yr }}" @selected((string) $filters['year'] === (string) $yr)>{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold mb-1">Tipe</label>
                        <select name="type" class="form-select form-select-sm">
                            <option value="ALL" @selected($filters['type'] === 'ALL')>Semua Tipe</option>
                            <option value="NATIONAL" @selected($filters['type'] === 'NATIONAL')>Nasional</option>
                            <option value="COLLECTIVE_LEAVE" @selected($filters['type'] === 'COLLECTIVE_LEAVE')>Cuti Bersama</option>
                            <option value="COMPANY" @selected($filters['type'] === 'COMPANY')>Perusahaan</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-bold mb-1">Cari Nama / Catatan</label>
                        <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Contoh: Natal, Idul Fitri...">
                    </div>
                    <div class="col-12 col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm w-100" title="Terapkan Filter">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </button>
                        <a href="{{ route('holidays.index') }}" class="btn btn-default btn-sm" title="Reset Filter">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="espl-card p-3 h-100">
                <h6 class="fw-bold small text-uppercase text-primary mb-2">
                    <i class="fa-solid fa-bolt me-1"></i> Preset Nasional &amp; Import CSV
                </h6>
                <form method="POST" action="{{ route('holidays.preset') }}" class="d-flex gap-2 align-items-center mb-2">
                    @csrf
                    <select name="preset_year" class="form-select form-select-sm" style="max-width: 130px;">
                        @foreach($presetYears as $py)
                            <option value="{{ $py }}" @selected((string) $filters['year'] === (string) $py)>Preset {{ $py }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline-primary btn-sm text-nowrap">
                        <i class="fa-solid fa-wand-magic-sparkles me-1"></i> Muat Preset Nasional
                    </button>
                    <a href="{{ route('holidays.template') }}" class="btn btn-default btn-sm ms-auto text-nowrap" title="Download Template CSV">
                        <i class="fa-solid fa-download me-1"></i> Template
                    </a>
                </form>

                <form method="POST" action="{{ route('holidays.import') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                    @csrf
                    <input type="file" name="csv_file" accept=".csv,.txt" class="form-control form-control-sm" required>
                    <button type="submit" class="btn btn-secondary btn-sm text-nowrap">
                        <i class="fa-solid fa-file-import me-1"></i> Import CSV
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Tabel Hari Libur -->
    <div class="espl-card p-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 130px;">Tanggal</th>
                        <th style="width: 110px;">Hari</th>
                        <th>Nama Hari Libur</th>
                        <th style="width: 150px;">Tipe</th>
                        <th style="width: 95px;" class="text-center">Berulang</th>
                        <th>Catatan</th>
                        <th style="width: 100px;" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($holidays as $h)
                        @php
                            $typeLabel = match($h->type->value) {
                                'NATIONAL' => 'Nasional',
                                'COLLECTIVE_LEAVE' => 'Cuti Bersama',
                                'COMPANY' => 'Perusahaan',
                            };
                            $typeBadge = match($h->type->value) {
                                'NATIONAL' => 'bg-danger-subtle text-danger border border-danger',
                                'COLLECTIVE_LEAVE' => 'bg-warning-subtle text-warning border border-warning',
                                'COMPANY' => 'bg-info-subtle text-info border border-info',
                            };
                        @endphp
                        <tr>
                            <td class="font-mono-code fw-bold">{{ $h->holiday_date->format('Y-m-d') }}</td>
                            <td class="text-muted small">{{ $h->holiday_date->locale('id')->translatedFormat('l') }}</td>
                            <td class="fw-semibold">{{ $h->name }}</td>
                            <td>
                                <span class="badge {{ $typeBadge }}" style="font-size: 0.72rem;">{{ $typeLabel }}</span>
                            </td>
                            <td class="text-center">
                                @if($h->is_recurring)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">Ya</span>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $h->notes ?: '-' }}</td>
                            <td class="text-center">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn btn-default btn-sm btn-icon-action"
                                            title="Edit Hari Libur"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editHolidayModal"
                                            data-id="{{ $h->id }}"
                                            data-date="{{ $h->holiday_date->format('Y-m-d') }}"
                                            data-name="{{ $h->name }}"
                                            data-type="{{ $h->type->value }}"
                                            data-recurring="{{ $h->is_recurring ? '1' : '0' }}"
                                            data-notes="{{ $h->notes ?? '' }}">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <form method="POST" action="{{ route('holidays.destroy', $h) }}"
                                          onsubmit="return confirm('Hapus hari libur {{ $h->holiday_date->format('Y-m-d') }} ({{ addslashes($h->name) }})?');"
                                          class="m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm btn-icon-action" title="Hapus Hari Libur">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Tidak ada data hari libur untuk filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($holidays->hasPages())
            <div class="mt-3">
                {{ $holidays->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Tambah Hari Libur -->
    <div class="modal fade" id="createHolidayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('holidays.store') }}" class="modal-content">
                @csrf
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title m-0 fs-6">
                        <i class="fa-solid fa-calendar-plus me-1"></i> Tambah Hari Libur
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Tanggal <span class="text-danger">*</span></label>
                        <input type="date" name="holiday_date" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Hari Libur <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Contoh: Hari Raya Idul Fitri" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Tipe <span class="text-danger">*</span></label>
                        <select name="type" class="form-select form-select-sm" required>
                            <option value="NATIONAL">Nasional (NATIONAL)</option>
                            <option value="COLLECTIVE_LEAVE">Cuti Bersama (COLLECTIVE_LEAVE)</option>
                            <option value="COMPANY">Libur Perusahaan (COMPANY)</option>
                        </select>
                    </div>
                    <div class="form-check mb-2">
                        <input type="hidden" name="is_recurring" value="0">
                        <input type="checkbox" name="is_recurring" value="1" id="createRecurring" class="form-check-input">
                        <label class="form-check-label small" for="createRecurring">Berulang setiap tahun (tanggal tetap)</label>
                    </div>
                    <div>
                        <label class="form-label small fw-bold">Catatan</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Opsional">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Hari Libur -->
    <div class="modal fade" id="editHolidayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" id="editHolidayForm" action="#" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title m-0 fs-6">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Edit Hari Libur
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Tanggal <span class="text-danger">*</span></label>
                        <input type="date" name="holiday_date" id="editHolidayDate" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Hari Libur <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editHolidayName" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Tipe <span class="text-danger">*</span></label>
                        <select name="type" id="editHolidayType" class="form-select form-select-sm" required>
                            <option value="NATIONAL">Nasional (NATIONAL)</option>
                            <option value="COLLECTIVE_LEAVE">Cuti Bersama (COLLECTIVE_LEAVE)</option>
                            <option value="COMPANY">Libur Perusahaan (COMPANY)</option>
                        </select>
                    </div>
                    <div class="form-check mb-2">
                        <input type="hidden" name="is_recurring" value="0">
                        <input type="checkbox" name="is_recurring" value="1" id="editHolidayRecurring" class="form-check-input">
                        <label class="form-check-label small" for="editHolidayRecurring">Berulang setiap tahun (tanggal tetap)</label>
                    </div>
                    <div>
                        <label class="form-label small fw-bold">Catatan</label>
                        <input type="text" name="notes" id="editHolidayNotes" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const editModal = document.getElementById('editHolidayModal');
    if (!editModal) return;

    editModal.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (!btn) return;

        const id = btn.getAttribute('data-id');
        document.getElementById('editHolidayForm').action = "{{ url('/holidays') }}/" + id;
        document.getElementById('editHolidayDate').value = btn.getAttribute('data-date') || '';
        document.getElementById('editHolidayName').value = btn.getAttribute('data-name') || '';
        document.getElementById('editHolidayType').value = btn.getAttribute('data-type') || 'NATIONAL';
        document.getElementById('editHolidayRecurring').checked = btn.getAttribute('data-recurring') === '1';
        document.getElementById('editHolidayNotes').value = btn.getAttribute('data-notes') || '';
    });
})();
</script>
@endpush
