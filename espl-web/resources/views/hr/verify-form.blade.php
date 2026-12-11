@extends('layouts.app')

@section('title', "Verifikasi HR {$splRequest->spl_number} — Sistem e-SPL")

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.5rem;">
                Verifikasi HR &amp; Input Realisasi — <span class="font-mono-code">{{ $splRequest->spl_number }}</span>
            </h2>
            <div class="text-muted small">
                Departemen: <strong>{{ $splRequest->department?->name }}</strong>
                &bull; Tanggal: <strong class="font-mono-code">{{ $splRequest->overtime_date->format('Y-m-d') }}</strong>
                &bull; Disetujui Manajer: <strong>{{ $splRequest->managerApprover?->name ?? '-' }}</strong>
            </div>
        </div>

        <button type="button" id="btnPreviewVerify" class="btn btn-info btn-sm text-white">
            <i class="fa-solid fa-calculator me-1"></i> Hitung Pratinjau Aktual (Rust)
        </button>
    </div>

    <form method="POST" action="{{ route('spl.verify', $splRequest) }}" id="verifyHrForm">
        @csrf

        <div class="espl-card p-3 mb-3">
            <div class="table-responsive">
                <table class="table table-bordered table-stock mb-0" id="verifyItemsTable">
                    <thead>
                        <tr>
                            <th>NIK</th>
                            <th>Nama Karyawan</th>
                            <th>Skema</th>
                            <th>Rencana</th>
                            <th>Mulai Aktual</th>
                            <th>Selesai Aktual</th>
                            <th>Break (Menit)</th>
                            <th>No Break</th>
                            <th>Jam Aktual</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($splRequest->items as $idx => $item)
                            <tr class="verify-row" data-employee-id="{{ $item->employee_id }}">
                                <td class="text-center font-mono-code">{{ $item->employee?->employee_code }}</td>
                                <td class="fw-bold">{{ $item->employee?->full_name }}</td>
                                <td class="text-center">
                                    <span class="badge badge-navy">{{ $item->employee?->overtime_scheme->value }}</span>
                                </td>
                                <td class="text-center font-mono-code small">
                                    {{ $item->planned_start }} - {{ $item->planned_end }}
                                    <div>({{ number_format((float) $item->planned_hours, 1) }} j)</div>
                                </td>
                                <td>
                                    <input type="hidden" name="items[{{ $idx }}][spl_item_id]" value="{{ $item->id }}">
                                    <input type="time" name="items[{{ $idx }}][actual_start]"
                                           value="{{ old("items.{$idx}.actual_start", $item->actual_start ?? $item->planned_start) }}"
                                           class="form-control form-control-sm font-mono-code start-input" required>
                                </td>
                                <td>
                                    <input type="time" name="items[{{ $idx }}][actual_end]"
                                           value="{{ old("items.{$idx}.actual_end", $item->actual_end ?? $item->planned_end) }}"
                                           class="form-control form-control-sm font-mono-code end-input" required>
                                </td>
                                <td>
                                    <input type="hidden" name="items[{{ $idx }}][has_manual_break_override]"
                                           value="{{ old("items.{$idx}.has_manual_break_override", $item->has_manual_break_override ? 1 : 0) }}"
                                           class="override-input">
                                    <input type="number" min="0" max="360" step="15"
                                           name="items[{{ $idx }}][actual_break_min]"
                                           value="{{ old("items.{$idx}.actual_break_min", $item->actual_break_min ?? $item->planned_break_min) }}"
                                           class="form-control form-control-sm text-end break-input">
                                </td>
                                <td class="text-center">
                                    <input type="hidden" name="items[{{ $idx }}][is_no_break]" value="0">
                                    <input type="checkbox" name="items[{{ $idx }}][is_no_break]" value="1"
                                           class="form-check-input no-break-input"
                                           @checked(old("items.{$idx}.is_no_break", $item->is_no_break))>
                                </td>
                                <td class="text-center font-mono-code fw-bold actual-preview-cell">
                                    {{ number_format((float) $item->planned_hours, 1) }} j
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="espl-card p-3 mb-3">
            <label for="verifyNotes" class="form-label fw-bold small">Catatan Verifikasi HR (Opsional)</label>
            <textarea id="verifyNotes" name="notes" rows="2" class="form-control form-control-sm"
                      placeholder="Contoh: Sesuai data finger print / koreksi jam aktual...">{{ old('notes') }}</textarea>
        </div>

        <div class="d-flex justify-content-between align-items-center">
            <a href="{{ route('hr.verification.index') }}" class="btn btn-default">
                <i class="fa-solid fa-arrow-left me-1"></i> Kembali
            </a>
            <button type="submit" class="btn btn-success"
                    onclick="return confirm('Setelah status VERIFIED_HR, dokumen akan terkunci permanen (immutable). Lanjutkan?')">
                <i class="fa-solid fa-lock me-1"></i> Verifikasi &amp; Kunci (VERIFIED_HR)
            </button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const previewUrl = @json(route('spl.preview'));
    const overtimeDate = @json($splRequest->overtime_date->toDateString());
    const dayType = @json($splRequest->day_type->value);
    const excludeSplId = @json($splRequest->id);
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    document.getElementById('verifyItemsTable').addEventListener('change', function (e) {
        if (e.target.classList.contains('break-input')) {
            const ov = e.target.closest('tr').querySelector('.override-input');
            if (ov) ov.value = '1';
        }
    });

    document.getElementById('btnPreviewVerify').addEventListener('click', async function () {
        const rows = document.querySelectorAll('.verify-row');
        const items = [];
        rows.forEach(function (tr) {
            items.push({
                employee_id: Number(tr.dataset.employeeId),
                start_time: tr.querySelector('.start-input').value,
                finish_time: tr.querySelector('.end-input').value,
                break_min: parseInt(tr.querySelector('.break-input').value || '0', 10),
                is_no_break: tr.querySelector('.no-break-input').checked,
                has_manual_break_override: tr.querySelector('.override-input').value === '1'
            });
        });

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
                    overtime_date: overtimeDate,
                    day_type: dayType,
                    items: items
                })
            });
            const json = await res.json();
            if (!res.ok || !json.valid) {
                window.showEsplErrorPopup(json.message || 'Validasi gagal.', json.errors || []);
                return;
            }
            const calcItems = json.data?.items || [];
            rows.forEach(function (tr, idx) {
                const c = calcItems[idx];
                if (c) {
                    tr.querySelector('.actual-preview-cell').textContent = c.valid ? (c.actual_hours + ' j') : 'ERR';
                }
            });
        } catch (err) {
            window.showEsplErrorPopup('Gagal menghitung estimasi realisasi via Rust Engine.', []);
        }
    });
})();
</script>
@endpush
