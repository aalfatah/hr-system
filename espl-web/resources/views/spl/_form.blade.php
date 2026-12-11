@php
    $isEdit = isset($splRequest);
    $initialDate = old('overtime_date', $isEdit ? $splRequest->overtime_date->toDateString() : now('Asia/Jakarta')->toDateString());
    $initialDayType = old('day_type', $isEdit ? $splRequest->day_type->value : '');
    $initialShift = old('shift', $isEdit ? ($splRequest->shift ?? 'Non-Shift') : 'Non-Shift');
    $initialReason = old('reason', $isEdit ? $splRequest->reason : '');

    $shiftOptions = collect($employees ?? [])
        ->pluck('group_shift')
        ->merge(['Non-Shift', 'A', 'B', 'C'])
        ->push($initialShift)
        ->filter(fn ($v) => is_string($v) && trim($v) !== '')
        ->map(fn ($v) => trim($v))
        ->unique()
        ->sort()
        ->values();

    $initialOb1 = old('order_by_1_user_id', $isEdit ? $splRequest->order_by_1_user_id : auth()->id());
    $initialOb2 = old('order_by_2_user_id', $isEdit ? $splRequest->order_by_2_user_id : '');
    $initialAp1 = old('approved_by_1_user_id', $isEdit ? $splRequest->approved_by_1_user_id : '');
    $initialAp2 = old('approved_by_2_user_id', $isEdit ? $splRequest->approved_by_2_user_id : '');

    $initialRows = old('items');
    if ($initialRows === null && $isEdit) {
        $initialRows = $splRequest->items->map(fn ($item): array => [
            'employee_id' => $item->employee_id,
            'planned_start' => $item->planned_start,
            'planned_end' => $item->planned_end,
            'planned_break_min' => $item->planned_break_min,
            'is_no_break' => $item->is_no_break ? 1 : 0,
            'has_manual_break_override' => $item->has_manual_break_override ? 1 : 0,
            'notes' => $item->notes ?? '',
        ])->all();
    }
    if (empty($initialRows)) {
        $initialRows = [[
            'employee_id' => '',
            'planned_start' => '17:00',
            'planned_end' => '20:00',
            'planned_break_min' => 0,
            'is_no_break' => 0,
            'has_manual_break_override' => 0,
            'notes' => '',
        ]];
    }
@endphp

<form id="splForm" method="POST" action="{{ $formAction }}">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    <!-- Informasi Utama SPL -->
    <div class="espl-card p-3 mb-3">
        <div class="row g-3">
            <div class="col-12 col-md-3">
                <label for="overtime_date" class="form-label fw-bold small mb-1">Tanggal Lembur <span class="text-danger">*</span></label>
                <input type="date" id="overtime_date" name="overtime_date" value="{{ $initialDate }}"
                       class="form-control form-control-sm" required>
                <div id="holidayHint" class="form-text text-muted small"></div>
            </div>

            <div class="col-12 col-md-3">
                <label for="day_type" class="form-label fw-bold small mb-1">Tipe Hari</label>
                <select id="day_type" name="day_type" class="form-select form-select-sm">
                    <option value="">Otomatis (Kalender WIB + Libur)</option>
                    <option value="REGULAR" @selected($initialDayType === 'REGULAR')>REGULAR (Hari Kerja)</option>
                    <option value="HOLIDAY" @selected($initialDayType === 'HOLIDAY')>HOLIDAY (Akhir Pekan / Libur)</option>
                </select>
            </div>

            <div class="col-12 col-md-3">
                <label for="shift" class="form-label fw-bold small mb-1">Shift</label>
                <select id="shift" name="shift" class="form-select form-select-sm">
                    @foreach($shiftOptions as $shiftOpt)
                        <option value="{{ $shiftOpt }}" @selected($initialShift === $shiftOpt)>{{ $shiftOpt }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-3">
                <label for="department_id" class="form-label fw-bold small mb-1">Departemen</label>
                @if(!$isEdit && auth()->user()->isSuperAdmin() && isset($departments) && $departments->isNotEmpty())
                    <select id="department_id" name="department_id" class="form-select form-select-sm"
                            onchange="window.location.href='{{ route('spl.create') }}?department_id=' + encodeURIComponent(this.value)">
                        @foreach($departments as $deptOption)
                            <option value="{{ $deptOption->id }}" @selected((int) ($department?->id) === (int) $deptOption->id)>
                                {{ $deptOption->code }} — {{ $deptOption->name }}
                            </option>
                        @endforeach
                    </select>
                @else
                    <input type="hidden" name="department_id" value="{{ $department?->id }}">
                    <input type="text" class="form-control form-control-sm bg-light"
                           value="{{ $department?->code }} — {{ $department?->name }}" readonly>
                @endif
            </div>

            <div class="col-12">
                <label for="reason" class="form-label fw-bold small mb-1">Uraian Tugas Kerja Lembur <span class="text-danger">*</span></label>
                <textarea id="reason" name="reason" rows="2" class="form-control form-control-sm"
                          placeholder="Tuliskan pekerjaan yang dilakukan saat lembur..." required>{{ $initialReason }}</textarea>
            </div>
        </div>
    </div>

    <!-- Daftar Karyawan Lembur + Multi-Employee Picker + Bulk Jam -->
    <div class="espl-card p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <h6 class="m-0 fw-bold" style="font-size: 0.92rem;">
                    <i class="fa-solid fa-users text-primary me-1"></i> Daftar Karyawan
                </h6>
                <small class="text-muted">Gunakan tombol <strong>Pilih Karyawan</strong> untuk mencari berdasarkan NIK, nama, atau shift.</small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#employeePickerModal">
                    <i class="fa-solid fa-magnifying-glass-plus me-1"></i> Pilih Karyawan
                </button>
                <button type="button" id="btnAddRow" class="btn btn-default btn-sm">
                    <i class="fa-solid fa-plus me-1"></i> 1 Baris
                </button>
                <button type="button" id="btnPreviewCalc" class="btn btn-info btn-sm">
                    <i class="fa-solid fa-calculator me-1"></i> Preview Jam
                </button>
            </div>
        </div>

        <!-- Toolbar Bulk Jam (Terapkan ke Semua Baris) -->
        <div class="p-2 mb-2 rounded d-flex flex-wrap align-items-center gap-2" style="background: #eef2fa; border: 1px solid #dbe2ee;">
            <span class="small fw-bold" style="color: #1a4298;"><i class="fa-solid fa-clock me-1"></i> Set Masal Jam:</span>
            <input type="time" id="bulkStart" value="17:00" class="form-control form-control-sm font-mono-code" style="width: 110px;">
            <span class="small">s/d</span>
            <input type="time" id="bulkEnd" value="20:00" class="form-control form-control-sm font-mono-code" style="width: 110px;">
            <input type="number" id="bulkBreak" value="0" min="0" max="360" step="15" class="form-control form-control-sm" style="width: 85px;" title="Break (menit)">
            <span class="small text-muted">mnt</span>
            <button type="button" id="btnApplyBulkTime" class="btn btn-default btn-xs">
                <i class="fa-solid fa-check-double me-1"></i> Terapkan ke Semua Baris
            </button>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-stock mb-0" id="splItemsTable">
                <thead>
                    <tr>
                        <th style="width: 38px;" class="text-center">No</th>
                        <th style="min-width: 220px;">Karyawan</th>
                        <th style="width: 110px;">Mulai</th>
                        <th style="width: 110px;">Selesai</th>
                        <th style="width: 95px;">Break (m)</th>
                        <th style="width: 75px;" class="text-center">No Break</th>
                        <th style="min-width: 140px;">Catatan</th>
                        <th style="width: 95px;" class="text-center">Estimasi</th>
                        <th style="width: 50px;" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="splItemsBody">
                    @foreach($initialRows as $idx => $row)
                        <tr class="spl-item-row">
                            <td class="text-center row-number fw-bold">{{ $idx + 1 }}</td>
                            <td>
                                <select name="items[{{ $idx }}][employee_id]" class="form-select form-select-sm emp-select" required>
                                    <option value="">-- Pilih Karyawan --</option>
                                    @foreach($employees as $emp)
                                        <option value="{{ $emp->id }}" @selected((string) ($row['employee_id'] ?? '') === (string) $emp->id)>
                                            {{ $emp->employee_code }} — {{ $emp->full_name }} ({{ $emp->position }} / {{ $emp->group_shift }})
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input type="time" name="items[{{ $idx }}][planned_start]"
                                       value="{{ $row['planned_start'] ?? '17:00' }}"
                                       class="form-control form-control-sm font-mono-code start-input" required>
                            </td>
                            <td>
                                <input type="time" name="items[{{ $idx }}][planned_end]"
                                       value="{{ $row['planned_end'] ?? '20:00' }}"
                                       class="form-control form-control-sm font-mono-code end-input" required>
                            </td>
                            <td>
                                <input type="hidden" name="items[{{ $idx }}][has_manual_break_override]"
                                       value="{{ !empty($row['has_manual_break_override']) ? 1 : 0 }}" class="override-input">
                                <input type="number" min="0" max="360" step="15"
                                       name="items[{{ $idx }}][planned_break_min]"
                                       value="{{ $row['planned_break_min'] ?? 0 }}"
                                       class="form-control form-control-sm text-end break-input">
                            </td>
                            <td class="text-center">
                                <input type="hidden" name="items[{{ $idx }}][is_no_break]" value="0">
                                <input type="checkbox" name="items[{{ $idx }}][is_no_break]" value="1"
                                       class="form-check-input no-break-input"
                                       @checked(!empty($row['is_no_break']))>
                            </td>
                            <td>
                                <input type="text" name="items[{{ $idx }}][notes]"
                                       value="{{ $row['notes'] ?? '' }}"
                                       class="form-control form-control-sm" placeholder="Opsional">
                            </td>
                            <td class="text-center font-mono-code fw-bold row-estimate">-</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-danger btn-xs btn-remove-row" title="Hapus Baris">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div id="previewContainer" class="mb-3 d-none"></div>

    <input type="hidden" name="action" id="splActionInput" value="draft">

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="{{ route('spl.index') }}" class="btn btn-default btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i> Kembali
        </a>
        <div class="d-flex gap-2">
            <button type="button" id="btnSaveDraft" class="btn btn-default btn-sm">
                <i class="fa-solid fa-floppy-disk me-1"></i> Simpan Draft
            </button>
            <button type="button" id="btnOpenApprovalModal" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-paper-plane me-1"></i> Simpan &amp; Submit
            </button>
        </div>
    </div>

    <!-- Modal Pop-up Pemilihan Approval Sebelum Submit SPL -->
    <div class="modal fade" id="approvalSelectionModal" tabindex="-1" aria-labelledby="approvalSelectionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title m-0 fs-6" id="approvalSelectionModalLabel">
                        <i class="fa-solid fa-signature me-2"></i>Pilih Pejabat Approval Sebelum Submit SPL
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div id="approvalModalAlert" class="alert alert-danger py-2 small d-none mb-3"></div>
                    <p class="small text-muted mb-3">
                        Pilih pejabat approval departemen <strong>{{ $department?->name }}</strong>. Kolom Opsional (Level 2) yang tidak dipilih otomatis disembunyikan saat cetak PDF.
                    </p>
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-bold mb-1">Diperintahkan Oleh 1 <span class="text-danger">*</span></label>
                            <select name="order_by_1_user_id" id="modalOrderBy1" class="form-select form-select-sm">
                                <option value="">-- Pilih Approval --</option>
                                @foreach($approverCandidates ?? [] as $cand)
                                    <option value="{{ $cand->id }}" @selected((string) $initialOb1 === (string) $cand->id)>
                                        {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-bold mb-1">Diperintahkan Oleh 2 <span class="text-muted">(Opsional)</span></label>
                            <select name="order_by_2_user_id" id="modalOrderBy2" class="form-select form-select-sm">
                                <option value="">-- Pilih Approval --</option>
                                @foreach($approverCandidates ?? [] as $cand)
                                    <option value="{{ $cand->id }}" @selected((string) $initialOb2 === (string) $cand->id)>
                                        {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-bold mb-1">Disetujui Oleh 1 (Manajer) <span class="text-danger">*</span></label>
                            <select name="approved_by_1_user_id" id="modalApprovedBy1" class="form-select form-select-sm">
                                <option value="">-- Pilih Approval --</option>
                                @foreach($approverCandidates ?? [] as $cand)
                                    <option value="{{ $cand->id }}" @selected((string) $initialAp1 === (string) $cand->id)>
                                        {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-bold mb-1">Disetujui Oleh 2 <span class="text-muted">(Opsional)</span></label>
                            <select name="approved_by_2_user_id" id="modalApprovedBy2" class="form-select form-select-sm">
                                <option value="">-- Pilih Approval --</option>
                                @foreach($approverCandidates ?? [] as $cand)
                                    <option value="{{ $cand->id }}" @selected((string) $initialAp2 === (string) $cand->id)>
                                        {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="button" id="btnConfirmSubmitSpl" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-paper-plane me-1"></i> Konfirmasi &amp; Submit SPL
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Modal Searchable Multi-Employee Picker (User Friendly untuk ratusan karyawan) -->
<div class="modal fade" id="employeePickerModal" tabindex="-1" aria-labelledby="employeePickerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary">
                <h5 class="modal-title m-0" id="employeePickerModalLabel">
                    <i class="fa-solid fa-users me-2"></i>Pilih Karyawan Lembur ({{ $department?->code }})
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-sm-8">
                        <input type="text" id="pickerSearch" class="form-control form-control-sm"
                               placeholder="Cari NIK, Nama Karyawan, atau Jabatan...">
                    </div>
                    <div class="col-sm-4">
                        <select id="pickerShiftFilter" class="form-select form-select-sm">
                            <option value="">Semua Shift</option>
                            @foreach($employees->pluck('group_shift')->unique()->sort() as $sh)
                                <option value="{{ $sh }}">Shift: {{ $sh }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="table-responsive" style="max-height: 340px;">
                    <table class="table table-sm table-hover table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 36px;" class="text-center">
                                    <input type="checkbox" id="pickerCheckAll" class="form-check-input">
                                </th>
                                <th>NIK</th>
                                <th>Nama Karyawan</th>
                                <th>Jabatan</th>
                                <th>Shift</th>
                            </tr>
                        </thead>
                        <tbody id="pickerTableBody">
                            @foreach($employees as $emp)
                                <tr class="picker-emp-row"
                                    data-search="{{ strtolower($emp->employee_code . ' ' . $emp->full_name . ' ' . $emp->position) }}"
                                    data-shift="{{ $emp->group_shift }}">
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input picker-emp-check" value="{{ $emp->id }}">
                                    </td>
                                    <td class="font-mono-code">{{ $emp->employee_code }}</td>
                                    <td class="fw-bold">{{ $emp->full_name }}</td>
                                    <td>{{ $emp->position }}</td>
                                    <td><span class="badge badge-secondary">{{ $emp->group_shift }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <span class="small text-muted" id="pickerSelectedCount">0 karyawan dipilih</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" id="btnApplyPickedEmployees" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-check me-1"></i> Tambahkan ke Form SPL
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const holidays = @json($holidays ?? []);
    const previewUrl = @json(route('spl.preview'));
    const excludeSplId = @json($isEdit ? $splRequest->id : null);
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    const tbody = document.getElementById('splItemsBody');
    const dateInput = document.getElementById('overtime_date');
    const dayTypeSelect = document.getElementById('day_type');
    const holidayHint = document.getElementById('holidayHint');
    const previewContainer = document.getElementById('previewContainer');

    function updateHolidayHint() {
        const val = dateInput.value;
        if (!val) {
            holidayHint.textContent = '';
            return;
        }
        const parts = val.split('-').map(Number);
        const dt = new Date(parts[0], parts[1] - 1, parts[2]);
        const day = dt.getDay();
        if (holidays.includes(val)) {
            holidayHint.innerHTML = '<span class="text-danger fw-bold">Hari Libur Terdaftar (Auto-HOLIDAY)</span>';
        } else if (day === 0 || day === 6) {
            holidayHint.innerHTML = '<span class="text-danger fw-bold">Akhir Pekan (Auto-HOLIDAY)</span>';
        } else {
            holidayHint.textContent = 'Hari Kerja Normal (REGULAR)';
        }
    }

    function reindexRows() {
        const rows = tbody.querySelectorAll('.spl-item-row');
        rows.forEach(function (tr, i) {
            tr.querySelector('.row-number').textContent = String(i + 1);
            tr.querySelectorAll('[name]').forEach(function (el) {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']');
            });
        });
    }

    function addEmptyRow(employeeId) {
        const rows = tbody.querySelectorAll('.spl-item-row');
        if (rows.length >= 16) return false;
        const clone = rows[0].cloneNode(true);
        clone.querySelector('.emp-select').value = employeeId ? String(employeeId) : '';
        clone.querySelector('.start-input').value = document.getElementById('bulkStart').value || '17:00';
        clone.querySelector('.end-input').value = document.getElementById('bulkEnd').value || '20:00';
        clone.querySelector('.break-input').value = document.getElementById('bulkBreak').value || '0';
        clone.querySelector('.override-input').value = '0';
        clone.querySelector('.no-break-input').checked = false;
        clone.querySelector('.row-estimate').textContent = '-';
        clone.querySelectorAll('input[type="text"]').forEach(function (inp) { inp.value = ''; });
        tbody.appendChild(clone);
        reindexRows();
        return true;
    }

    tbody.addEventListener('change', function (e) {
        if (e.target.classList.contains('break-input')) {
            const tr = e.target.closest('tr');
            const ov = tr.querySelector('.override-input');
            if (ov) ov.value = '1';
        }
    });

    tbody.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-remove-row');
        if (!btn) return;
        const rows = tbody.querySelectorAll('.spl-item-row');
        if (rows.length <= 1) {
            window.showEsplErrorPopup('Minimal harus terdapat 1 karyawan pada dokumen SPL.', []);
            return;
        }
        btn.closest('tr').remove();
        reindexRows();
    });

    document.getElementById('btnAddRow').addEventListener('click', function () {
        if (!addEmptyRow(null)) {
            window.showEsplErrorPopup('Maksimal 16 karyawan per lembar SPL fisik A4.', []);
        }
    });

    document.getElementById('btnApplyBulkTime').addEventListener('click', function () {
        const s = document.getElementById('bulkStart').value;
        const f = document.getElementById('bulkEnd').value;
        const b = document.getElementById('bulkBreak').value || '0';
        tbody.querySelectorAll('.spl-item-row').forEach(function (tr) {
            if (s) tr.querySelector('.start-input').value = s;
            if (f) tr.querySelector('.end-input').value = f;
            tr.querySelector('.break-input').value = b;
            tr.querySelector('.override-input').value = '1';
        });
    });

    // Multi-Employee Picker Logic
    const pickerSearch = document.getElementById('pickerSearch');
    const pickerShift = document.getElementById('pickerShiftFilter');
    const pickerCheckAll = document.getElementById('pickerCheckAll');
    const pickerCount = document.getElementById('pickerSelectedCount');

    function filterPickerRows() {
        const q = (pickerSearch.value || '').toLowerCase().trim();
        const sh = pickerShift.value || '';
        document.querySelectorAll('.picker-emp-row').forEach(function (tr) {
            const matchQ = !q || tr.dataset.search.includes(q);
            const matchS = !sh || tr.dataset.shift === sh;
            tr.classList.toggle('d-none', !(matchQ && matchS));
        });
    }

    function updatePickerCount() {
        const checked = document.querySelectorAll('.picker-emp-check:checked').length;
        pickerCount.textContent = checked + ' karyawan dipilih';
    }

    pickerSearch.addEventListener('input', filterPickerRows);
    pickerShift.addEventListener('change', filterPickerRows);
    pickerCheckAll.addEventListener('change', function () {
        const checked = this.checked;
        document.querySelectorAll('.picker-emp-row:not(.d-none) .picker-emp-check').forEach(function (cb) {
            cb.checked = checked;
        });
        updatePickerCount();
    });
    document.getElementById('pickerTableBody').addEventListener('change', updatePickerCount);

    document.getElementById('btnApplyPickedEmployees').addEventListener('click', function () {
        const selected = Array.from(document.querySelectorAll('.picker-emp-check:checked')).map(cb => cb.value);
        if (selected.length === 0) return;

        const existingIds = new Set(
            Array.from(tbody.querySelectorAll('.emp-select')).map(sel => sel.value).filter(Boolean)
        );

        selected.forEach(function (empId) {
            if (existingIds.has(String(empId))) return;

            const emptyRow = Array.from(tbody.querySelectorAll('.spl-item-row'))
                .find(tr => !tr.querySelector('.emp-select').value);

            if (emptyRow) {
                emptyRow.querySelector('.emp-select').value = String(empId);
                existingIds.add(String(empId));
            } else if (addEmptyRow(empId)) {
                existingIds.add(String(empId));
            }
        });

        document.querySelectorAll('.picker-emp-check').forEach(cb => { cb.checked = false; });
        pickerCheckAll.checked = false;
        updatePickerCount();
        bootstrap.Modal.getInstance(document.getElementById('employeePickerModal')).hide();
    });

    // Live Rust Preview
    const escapeHtml = function (str) {
        const div = document.createElement('div');
        div.textContent = String(str ?? '');
        return div.innerHTML;
    };

    async function runPreview() {
        const rows = tbody.querySelectorAll('.spl-item-row');
        const items = [];
        for (const tr of rows) {
            const empId = tr.querySelector('.emp-select').value;
            if (!empId) {
                window.showEsplErrorPopup('Pilih karyawan pada seluruh baris sebelum preview kalkulasi.', []);
                return;
            }
            items.push({
                employee_id: Number(empId),
                start_time: tr.querySelector('.start-input').value,
                finish_time: tr.querySelector('.end-input').value,
                break_min: parseInt(tr.querySelector('.break-input').value || '0', 10),
                is_no_break: tr.querySelector('.no-break-input').checked,
                has_manual_break_override: tr.querySelector('.override-input').value === '1'
            });
        }

        const btn = document.getElementById('btnPreviewCalc');
        btn.classList.add('button-loading');
        btn.disabled = true;

        try {
            const res = await fetch(previewUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    exclude_spl_id: excludeSplId,
                    overtime_date: dateInput.value,
                    day_type: dayTypeSelect.value || null,
                    items: items
                })
            });

            const json = await res.json();
            if (!res.ok || !json.valid) {
                window.showEsplErrorPopup(json.message || 'Validasi gagal.', json.errors || []);
                return;
            }

            const data = json.data || {};
            const calcItems = data.items || [];
            const tableRows = tbody.querySelectorAll('.spl-item-row');

            let html = '<div class="espl-card p-3 border-success"><div class="fw-bold mb-2 text-success">' +
                '<i class="fa-solid fa-check-circle me-1"></i> Pratinjau Kalkulasi (' + escapeHtml(data.timezone || 'Asia/Jakarta') + ')</div>' +
                '<div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead><tr class="table-light">' +
                '<th>ID Emp</th><th>Kategori</th><th>Gross</th><th>Break</th><th>Net Aktual</th><th>Total Index</th><th>Status</th>' +
                '</tr></thead><tbody>';

            let hasWarningPopup = false;
            let warningMsg = '';

            calcItems.forEach(function (ci, i) {
                if (tableRows[i]) {
                    tableRows[i].querySelector('.row-estimate').textContent = ci.valid ? (ci.actual_hours + ' jam') : 'ERR';
                }
                if (!ci.valid) {
                    hasWarningPopup = true;
                    warningMsg = ci.message || 'Kesalahan pada baris ' + (i + 1);
                    html += '<tr class="table-danger"><td colspan="7">' + escapeHtml(warningMsg) + '</td></tr>';
                } else {
                    const blocked = ci.submission_blocked ? '<span class="badge badge-danger">Kuota > 40j</span>' : '<span class="badge badge-success">OK</span>';
                    if (ci.submission_blocked && ci.warnings && ci.warnings.length) {
                        hasWarningPopup = true;
                        warningMsg = ci.warnings[0].message;
                    }
                    html += '<tr><td class="text-center font-mono-code">' + escapeHtml(ci.employee_id || '-') + '</td>' +
                        '<td class="text-center">' + escapeHtml(ci.overtime_category) + '</td>' +
                        '<td class="text-center font-mono-code">' + escapeHtml(ci.gross_hours) + 'j</td>' +
                        '<td class="text-center font-mono-code">' + escapeHtml(ci.break_hours) + 'j</td>' +
                        '<td class="text-center font-mono-code fw-bold">' + escapeHtml(ci.actual_hours) + 'j</td>' +
                        '<td class="text-center font-mono-code">' + escapeHtml(ci.total_index) + '</td>' +
                        '<td class="text-center">' + blocked + '</td></tr>';
                }
            });

            html += '</tbody></table></div></div>';
            previewContainer.innerHTML = html;
            previewContainer.classList.remove('d-none');

            if (hasWarningPopup) {
                window.showEsplErrorPopup(warningMsg, []);
            }
        } catch (err) {
            window.showEsplErrorPopup('Gagal menghubungi server untuk pratinjau kalkulasi.', []);
        } finally {
            btn.classList.remove('button-loading');
            btn.disabled = false;
        }
    }

    document.getElementById('btnPreviewCalc').addEventListener('click', runPreview);
    dateInput.addEventListener('change', updateHolidayHint);
    updateHolidayHint();

    const splFormEl = document.getElementById('splForm');
    const actionInput = document.getElementById('splActionInput');
    const approvalModalEl = document.getElementById('approvalSelectionModal');
    const approvalAlert = document.getElementById('approvalModalAlert');

    document.getElementById('btnSaveDraft').addEventListener('click', function () {
        if (!splFormEl.reportValidity()) return;
        actionInput.value = 'draft';
        splFormEl.submit();
    });

    document.getElementById('btnOpenApprovalModal').addEventListener('click', function () {
        if (!splFormEl.reportValidity()) return;
        if (approvalAlert) {
            approvalAlert.classList.add('d-none');
            approvalAlert.textContent = '';
        }
        bootstrap.Modal.getOrCreateInstance(approvalModalEl).show();
    });

    document.getElementById('btnConfirmSubmitSpl').addEventListener('click', function () {
        const ob1 = document.getElementById('modalOrderBy1')?.value || '';
        const ap1 = document.getElementById('modalApprovedBy1')?.value || '';

        if (!ob1 || !ap1) {
            approvalAlert.textContent = 'Harap pilih pejabat "Diperintahkan Oleh 1" dan "Disetujui Oleh 1 (Manajer)" sebelum submit SPL.';
            approvalAlert.classList.remove('d-none');
            return;
        }

        actionInput.value = 'submit';
        splFormEl.submit();
    });
})();
</script>
@endpush
