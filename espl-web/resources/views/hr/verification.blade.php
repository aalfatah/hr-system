@extends('layouts.app')

@section('title', 'Verifikasi HR & Export Excel — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Verifikasi HR &amp; Laporan Periode Cut-Off</h2>
            <div class="text-muted small">
                Periode Cut-Off Aktif:
                <span class="badge badge-primary font-mono-code">{{ $cutoffRange['display_range'] }}</span>
                &bull; Siap Verifikasi: <strong class="text-success">{{ $readyCount }}</strong>
                &bull; Terverifikasi HR: <strong class="text-info">{{ $verifiedCount }}</strong>
            </div>
        </div>

        <form method="POST" action="{{ route('hr.export') }}" class="m-0">
            @csrf
            <input type="hidden" name="cutoff_year" value="{{ $filters['cutoff_year'] }}">
            <input type="hidden" name="cutoff_month" value="{{ $filters['cutoff_month'] }}">
            <input type="hidden" name="department_id" value="{{ $filters['department_id'] }}">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
            <input type="hidden" name="search" value="{{ $filters['search'] }}">
            <button type="submit" class="btn btn-success btn-sm">
                <i class="fa-solid fa-file-excel me-1"></i> Export Excel (.xlsx)
            </button>
        </form>
    </div>

    <!-- Filter Cut-off 16-15 & Departemen -->
    <div class="espl-card p-3 mb-3">
        <form method="GET" action="{{ route('hr.verification.index') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Bulan Cut-Off</label>
                <select name="cutoff_month" class="form-select form-select-sm">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected((int) $filters['cutoff_month'] === $m)>
                            {{ \Carbon\Carbon::create(null, $m, 1)->translatedFormat('F') }}
                        </option>
                    @endfor
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Tahun</label>
                <input type="number" name="cutoff_year" min="2020" max="2100"
                       value="{{ $filters['cutoff_year'] }}" class="form-control form-control-sm">
            </div>

            <div class="col-12 col-md-3">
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

            <div class="col-12 col-md-2">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="ALL" @selected($filters['status'] === 'ALL')>Semua Status</option>
                    <option value="APPROVED_MANAGER" @selected($filters['status'] === 'APPROVED_MANAGER')>APPROVED_MANAGER</option>
                    <option value="VERIFIED_HR" @selected($filters['status'] === 'VERIFIED_HR')>VERIFIED_HR</option>
                    <option value="SUBMITTED" @selected($filters['status'] === 'SUBMITTED')>SUBMITTED</option>
                    <option value="REJECTED" @selected($filters['status'] === 'REJECTED')>REJECTED</option>
                    <option value="DRAFT" @selected($filters['status'] === 'DRAFT')>DRAFT</option>
                </select>
            </div>

            <div class="col-12 col-md-3 d-flex gap-2">
                <input type="text" name="search" value="{{ $filters['search'] }}"
                       class="form-control form-control-sm" placeholder="Cari No. SPL...">
                <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                    <i class="fa-solid fa-filter me-1"></i> Terapkan
                </button>
            </div>
        </form>
    </div>

    <!-- Tabel Verifikasi Lintas Departemen (Icon-Only Actions) -->
    <div class="espl-card p-3">
        <div class="table-responsive">
            <table class="table table-hover table-stock mb-3">
                <thead>
                    <tr>
                        <th>No. SPL</th>
                        <th class="text-center">Tanggal</th>
                        <th class="text-center">Departemen</th>
                        <th class="text-center">Tipe</th>
                        <th class="text-center">Karyawan</th>
                        <th class="text-center">Rencana</th>
                        <th class="text-center">Aktual</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 100px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($splRequests as $spl)
                        @php
                            $plannedSum = $spl->items->sum('planned_hours');
                            $actualSum = $spl->items->sum(fn ($i) => $i->actual_hours ?? 0);
                        @endphp
                        <tr>
                            <td class="font-mono-code fw-bold">
                                <a href="{{ route('spl.show', $spl) }}">{{ $spl->spl_number }}</a>
                            </td>
                            <td class="text-center font-mono-code">{{ $spl->overtime_date->format('Y-m-d') }}</td>
                            <td class="text-center">{{ $spl->department?->code ?? '-' }}</td>
                            <td class="text-center">{{ $spl->day_type->value }}</td>
                            <td class="text-center">{{ $spl->items->count() }}</td>
                            <td class="text-center font-mono-code">{{ number_format((float) $plannedSum, 1) }} j</td>
                            <td class="text-center font-mono-code fw-bold">
                                {{ $spl->status->value === 'VERIFIED_HR' ? number_format((float) $actualSum, 1) . ' j' : '-' }}
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $spl->status->badgeClass() }}">{{ $spl->status->value }}</span>
                            </td>
                            <td class="text-center text-nowrap">
                                @if($spl->status->value === 'APPROVED_MANAGER')
                                    <a href="{{ route('hr.verification.show', $spl) }}" class="btn btn-success btn-xs" title="Input Realisasi & Verify HR">
                                        <i class="fa-solid fa-user-check"></i>
                                    </a>
                                @else
                                    <a href="{{ route('spl.show', $spl) }}" class="btn btn-info btn-xs" title="Lihat Detail">
                                        <i class="fa-solid fa-eye"></i>
                                    </a>
                                @endif
                                <a href="{{ route('spl.print', $spl) }}" target="_blank" class="btn btn-default btn-xs" title="Cetak PDF">
                                    <i class="fa-solid fa-print"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                Tidak ada pengajuan SPL pada periode cut-off {{ $cutoffRange['display_range'] }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $splRequests->links('pagination::bootstrap-5') }}
    </div>
@endsection
