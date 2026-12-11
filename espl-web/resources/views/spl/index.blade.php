@extends('layouts.app')

@section('title', 'Daftar & Riwayat SPL — Sistem e-SPL')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.45rem;">Daftar &amp; Riwayat SPL</h2>
            <div class="text-muted small">
                @if(auth()->user()->isSuperAdmin() || auth()->user()->isHrVerifier())
                    Menampilkan seluruh departemen (Akses Global)
                @else
                    Ruang lingkup departemen: <strong>{{ auth()->user()->department?->name }}</strong>
                @endif
            </div>
        </div>

        @can('create', App\Models\SplRequest::class)
            <a href="{{ route('spl.create') }}" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-plus me-1"></i> Ajukan SPL Baru
            </a>
        @endcan
    </div>

    <!-- Filter Panel -->
    <div class="espl-card p-3 mb-3">
        <form method="GET" action="{{ route('spl.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="ALL" @selected($filters['status'] === 'ALL')>Semua Status</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>
                            {{ $st->value }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label small fw-bold mb-1">Tanggal Lembur</label>
                <input type="date" name="overtime_date" value="{{ $filters['overtime_date'] }}" class="form-control form-control-sm">
            </div>

            @if(auth()->user()->isSuperAdmin() || auth()->user()->isHrVerifier())
                <div class="col-12 col-sm-6 col-lg-3">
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

            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label small fw-bold mb-1">Cari No. SPL / Alasan</label>
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="KGI-FO-HR-...">
            </div>

            <div class="col-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="fa-solid fa-filter me-1"></i> Filter
                </button>
                <a href="{{ route('spl.index') }}" class="btn btn-default btn-sm" title="Reset Filter">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Tabel SPL (Aksi Icon-Only Hemat Ruang) -->
    <div class="espl-card p-3">
        <div class="table-responsive">
            <table class="table table-hover table-stock mb-3">
                <thead>
                    <tr>
                        <th>No. SPL</th>
                        <th class="text-center">Tgl Lembur</th>
                        <th class="text-center">Departemen</th>
                        <th class="text-center">Tipe</th>
                        <th class="text-center">Karyawan</th>
                        <th>Alasan Lembur</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 120px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($splRequests as $spl)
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
                            <td>{{ \Illuminate\Support\Str::limit($spl->reason, 48) }}</td>
                            <td class="text-center">
                                <span class="badge {{ $spl->status->badgeClass() }}">{{ $spl->status->value }}</span>
                            </td>
                            <td class="text-center text-nowrap">
                                <a href="{{ route('spl.show', $spl) }}" class="btn btn-info btn-xs" title="Detail SPL">
                                    <i class="fa-solid fa-eye"></i>
                                </a>
                                @can('update', $spl)
                                    <a href="{{ route('spl.edit', $spl) }}" class="btn btn-warning btn-xs" title="Edit / Revisi">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                @endcan
                                @can('verify', $spl)
                                    <a href="{{ route('hr.verification.show', $spl) }}" class="btn btn-success btn-xs" title="Olah & Verifikasi HR">
                                        <i class="fa-solid fa-user-check"></i>
                                    </a>
                                @endcan
                                <a href="{{ route('spl.print', $spl) }}" target="_blank" class="btn btn-default btn-xs" title="Cetak PDF">
                                    <i class="fa-solid fa-print"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                Tidak ada data SPL sesuai filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $splRequests->links('pagination::bootstrap-5') }}
    </div>
@endsection
