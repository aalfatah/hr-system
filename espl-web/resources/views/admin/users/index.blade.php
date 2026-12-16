@extends('layouts.app')

@section('title', 'Manajemen User & Hak Akses — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Manajemen User &amp; Hak Akses</h2>
            <div class="text-muted small">Kelola akun pengguna, departemen, serta checkbox hak akses menu secara fleksibel.</div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" id="btnOpenCreateUser">
            <i class="fa-solid fa-user-plus me-1"></i> Tambah User
        </button>
    </div>

    <div class="espl-card p-3">
        <div class="table-responsive">
            <table class="table table-hover table-stock mb-0">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Email</th>
                        <th class="text-center">Role</th>
                        <th class="text-center">Departemen</th>
                        <th>Jabatan</th>
                        <th class="text-center">Hak Akses</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 90px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $u)
                        @php $effPerms = $u->effectivePermissions(); @endphp
                        <tr>
                            <td class="fw-bold">{{ $u->name }}</td>
                            <td class="font-mono-code small">{{ $u->email }}</td>
                            <td class="text-center">
                                <span class="badge badge-primary">{{ $u->role->label() }}</span>
                            </td>
                            <td class="text-center">{{ $u->department?->code ?? 'GLOBAL' }}</td>
                            <td>{{ $u->position ?: '-' }}</td>
                            <td class="text-center">
                                <span class="badge badge-info">{{ count($effPerms) }} izin</span>
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $u->is_active ? 'badge-success' : 'badge-secondary' }}">
                                    {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="text-center text-nowrap">
                                <button type="button" class="btn btn-warning btn-xs btn-edit-user"
                                        data-id="{{ $u->id }}"
                                        data-name="{{ $u->name }}"
                                        data-email="{{ $u->email }}"
                                        data-role="{{ $u->role->value }}"
                                        data-dept="{{ $u->department_id }}"
                                        data-position="{{ $u->position }}"
                                        data-active="{{ $u->is_active ? 1 : 0 }}"
                                        data-permissions='@json($effPerms)'
                                        title="Edit User & Hak Akses">
                                    <i class="fa-solid fa-user-pen"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.users.destroy', $u) }}" class="d-inline"
                                      onsubmit="return confirm('Hapus / nonaktifkan user {{ $u->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-xs" title="Hapus User">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Form User + Checkbox Hak Akses (Tambah / Edit) -->
    <div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form method="POST" id="userForm" action="{{ route('admin.users.store') }}" class="modal-content">
                @csrf
                <input type="hidden" name="_method" id="userFormMethod" value="POST">
                <div class="modal-header bg-primary">
                    <h5 class="modal-title m-0" id="userModalTitle">Tambah User Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="uName" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" id="uEmail" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Role <span class="text-danger">*</span></label>
                            <select name="role" id="uRole" class="form-select form-select-sm" required>
                                @foreach($roles as $role)
                                    <option value="{{ $role->value }}">{{ $role->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Departemen</label>
                            <select name="department_id" id="uDept" class="form-select form-select-sm">
                                <option value="">-- Global / Tidak Terikat --</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->code }} — {{ $dept->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Jabatan<span class="text-muted"> (Contoh: Staff, Manager, Operator, etc)</span></label>
                            <input type="text" name="position" id="uPos" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Password <span id="uPwdHint" class="text-muted">(min 6 karakter)</span></label>
                            <input type="password" name="password" id="uPassword" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check mb-1">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" id="uActive" class="form-check-input" checked>
                                <label class="form-check-label small fw-bold" for="uActive">Akun Aktif</label>
                            </div>
                        </div>
                    </div>

                    <div class="border-top pt-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label small fw-bold m-0">
                                <i class="fa-solid fa-check-square text-primary me-1"></i> Hak Akses Menu &amp; Fitur (Checkbox)
                            </label>
                            <button type="button" id="btnResetRolePerms" class="btn btn-default btn-xs">
                                Muat Default Role
                            </button>
                        </div>
                        <div class="row g-2">
                            @foreach($availablePermissions as $permKey => $permLabel)
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input type="checkbox" name="permissions[]" value="{{ $permKey }}"
                                               id="perm_{{ str_replace('.', '_', $permKey) }}"
                                               class="form-check-input perm-checkbox">
                                        <label class="form-check-label small" for="perm_{{ str_replace('.', '_', $permKey) }}">
                                            {{ $permLabel }} <span class="text-muted font-mono-code">({{ $permKey }})</span>
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan User &amp; Hak Akses</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const defaultsByRole = @json($roleDefaultPermissions);
    const modalEl = document.getElementById('userModal');
    const formEl = document.getElementById('userForm');
    const methodInput = document.getElementById('userFormMethod');
    const titleEl = document.getElementById('userModalTitle');
    const roleSelect = document.getElementById('uRole');

    function setCheckedPermissions(list) {
        const set = new Set(list || []);
        document.querySelectorAll('.perm-checkbox').forEach(function (cb) {
            cb.checked = set.has(cb.value);
        });
    }

    document.getElementById('btnOpenCreateUser').addEventListener('click', function () {
        formEl.action = @json(route('admin.users.store'));
        methodInput.value = 'POST';
        titleEl.textContent = 'Tambah User Baru';
        document.getElementById('uName').value = '';
        document.getElementById('uEmail').value = '';
        roleSelect.value = 'admin_dept';
        document.getElementById('uDept').value = '';
        document.getElementById('uPos').value = '';
        document.getElementById('uPassword').value = '';
        document.getElementById('uPassword').required = true;
        document.getElementById('uPwdHint').textContent = '(wajib, min 6 karakter)';
        document.getElementById('uActive').checked = true;
        setCheckedPermissions(defaultsByRole['admin_dept']);
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });

    document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
        btn.addEventListener('click', function () {
            formEl.action = '/admin/users/' + this.dataset.id;
            methodInput.value = 'PUT';
            titleEl.textContent = 'Edit User & Hak Akses: ' + this.dataset.name;
            document.getElementById('uName').value = this.dataset.name || '';
            document.getElementById('uEmail').value = this.dataset.email || '';
            roleSelect.value = this.dataset.role || 'admin_dept';
            document.getElementById('uDept').value = this.dataset.dept || '';
            document.getElementById('uPos').value = this.dataset.position || '';
            document.getElementById('uPassword').value = '';
            document.getElementById('uPassword').required = false;
            document.getElementById('uPwdHint').textContent = '(kosongkan jika tidak ubah)';
            document.getElementById('uActive').checked = this.dataset.active === '1';
            setCheckedPermissions(JSON.parse(this.dataset.permissions || '[]'));
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });

    document.getElementById('btnResetRolePerms').addEventListener('click', function () {
        setCheckedPermissions(defaultsByRole[roleSelect.value] || []);
    });

    roleSelect.addEventListener('change', function () {
        if (methodInput.value === 'POST') {
            setCheckedPermissions(defaultsByRole[this.value] || []);
        }
    });
})();
</script>
@endpush
