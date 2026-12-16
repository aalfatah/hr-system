@extends('layouts.app')

@section('title', "Detail SPL {$splRequest->spl_number} — Sistem e-SPL")

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2 class="m-0 font-mono-code" style="font-size: 1.55rem;">{{ $splRequest->spl_number }}</h2>
                <span class="badge {{ $splRequest->status->badgeClass() }} badge-sm">{{ $splRequest->status->label() }}</span>
            </div>
            <div class="text-muted small mt-1">
                Departemen: <strong>{{ $splRequest->department?->code }} — {{ $splRequest->department?->name }}</strong>
                &bull; Dibuat oleh: <strong>{{ $splRequest->creator?->name ?? '-' }}</strong>
            </div>
        </div>

        <!-- Tombol Aksi Sesuai Role & Status -->
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('spl.print', $splRequest) }}" target="_blank" class="btn btn-default btn-sm">
                <i class="fa-solid fa-print me-1"></i> Cetak PDF
            </a>

            @can('update', $splRequest)
                <a href="{{ route('spl.edit', $splRequest) }}" class="btn btn-warning btn-sm">
                    <i class="fa-solid fa-pen-to-square me-1"></i> Edit / Revisi
                </a>
            @endcan

            @can('submit', $splRequest)
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#submitApprovalModal">
                    <i class="fa-solid fa-paper-plane me-1"></i> Submit
                </button>
            @endcan

            @can('approve', $splRequest)
                <form method="POST" action="{{ route('spl.approve', $splRequest) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fa-solid fa-check me-1"></i> Approve
                    </button>
                </form>
            @endcan

            @can('reject', $splRequest)
                <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectSplModal">
                    <i class="fa-solid fa-xmark me-1"></i> Reject
                </button>
            @endcan

            @can('verify', $splRequest)
                <a href="{{ route('hr.verification.show', $splRequest) }}" class="btn btn-success btn-sm">
                    <i class="fa-solid fa-user-check me-1"></i> Verifikasi HR
                </a>
            @endcan

            @can('delete', $splRequest)
                <form method="POST" action="{{ route('spl.destroy', $splRequest) }}" class="m-0"
                      onsubmit="return confirm('Yakin ingin menghapus SPL ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="fa-solid fa-trash me-1"></i> Hapus
                    </button>
                </form>
            @endcan
        </div>
    </div>

    @if($splRequest->isImmutable())
        <div class="alert alert-info d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <i class="fa-solid fa-lock me-2"></i>
                <strong>Dokumen Terkunci (Immutable):</strong> SPL telah diverifikasi HR oleh
                <strong>{{ $splRequest->hrVerifier?->name ?? '-' }}</strong>
                pada {{ optional($splRequest->hr_verified_at)->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB.
            </div>
            @if($splRequest->digital_signature_token)
                <a href="{{ route('spl.verify-signature', ['token' => $splRequest->digital_signature_token]) }}"
                   target="_blank" class="btn btn-info btn-xs text-white">
                    <i class="fa-solid fa-qrcode me-1"></i> Cek Tanda Tangan Digital
                </a>
            @endif
        </div>
    @endif

    @if($splRequest->status->value === 'REJECTED' && $splRequest->rejection_note)
        <div class="alert alert-danger mb-3">
            <strong><i class="fa-solid fa-triangle-exclamation me-1"></i> Ditolak Manajer ({{ $splRequest->rejector?->name ?? '-' }}):</strong>
            {{ $splRequest->rejection_note }}
        </div>
    @endif

    <div class="row g-3">
        <!-- Metadata & Detail Karyawan -->
        <div class="col-12 col-xl-8">
            <div class="espl-card p-3 mb-3">
                <div class="row g-2 small">
                    <div class="col-sm-4">
                        <span class="text-muted">Tanggal Lembur:</span><br>
                        <strong class="font-mono-code">{{ $splRequest->overtime_date->format('Y-m-d') }}</strong>
                    </div>
                    <div class="col-sm-4">
                        <span class="text-muted">Tipe Hari / Shift:</span><br>
                        <span class="badge {{ $splRequest->day_type->value === 'HOLIDAY' ? 'badge-danger' : 'badge-secondary' }}">{{ $splRequest->day_type->value }}</span>
                        <span class="ms-1 fw-bold">{{ $splRequest->shift ?: 'Non-Shift' }}</span>
                    </div>
                    <div class="col-sm-4">
                        <span class="text-muted">Manajer Penyetuju:</span><br>
                        <strong>{{ $splRequest->managerApprover?->name ?? '-' }}</strong>
                    </div>
                    <div class="col-12 mt-2 pt-2 border-top">
                        <span class="text-muted">Uraian Tugas Kerja Lembur:</span>
                        <div class="fw-bold mt-1">{{ $splRequest->reason }}</div>
                    </div>
                </div>
            </div>

            <!-- Alur Approval Berurutan -->
            <div class="espl-card p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="m-0 fw-bold" style="font-size: 0.92rem;">
                        <i class="fa-solid fa-list-check text-primary me-1"></i> Alur Approval
                    </h6>
                    @if($splRequest->status->value === 'SUBMITTED')
                        @php $awaitedUser = $splRequest->expectedApproverUser(); @endphp
                        <span class="badge bg-warning-subtle text-muted border border-warning-subtle" style="font-size: 0.74rem;">
                            Menunggu: {{ $splRequest->currentApprovalStageLabel() }}
                            @if($awaitedUser) — {{ $awaitedUser->name }} @endif
                        </span>
                    @endif
                </div>
                <div class="row g-2 small">
                    @php
                        $stages = [
                            [
                                'label' => 'Diperintahkan Oleh 1',
                                'name' => $splRequest->order_by_1_name ?: ($splRequest->creator?->name ?? '-'),
                                'pos' => $splRequest->order_by_1_pos ?: ($splRequest->creator?->position ?? ''),
                                'at' => $splRequest->order_by_1_at,
                                'active' => $splRequest->status->value === 'SUBMITTED' && $splRequest->current_approval_step === 'ORDER_BY_1',
                            ],
                        ];
                        if (! empty($splRequest->order_by_2_name)) {
                            $stages[] = [
                                'label' => 'Diperintahkan Oleh 2',
                                'name' => $splRequest->order_by_2_name,
                                'pos' => $splRequest->order_by_2_pos ?? '',
                                'at' => $splRequest->order_by_2_at,
                                'active' => $splRequest->status->value === 'SUBMITTED' && $splRequest->current_approval_step === 'ORDER_BY_2',
                            ];
                        }
                        if (! empty($splRequest->approved_by_1_name) || $splRequest->approved_by_1_at) {
                            $stages[] = [
                                'label' => 'Disetujui Oleh 1',
                                'name' => $splRequest->approved_by_1_name ?: ($splRequest->managerApprover?->name ?? '-'),
                                'pos' => $splRequest->approved_by_1_pos ?: ($splRequest->managerApprover?->position ?? ''),
                                'at' => $splRequest->approved_by_1_at,
                                'active' => $splRequest->status->value === 'SUBMITTED' && ($splRequest->current_approval_step === 'APPROVED_BY_1' || empty($splRequest->current_approval_step)),
                            ];
                        }
                        if (! empty($splRequest->approved_by_2_name)) {
                            $stages[] = [
                                'label' => 'Disetujui Oleh 2',
                                'name' => $splRequest->approved_by_2_name,
                                'pos' => $splRequest->approved_by_2_pos ?? '',
                                'at' => $splRequest->approved_by_2_at,
                                'active' => $splRequest->status->value === 'SUBMITTED' && $splRequest->current_approval_step === 'APPROVED_BY_2',
                            ];
                        }
                        $stages[] = [
                            'label' => 'Diketahui HR',
                            'name' => $splRequest->hrVerifier?->name ?? 'Verifikator HR',
                            'pos' => 'Departemen HR',
                            'at' => $splRequest->hr_verified_at,
                            'active' => $splRequest->status->value === 'APPROVED_MANAGER',
                        ];
                    @endphp
                    @foreach($stages as $st)
                        <div class="col-6 col-md">
                            <div class="p-2 border rounded h-100 {{ $st['active'] ? 'border-warning bg-warning-subtle' : ($st['at'] ? 'border-success-subtle bg-light' : 'bg-white') }}">
                                <div class="text-muted" style="font-size: 0.7rem;">{{ $st['label'] }}</div>
                                <div class="fw-bold text-dark">{{ $st['name'] }}</div>
                                @if(!empty($st['pos']))
                                    <div class="text-muted" style="font-size: 0.7rem;">{{ $st['pos'] }}</div>
                                @endif
                                <div class="mt-1">
                                    @if($st['at'])
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">
                                            Selesai &bull; {{ $st['at']->timezone('Asia/Jakarta')->format('d/m H:i') }}
                                        </span>
                                    @elseif($st['active'])
                                        <span class="badge bg-warning text-dark" style="font-size: 0.68rem;">Giliran Saat Ini</span>
                                    @else
                                        <span class="badge bg-light text-muted border" style="font-size: 0.68rem;">Menunggu</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="espl-card p-3">
                <h5 class="mb-3" style="font-size: 1rem;">Rincian Jam Lembur Karyawan ({{ $splRequest->items->count() }} orang)</h5>
                <div class="table-responsive">
                    <table class="table table-bordered table-stock mb-0">
                        <thead>
                            <tr>
                                <th>NIK</th>
                                <th>Nama Karyawan</th>
                                <th>Jabatan</th>
                                <th>Rencana</th>
                                <th>Jam Rencana</th>
                                <th>Realisasi</th>
                                <th>Jam Aktual</th>
                                @if(auth()->user()->isHrVerifier())
                                    <th>Skema</th>
                                    <th>Total Index</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($splRequest->items as $item)
                                @php $meta = $item->calculation_meta_json ?? []; @endphp
                                <tr>
                                    <td class="text-center font-mono-code">{{ $item->employee?->employee_code }}</td>
                                    <td class="fw-bold">{{ $item->employee?->full_name }}</td>
                                    <td>{{ $item->employee?->position }}</td>
                                    <td class="text-center font-mono-code">
                                        {{ $item->planned_start }} - {{ $item->planned_end }}
                                        <div class="text-muted" style="font-size: 0.72rem;">Break: {{ $item->planned_break_min }}m</div>
                                    </td>
                                    <td class="text-center font-mono-code fw-bold">{{ number_format((float) $item->planned_hours, 1) }} j</td>
                                    <td class="text-center font-mono-code">
                                        @if($item->actual_start)
                                            {{ $item->actual_start }} - {{ $item->actual_end }}
                                            <div class="text-muted" style="font-size: 0.72rem;">Break: {{ $item->actual_break_min ?? 0 }}m</div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center font-mono-code fw-bold text-success">
                                        {{ $item->actual_hours !== null ? number_format((float) $item->actual_hours, 1) . ' j' : '-' }}
                                    </td>
                                    @if(auth()->user()->isHrVerifier())
                                        <td class="text-center">
                                            <span class="badge badge-navy">{{ $item->employee?->overtime_scheme->value }}</span>
                                        </td>
                                        <td class="text-center font-mono-code fw-bold">
                                            {{ $meta['total_index'] ?? '0.00' }}
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Riwayat Audit Log -->
        <div class="col-12 col-xl-4">
            <div class="espl-card p-3 h-100">
                <h5 class="mb-3" style="font-size: 1rem;">
                    <i class="fa-solid fa-clipboard-list text-danger me-1"></i> Riwayat Audit Log
                </h5>

                @forelse($splRequest->approvalLogs as $log)
                    <div class="espl-audit-item">
                        <div class="espl-audit-dot"></div>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                            <span class="badge {{ $log->to_status->badgeClass() }}">{{ $log->to_status->value }}</span>
                            <small class="text-muted font-mono-code" style="font-size: 0.74rem;">
                                {{ $log->acted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                            </small>
                        </div>
                        <div class="fw-bold small mt-1">
                            {{ $log->actor?->name ?? 'System' }}
                            <span class="text-muted fw-normal">({{ $log->actor?->role->value ?? '-' }})</span>
                        </div>
                        @if($log->notes)
                            <div class="small text-dark mt-1">{{ $log->notes }}</div>
                        @endif
                        @if($log->ip_address)
                            <div class="text-muted font-mono-code" style="font-size: 0.7rem;">IP: {{ $log->ip_address }}</div>
                        @endif
                    </div>
                @empty
                    <div class="text-muted small">Belum ada catatan aktivitas.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Modal Pilih Approval Line Sebelum Submit dari Halaman Detail Draft -->
    @can('submit', $splRequest)
        @php
            $showOb1 = old('order_by_1_user_id', $splRequest->order_by_1_user_id ?: auth()->id());
            $showOb2 = old('order_by_2_user_id', $splRequest->order_by_2_user_id);
            $showAp1 = old('approved_by_1_user_id', $splRequest->approved_by_1_user_id);
            $showAp2 = old('approved_by_2_user_id', $splRequest->approved_by_2_user_id);
        @endphp
        <div class="modal fade" id="submitApprovalModal" tabindex="-1" aria-labelledby="submitApprovalModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <form method="POST" action="{{ route('spl.submit', $splRequest) }}" id="submitApprovalForm" class="modal-content">
                    @csrf
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title text-white m-0 fs-6" id="submitApprovalModalLabel">
                            <i class="fa-solid fa-signature me-2"></i>Pilih Approval Sebelum Submit SPL
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div id="submitApprovalAlert" class="alert alert-danger py-2 small d-none mb-3"></div>
                        <p class="small text-muted mb-3">
                            Pilih approval departemen <strong>{{ $splRequest->department?->name }}</strong> untuk SPL <strong>{{ $splRequest->spl_number }}</strong>. Kolom Opsional (Level 2) yang tidak dipilih otomatis disembunyikan saat cetak PDF.
                        </p>
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-bold mb-1">Diperintahkan Oleh 1 <span class="text-danger">*</span></label>
                                <select name="order_by_1_user_id" id="showModalOrderBy1" class="form-select form-select-sm" required>
                                    <option value="">-- Pilih Approval --</option>
                                    @foreach($approverCandidates ?? [] as $cand)
                                        <option value="{{ $cand->id }}" @selected((string) $showOb1 === (string) $cand->id)>
                                            {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-bold mb-1">Diperintahkan Oleh 2 <span class="text-muted">(Opsional)</span></label>
                                <select name="order_by_2_user_id" id="showModalOrderBy2" class="form-select form-select-sm">
                                    <option value="">-- Pilih Approval --</option>
                                    @foreach($approverCandidates ?? [] as $cand)
                                        <option value="{{ $cand->id }}" @selected((string) $showOb2 === (string) $cand->id)>
                                            {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-bold mb-1">Disetujui Oleh 1 (Manajer) <span class="text-danger">*</span></label>
                                <select name="approved_by_1_user_id" id="showModalApprovedBy1" class="form-select form-select-sm" required>
                                    <option value="">-- Pilih Approval --</option>
                                    @foreach($approverCandidates ?? [] as $cand)
                                        <option value="{{ $cand->id }}" @selected((string) $showAp1 === (string) $cand->id)>
                                            {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-bold mb-1">Disetujui Oleh 2 <span class="text-muted">(Opsional)</span></label>
                                <select name="approved_by_2_user_id" id="showModalApprovedBy2" class="form-select form-select-sm">
                                    <option value="">-- Pilih Approval --</option>
                                    @foreach($approverCandidates ?? [] as $cand)
                                        <option value="{{ $cand->id }}" @selected((string) $showAp2 === (string) $cand->id)>
                                            {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-paper-plane me-1"></i> Konfirmasi &amp; Submit SPL
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    <!-- Modal Reject Manajer (Wajib Catatan) -->
    @can('reject', $splRequest)
        <div class="modal fade" id="rejectSplModal" tabindex="-1" aria-labelledby="rejectSplModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('spl.reject', $splRequest) }}" class="modal-content">
                    @csrf
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title text-white m-0" id="rejectSplModalLabel">Tolak SPL {{ $splRequest->spl_number }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <label for="rejectNotes" class="form-label fw-bold small">Alasan Penolakan <span class="text-danger">*</span></label>
                        <textarea id="rejectNotes" name="notes" rows="3" class="form-control"
                                  placeholder="Jelaskan bagian yang perlu direvisi oleh Admin Departemen..." required minlength="3"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger btn-sm">Konfirmasi Reject</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('submitApprovalForm');
    if (!form) return;

    form.addEventListener('submit', function (e) {
        const ob1 = document.getElementById('showModalOrderBy1')?.value || '';
        const ap1 = document.getElementById('showModalApprovedBy1')?.value || '';
        const alertBox = document.getElementById('submitApprovalAlert');

        if (!ob1 || !ap1) {
            e.preventDefault();
            if (alertBox) {
                alertBox.textContent = 'Harap pilih "Diperintahkan Oleh 1" dan "Disetujui Oleh 1 (Manajer)" sebelum submit SPL.';
                alertBox.classList.remove('d-none');
            }
        }
    });
})();
</script>
@endpush
