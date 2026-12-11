@extends('layouts.app')

@section('title', 'Master Karyawan Lembur — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Master Karyawan Lembur</h2>
            <div class="text-muted small">
                Data karyawan yang dapat dipilih saat pengajuan e-SPL (terhubung ke Departemen &amp; Jadwal Shift, bukan untuk membuat akun login).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('shifts.index') }}" class="btn btn-default btn-sm">
                <i class="fa-solid fa-calendar-days me-1"></i> Kelola Jadwal Shift
            </a>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createEmployeeModal">
                <i class="fa-solid fa-user-plus me-1"></i> Tambah Karyawan
            </button>
        </div>
    </div>

    <!-- KPI Ringkas -->
    <div class="row g-2 mb-3">
        <div class="col-4">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Total Karyawan</div>
                <div class="fs-5 fw-bold text-primary">{{ $stats['total'] }}</div>
            </div>
        </div>
        <div class="col-4">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Karyawan Aktif</div>
                <div class="fs-5 fw-bold text-success">{{ $stats['active'] }}</div>
            </div>
        </div>
        <div class="col-4">
            <div class="espl-card p-2 px-3">
                <div class="small text-muted">Non-Aktif</div>
                <div class="fs-5 fw-bold text-secondary">{{ $stats['inactive'] }}</div>
            </div>
        </div>
    </div>

    <!-- Filter & Opsional Import CSV -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="espl-card p-3 h-100">
                <h6 class="fw-bold small text-uppercase text-primary mb-2">
                    <i class="fa-solid fa-filter me-1"></i> Filter Data Karyawan
                </h6>
                <form method="GET" action="{{ route('employees.index') }}" class="row g-2 align-items-end">
                    @if($isGlobal)
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-bold mb-1">Departemen</label>
                            <select name="department_id" class="form-select form-select-sm">
                                <option value="">Semua Dept</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}" @selected((string) $filters['department_id'] === (string) $dept->id)>
                                        {{ $dept->code }} — {{ $dept->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold mb-1">Shift Default</label>
                        <select name="shift" class="form-select form-select-sm">
                            <option value="ALL" @selected($filters['shift'] === 'ALL')>Semua Shift</option>
                            @foreach($shiftOptions as $sh)
                                <option value="{{ $sh }}" @selected($filters['shift'] === $sh)>{{ $sh }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-bold mb-1">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="ALL" @selected($filters['status'] === 'ALL')>Semua</option>
                            <option value="ACTIVE" @selected($filters['status'] === 'ACTIVE')>Aktif</option>
                            <option value="INACTIVE" @selected($filters['status'] === 'INACTIVE')>Non-Aktif</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-bold mb-1">Cari NIK / Nama</label>
                        <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="NIK, nama, jabatan...">
                    </div>
                    <div class="col-12 col-md-auto d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm" title="Terapkan Filter">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </button>
                        <a href="{{ route('employees.index') }}" class="btn btn-default btn-sm" title="Reset Filter">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="espl-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold small text-uppercase text-primary m-0">
                        <i class="fa-solid fa-file-csv me-1"></i> Import CSV Karyawan (Opsional)
                    </h6>
                    <a href="{{ route('employees.template') }}" class="btn btn-default btn-sm">
                        <i class="fa-solid fa-download me-1"></i> Template CSV
                    </a>
                </div>
                <form method="POST" action="{{ route('employees.import') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                    @csrf
                    <input type="file" name="csv_file" accept=".csv,.txt" class="form-control form-control-sm" required>
                    <button type="submit" class="btn btn-secondary btn-sm text-nowrap">
                        <i class="fa-solid fa-file-import me-1"></i> Import
                    </button>
                </form>
                <div class="form-text small mt-1">
                    Kolom: <code>NIK, Nama_Lengkap, Kode_Departemen, Jabatan, Shift_Default, Skema_Lembur, Status_Aktif</code>.
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel Master Karyawan -->
    <div class="espl-card p-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 110px;">NIK</th>
                        <th>Nama Lengkap</th>
                        <th>Departemen</th>
                        <th>Jabatan</th>
                        <th style="width: 110px;">Shift Default</th>
                        <th style="width: 90px;" class="text-center">Skema</th>
                        <th style="width: 95px;" class="text-center">Status</th>
                        <th style="width: 100px;" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $emp)
                        <tr>
                            <td class="font-mono-code fw-bold">{{ $emp->employee_code }}</td>
                            <td class="fw-semibold">{{ $emp->full_name }}</td>
                            <td>
                                <span class="badge" style="font-size: 0.72rem; background-color: #eef2fa; color: #1a4298; border: 1px solid #cbd5e1;">
                                    {{ $emp->department?->code }} — {{ $emp->department?->name }}
                                </span>
                            </td>
                            <td class="small">{{ $emp->position }}</td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.72rem;">
                                    {{ $emp->group_shift }}
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="font-mono-code small">{{ $emp->overtime_scheme->value }}</span>
                            </td>
                            <td class="text-center">
                                @if($emp->is_active)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.72rem;">Aktif</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.72rem;">Non-Aktif</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn btn-default btn-sm btn-icon-action"
                                            title="Edit Karyawan"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editEmployeeModal"
                                            data-id="{{ $emp->id }}"
                                            data-nik="{{ $emp->employee_code }}"
                                            data-name="{{ $emp->full_name }}"
                                            data-department="{{ $emp->department_id }}"
                                            data-position="{{ $emp->position }}"
                                            data-shift="{{ $emp->group_shift }}"
                                            data-scheme="{{ $emp->overtime_scheme->value }}"
                                            data-active="{{ $emp->is_active ? '1' : '0' }}">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <form method="POST" action="{{ route('employees.destroy', $emp) }}"
                                          onsubmit="return confirm('Hapus karyawan {{ addslashes($emp->full_name) }} ({{ $emp->employee_code }})?');"
                                          class="m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm btn-icon-action" title="Hapus Karyawan">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                Tidak ada data karyawan untuk filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($employees->hasPages())
            <div class="mt-3">
                {{ $employees->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Tambah Karyawan -->
    <div class="modal fade" id="createEmployeeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('employees.store') }}" class="modal-content">
                @csrf
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title m-0 fs-6">
                        <i class="fa-solid fa-user-plus me-1"></i> Tambah Karyawan Lembur
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-5">
                            <label class="form-label small fw-bold">NIK <span class="text-danger">*</span></label>
                            <input type="text" name="employee_code" class="form-control form-control-sm" placeholder="Contoh: 100901" required>
                        </div>
                        <div class="col-7">
                            <label class="form-label small fw-bold">Departemen <span class="text-danger">*</span></label>
                            @if($isGlobal)
                                <select name="department_id" class="form-select form-select-sm" required>
                                    @foreach($departments as $dept)
                                        <option value="{{ $dept->id }}">{{ $dept->code }} — {{ $dept->name }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" class="form-control form-control-sm bg-light"
                                       value="{{ auth()->user()->department?->code }} — {{ auth()->user()->department?->name }}" readonly>
                            @endif
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Jabatan <span class="text-danger">*</span></label>
                        <input type="text" name="position" class="form-control form-control-sm" placeholder="Operator / Leader / Staff" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Shift Default <span class="text-danger">*</span></label>
                            <input type="text" name="group_shift" list="shiftList" class="form-control form-control-sm" value="Non-Shift" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Skema Lembur <span class="text-danger">*</span></label>
                            <select name="overtime_scheme" class="form-select form-select-sm" required>
                                @foreach($overtimeSchemes as $scheme)
                                    <option value="{{ $scheme->value }}">{{ $scheme->value }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-check">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" id="createEmpActive" class="form-check-input" checked>
                        <label class="form-check-label small" for="createEmpActive">Karyawan Aktif (dapat dipilih pada e-SPL)</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Karyawan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Karyawan -->
    <div class="modal fade" id="editEmployeeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" id="editEmployeeForm" action="#" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title m-0 fs-6">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Edit Karyawan Lembur
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-5">
                            <label class="form-label small fw-bold">NIK <span class="text-danger">*</span></label>
                            <input type="text" name="employee_code" id="editEmpNik" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-7">
                            <label class="form-label small fw-bold">Departemen <span class="text-danger">*</span></label>
                            @if($isGlobal)
                                <select name="department_id" id="editEmpDept" class="form-select form-select-sm" required>
                                    @foreach($departments as $dept)
                                        <option value="{{ $dept->id }}">{{ $dept->code }} — {{ $dept->name }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" class="form-control form-control-sm bg-light"
                                       value="{{ auth()->user()->department?->code }} — {{ auth()->user()->department?->name }}" readonly>
                            @endif
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" id="editEmpName" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Jabatan <span class="text-danger">*</span></label>
                        <input type="text" name="position" id="editEmpPosition" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Shift Default <span class="text-danger">*</span></label>
                            <input type="text" name="group_shift" id="editEmpShift" list="shiftList" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Skema Lembur <span class="text-danger">*</span></label>
                            <select name="overtime_scheme" id="editEmpScheme" class="form-select form-select-sm" required>
                                @foreach($overtimeSchemes as $scheme)
                                    <option value="{{ $scheme->value }}">{{ $scheme->value }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-check">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" id="editEmpActive" class="form-check-input">
                        <label class="form-check-label small" for="editEmpActive">Karyawan Aktif (dapat dipilih pada e-SPL)</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <datalist id="shiftList">
        @foreach($shiftOptions as $sh)
            <option value="{{ $sh }}">
        @endforeach
    </datalist>
@endsection

@push('scripts')
<script>
(function () {
    const editModal = document.getElementById('editEmployeeModal');
    if (!editModal) return;

    editModal.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (!btn) return;

        const id = btn.getAttribute('data-id');
        document.getElementById('editEmployeeForm').action = "{{ url('/employees') }}/" + id;
        document.getElementById('editEmpNik').value = btn.getAttribute('data-nik') || '';
        document.getElementById('editEmpName').value = btn.getAttribute('data-name') || '';
        document.getElementById('editEmpPosition').value = btn.getAttribute('data-position') || '';
        document.getElementById('editEmpShift').value = btn.getAttribute('data-shift') || 'Non-Shift';
        document.getElementById('editEmpScheme').value = btn.getAttribute('data-scheme') || 'INDEX';
        document.getElementById('editEmpActive').checked = btn.getAttribute('data-active') === '1';

        const deptSel = document.getElementById('editEmpDept');
        if (deptSel) {
            deptSel.value = btn.getAttribute('data-department') || '';
        }
    });
})();
</script>
@endpush
