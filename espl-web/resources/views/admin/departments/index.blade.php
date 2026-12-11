@extends('layouts.app')

@section('title', 'Manajemen Departemen — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Manajemen Departemen</h2>
            <div class="text-muted small">Kelola daftar departemen / section untuk isolasi akses dan alur SPL.</div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createDeptModal">
            <i class="fa-solid fa-plus me-1"></i> Tambah Departemen
        </button>
    </div>

    <div class="espl-card p-3">
        <div class="table-responsive">
            <table class="table table-hover table-stock mb-0">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Departemen</th>
                        <th>Deskripsi</th>
                        <th class="text-center">User</th>
                        <th class="text-center">Karyawan</th>
                        <th class="text-center">SPL</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 90px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($departments as $dept)
                        <tr>
                            <td class="font-mono-code fw-bold">{{ $dept->code }}</td>
                            <td class="fw-bold">{{ $dept->name }}</td>
                            <td>{{ $dept->description ?: '-' }}</td>
                            <td class="text-center">{{ $dept->users_count }}</td>
                            <td class="text-center">{{ $dept->employees_count }}</td>
                            <td class="text-center">{{ $dept->spl_requests_count }}</td>
                            <td class="text-center">
                                <span class="badge {{ $dept->is_active ? 'badge-success' : 'badge-secondary' }}">
                                    {{ $dept->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="text-center text-nowrap">
                                <button type="button" class="btn btn-warning btn-xs btn-edit-dept"
                                        data-id="{{ $dept->id }}"
                                        data-code="{{ $dept->code }}"
                                        data-name="{{ $dept->name }}"
                                        data-description="{{ $dept->description }}"
                                        data-active="{{ $dept->is_active ? 1 : 0 }}"
                                        title="Edit Departemen">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.departments.destroy', $dept) }}" class="d-inline"
                                      onsubmit="return confirm('Hapus departemen {{ $dept->code }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-xs" title="Hapus Departemen">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Belum ada departemen.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah Departemen -->
    <div class="modal fade" id="createDeptModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.departments.store') }}" class="modal-content">
                @csrf
                <div class="modal-header bg-primary">
                    <h5 class="modal-title m-0">Tambah Departemen Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Kode Departemen <span class="text-danger">*</span></label>
                        <input type="text" name="code" class="form-control form-control-sm" placeholder="Contoh: PACKING" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Departemen <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Contoh: Packing & Dispatch" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Deskripsi</label>
                        <input type="text" name="description" class="form-control form-control-sm">
                    </div>
                    <div class="form-check mt-2">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" class="form-check-input" id="createDeptActive" checked>
                        <label class="form-check-label small" for="createDeptActive">Departemen Aktif</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Departemen -->
    <div class="modal fade" id="editDeptModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" id="editDeptForm" action="" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header bg-primary">
                    <h5 class="modal-title m-0">Edit Departemen</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Kode Departemen <span class="text-danger">*</span></label>
                        <input type="text" name="code" id="editDeptCode" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Departemen <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editDeptName" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Deskripsi</label>
                        <input type="text" name="description" id="editDeptDesc" class="form-control form-control-sm">
                    </div>
                    <div class="form-check mt-2">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" class="form-check-input" id="editDeptActive">
                        <label class="form-check-label small" for="editDeptActive">Departemen Aktif</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Perbarui</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.btn-edit-dept').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('editDeptForm').action = '/admin/departments/' + this.dataset.id;
        document.getElementById('editDeptCode').value = this.dataset.code || '';
        document.getElementById('editDeptName').value = this.dataset.name || '';
        document.getElementById('editDeptDesc').value = this.dataset.description || '';
        document.getElementById('editDeptActive').checked = this.dataset.active === '1';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editDeptModal')).show();
    });
});
</script>
@endpush
