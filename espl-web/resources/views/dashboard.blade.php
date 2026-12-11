@extends('layouts.app')

@section('title', 'Dashboard KPI — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Dashboard KPI Lembur</h2>
            <div class="text-muted small mt-1">
                Selamat datang, <strong>{{ $user->name }}</strong>
                &bull; Periode Cut-Off: <span class="badge badge-primary font-mono-code">{{ $cutoff['display_range'] }}</span>
            </div>
        </div>

        <div class="d-flex gap-2">
            @can('create', App\Models\SplRequest::class)
                <a href="{{ route('spl.create') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus me-1"></i> Ajukan SPL Baru
                </a>
            @endcan
            @if($user->hasPermission('spl.verify_hr') && ($user->isHrVerifier() || $user->isSuperAdmin()))
                <a href="{{ route('hr.verification.index') }}" class="btn btn-success btn-sm">
                    <i class="fa-solid fa-file-excel me-1"></i> Verifikasi HR &amp; Export
                </a>
            @endif
        </div>
    </div>

    <!-- 3 Kartu KPI Utama -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="espl-kpi-card h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-uppercase text-muted fw-bold" style="font-size: 0.74rem;">Total Pengajuan SPL</div>
                        <div class="espl-kpi-value mt-1">{{ $totalRequestsCutoff }}</div>
                        <div class="small text-muted mt-1">
                            Periode cut-off berjalan ({{ $totalRequestsAll }} total)
                        </div>
                    </div>
                    <span class="badge badge-primary p-2"><i class="fa-solid fa-file-signature fa-lg"></i></span>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="espl-kpi-card kpi-warning h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-uppercase text-muted fw-bold" style="font-size: 0.74rem;">
                            {{ $user->isHrVerifier() ? 'Siap Verifikasi HR' : 'Menunggu Approval' }}
                        </div>
                        <div class="espl-kpi-value mt-1">{{ $pendingApprovalCount }}</div>
                        <div class="small text-muted mt-1">
                            @if($user->isHrVerifier())
                                <code>APPROVED_MANAGER</code> (Submitted: {{ $submittedCount }})
                            @else
                                <code>SUBMITTED</code> (Draft/Revisi: {{ $draftOrRejectedCount }})
                            @endif
                        </div>
                    </div>
                    <span class="badge badge-warning p-2"><i class="fa-solid fa-hourglass-half fa-lg"></i></span>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="espl-kpi-card kpi-success h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-uppercase text-muted fw-bold" style="font-size: 0.74rem;">
                            Total Jam Terverifikasi Bulan Berjalan
                        </div>
                        <div class="espl-kpi-value mt-1">
                            {{ number_format($verifiedHoursCurrentMonth, 1) }} <span class="fs-6 fw-normal text-muted">Jam</span>
                        </div>
                        <div class="small text-muted mt-1">
                            INDEX: <strong>{{ number_format($verifiedIndexHours, 1) }}j</strong> &bull;
                            FLAT: <strong>{{ number_format($verifiedFlatHours, 1) }}j</strong>
                        </div>
                    </div>
                    <span class="badge badge-success p-2"><i class="fa-solid fa-check-double fa-lg"></i></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Graphic Charts (Offline Canvas/SVG Zero-CDN) -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="espl-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="m-0" style="font-size: 0.95rem;">
                        <i class="fa-solid fa-chart-column text-primary me-1"></i> Tren Jam Lembur Harian (Periode Cut-Off)
                    </h5>
                    <span class="small text-muted">Satuan: Jam</span>
                </div>
                <canvas id="dailyHoursChart" height="150"></canvas>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="espl-card p-3 h-100">
                <h5 class="mb-2" style="font-size: 0.95rem;">
                    <i class="fa-solid fa-chart-pie text-primary me-1"></i> Distribusi Status SPL
                </h5>
                <div class="row align-items-center g-2">
                    <div class="col-6 text-center">
                        <canvas id="statusDonutChart" width="160" height="160"></canvas>
                    </div>
                    <div class="col-6 small" id="statusDonutLegend">
                        <div><span class="badge badge-secondary me-1">&nbsp;</span> DRAFT: <strong>{{ $chartStatusCounts['DRAFT'] ?? 0 }}</strong></div>
                        <div class="mt-1"><span class="badge badge-warning me-1">&nbsp;</span> SUBMITTED: <strong>{{ $chartStatusCounts['SUBMITTED'] ?? 0 }}</strong></div>
                        <div class="mt-1"><span class="badge badge-success me-1">&nbsp;</span> APPROVED: <strong>{{ $chartStatusCounts['APPROVED_MANAGER'] ?? 0 }}</strong></div>
                        <div class="mt-1"><span class="badge badge-danger me-1">&nbsp;</span> REJECTED: <strong>{{ $chartStatusCounts['REJECTED'] ?? 0 }}</strong></div>
                        <div class="mt-1"><span class="badge badge-info me-1">&nbsp;</span> VERIFIED HR: <strong>{{ $chartStatusCounts['VERIFIED_HR'] ?? 0 }}</strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel SPL Terbaru (Aksi Icon-Only) -->
    <div class="espl-card p-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="m-0" style="font-size: 0.98rem;">
                <i class="fa-solid fa-clock-rotate-left text-primary me-1"></i> Aktivitas Pengajuan Terbaru
            </h5>
            <a href="{{ route('spl.index') }}" class="small fw-bold" style="color: #1a4298;">
                Lihat Semua <i class="fa-solid fa-arrow-right ms-1"></i>
            </a>
        </div>

        <div class="table-responsive">
            <table class="table table-hover table-stock mb-0">
                <thead>
                    <tr>
                        <th>No. SPL</th>
                        <th class="text-center">Tanggal</th>
                        <th class="text-center">Departemen</th>
                        <th class="text-center">Tipe</th>
                        <th class="text-center">Karyawan</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 90px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentSpls as $spl)
                        <tr>
                            <td class="font-mono-code fw-bold">
                                <a href="{{ route('spl.show', $spl) }}">{{ $spl->spl_number }}</a>
                            </td>
                            <td class="text-center font-mono-code">{{ $spl->overtime_date->format('Y-m-d') }}</td>
                            <td class="text-center">{{ $spl->department?->code ?? '-' }}</td>
                            <td class="text-center">
                                <span class="badge {{ $spl->day_type->value === 'HOLIDAY' ? 'badge-danger' : 'badge-secondary' }}">
                                    {{ $spl->day_type->value }}
                                </span>
                            </td>
                            <td class="text-center">{{ $spl->items->count() }}</td>
                            <td class="text-center">
                                <span class="badge {{ $spl->status->badgeClass() }}">{{ $spl->status->value }}</span>
                            </td>
                            <td class="text-center text-nowrap">
                                <a href="{{ route('spl.show', $spl) }}" class="btn btn-info btn-xs" title="Lihat Detail">
                                    <i class="fa-solid fa-eye"></i>
                                </a>
                                <a href="{{ route('spl.print', $spl) }}" target="_blank" class="btn btn-default btn-xs" title="Cetak PDF">
                                    <i class="fa-solid fa-print"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Belum ada transaksi SPL pada ruang lingkup Anda.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const labels = @json($chartDailyLabels ?? []);
    const values = @json($chartDailyHours ?? []);
    const statusMap = @json($chartStatusCounts ?? []);

    // 1. Bar Chart: Tren Jam Lembur Harian (Pure Canvas)
    const barCanvas = document.getElementById('dailyHoursChart');
    if (barCanvas && barCanvas.getContext) {
        const ctx = barCanvas.getContext('2d');
        const w = barCanvas.parentElement.clientWidth - 20;
        barCanvas.width = Math.max(300, w);
        const h = barCanvas.height;

        ctx.clearRect(0, 0, barCanvas.width, h);
        if (labels.length === 0) {
            ctx.fillStyle = '#64748b';
            ctx.font = '12px Arial';
            ctx.textAlign = 'center';
            ctx.fillText('Belum ada data jam lembur pada periode cut-off ini.', barCanvas.width / 2, h / 2);
        } else {
            const padL = 36, padR = 12, padT = 18, padB = 26;
            const plotW = barCanvas.width - padL - padR;
            const plotH = h - padT - padB;
            const maxVal = Math.max(4, ...values);

            ctx.strokeStyle = '#e2e8f0';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(padL, padT);
            ctx.lineTo(padL, padT + plotH);
            ctx.lineTo(padL + plotW, padT + plotH);
            ctx.stroke();

            const barSlot = plotW / labels.length;
            const barW = Math.min(34, barSlot * 0.6);

            labels.forEach(function (lbl, i) {
                const val = values[i] || 0;
                const barH = (val / maxVal) * plotH;
                const x = padL + i * barSlot + (barSlot - barW) / 2;
                const y = padT + plotH - barH;

                ctx.fillStyle = '#1a4298';
                ctx.fillRect(x, y, barW, barH);

                ctx.fillStyle = '#0f172a';
                ctx.font = 'bold 10px Arial';
                ctx.textAlign = 'center';
                ctx.fillText(val + 'j', x + barW / 2, Math.max(10, y - 4));

                ctx.fillStyle = '#64748b';
                ctx.font = '10px Arial';
                ctx.fillText(String(lbl).slice(5), x + barW / 2, padT + plotH + 15);
            });
        }
    }

    // 2. Donut Chart: Distribusi Status SPL (Pure Canvas)
    const donutCanvas = document.getElementById('statusDonutChart');
    if (donutCanvas && donutCanvas.getContext) {
        const ctx = donutCanvas.getContext('2d');
        const entries = [
            { val: statusMap.DRAFT || 0, color: '#64748b' },
            { val: statusMap.SUBMITTED || 0, color: '#ffc107' },
            { val: statusMap.APPROVED_MANAGER || 0, color: '#28a745' },
            { val: statusMap.REJECTED || 0, color: '#dc3545' },
            { val: statusMap.VERIFIED_HR || 0, color: '#17a2b8' }
        ];
        const total = entries.reduce((acc, e) => acc + e.val, 0);
        const cx = donutCanvas.width / 2, cy = donutCanvas.height / 2, r = 64;

        if (total === 0) {
            ctx.beginPath();
            ctx.arc(cx, cy, r, 0, Math.PI * 2);
            ctx.strokeStyle = '#e2e8f0';
            ctx.lineWidth = 22;
            ctx.stroke();
        } else {
            let startAngle = -Math.PI / 2;
            entries.forEach(function (e) {
                if (e.val <= 0) return;
                const slice = (e.val / total) * Math.PI * 2;
                ctx.beginPath();
                ctx.arc(cx, cy, r - 12, startAngle, startAngle + slice);
                ctx.strokeStyle = e.color;
                ctx.lineWidth = 22;
                ctx.stroke();
                startAngle += slice;
            });
        }

        ctx.fillStyle = '#0f172a';
        ctx.font = 'bold 18px Arial';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(String(total), cx, cy - 6);
        ctx.fillStyle = '#64748b';
        ctx.font = '10px Arial';
        ctx.fillText('Total SPL', cx, cy + 12);
    }
})();
</script>
@endpush
