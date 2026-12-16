<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Digital e-SPL — PT. KCC Glass Indonesia</title>

    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/espl-theme.css') }}">
</head>
<body style="background: #f1f5f9; min-height: 100vh;" class="d-flex align-items-center justify-content-center py-4 px-3">
    <div class="container" style="max-width: 620px;">
        <div class="espl-card overflow-hidden shadow-sm">
            <!-- Header Perusahaan -->
            <div class="p-3 px-4 d-flex align-items-center justify-content-between text-white"
                 style="background: linear-gradient(135deg, #1a4298 0%, #122d6b 100%);">
                <div class="d-flex align-items-center gap-2">
                    @if(!empty($brandConfig['login_logo_path']))
                        <img src="{{ asset($brandConfig['login_logo_path']) }}"
                             alt="{{ $brandConfig['company_name'] }}"
                             style="max-height: 36px; width: auto; display: block;">
                    @else
                        <div class="fw-bold" style="font-size: 1.15rem;">
                            <span style="color: #f4313f;">/</span>KCC GLASS
                        </div>
                    @endif
                </div>
                <span class="badge bg-light text-primary fw-bold" style="font-size: 0.72rem;">
                    <i class="fa-solid fa-qrcode me-1"></i> Digital Signature Check
                </span>
            </div>

            <div class="p-4 bg-white">
                @if($verified && $splRequest)
                    <!-- Status Sah -->
                    <div class="text-center mb-4">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success mb-2"
                             style="width: 58px; height: 58px; font-size: 1.75rem;">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <h4 class="m-0 fw-bold text-success">DOKUMEN e-SPL SAH &amp; TERVERIFIKASI</h4>
                        <div class="text-muted small mt-1">
                            Tanda tangan digital valid dan dokumen telah terkunci permanen oleh HR.
                        </div>
                    </div>

                    <div class="border rounded p-3 mb-3" style="background: #f8fafc;">
                        <div class="row g-2 small">
                            <div class="col-6">
                                <div class="text-muted">Nomor SPL</div>
                                <div class="fw-bold font-mono-code text-primary">{{ $splRequest->spl_number }}</div>
                            </div>
                            <div class="col-6">
                                <div class="text-muted">Status Dokumen</div>
                                <div>
                                    <span class="badge bg-success">{{ $splRequest->status->label() }}</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-muted">Departemen</div>
                                <div class="fw-bold">{{ $splRequest->department?->code }} — {{ $splRequest->department?->name }}</div>
                            </div>
                            <div class="col-6">
                                <div class="text-muted">Tanggal Lembur</div>
                                <div class="fw-bold font-mono-code">
                                    {{ $splRequest->overtime_date->format('Y-m-d') }}
                                    <span class="text-muted fw-normal">({{ $splRequest->day_type->value }})</span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-muted">Jumlah Karyawan</div>
                                <div class="fw-bold">{{ $splRequest->items->count() }} orang</div>
                            </div>
                            <div class="col-6">
                                <div class="text-muted">Total Jam Aktual</div>
                                <div class="fw-bold font-mono-code text-success">
                                    {{ number_format((float) $splRequest->items->sum(fn ($i) => $i->actual_hours ?? $i->planned_hours), 1) }} jam
                                </div>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Jejak Otorisasi Resmi</h6>
                    <ul class="list-group list-group-flush border rounded small mb-3">
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span class="text-muted">Diperintahkan Oleh 1</span>
                            <span class="fw-semibold text-end">{{ $splRequest->order_by_1_name ?: ($splRequest->creator?->name ?? '-') }}</span>
                        </li>
                        @if(!empty($splRequest->order_by_2_name))
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span class="text-muted">Diperintahkan Oleh 2</span>
                                <span class="fw-semibold text-end">{{ $splRequest->order_by_2_name }}</span>
                            </li>
                        @endif
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span class="text-muted">Disetujui Oleh 1</span>
                            <span class="fw-semibold text-end">{{ $splRequest->approved_by_1_name ?: ($splRequest->managerApprover?->name ?? '-') }}</span>
                        </li>
                        @if(!empty($splRequest->approved_by_2_name))
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span class="text-muted">Disetujui Oleh 2</span>
                                <span class="fw-semibold text-end">{{ $splRequest->approved_by_2_name }}</span>
                            </li>
                        @endif
                        <li class="list-group-item d-flex justify-content-between align-items-center bg-success-subtle">
                            <span class="fw-bold text-success">Verifikator HR</span>
                            <span class="fw-bold text-success text-end">
                                {{ $splRequest->hrVerifier?->name ?? '-' }}
                                <div class="fw-normal font-mono-code" style="font-size: 0.72rem;">
                                    {{ optional($splRequest->hr_verified_at)->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                </div>
                            </span>
                        </li>
                    </ul>

                    <div class="text-center text-muted font-mono-code" style="font-size: 0.72rem;">
                        Token Checksum: {{ substr($token, 0, 12) }}&bull;&bull;&bull;{{ substr($token, -8) }}
                    </div>
                @else
                    <!-- Status Tidak Valid / Belum Terverifikasi -->
                    <div class="text-center py-3">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger mb-2"
                             style="width: 58px; height: 58px; font-size: 1.75rem;">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                        <h4 class="m-0 fw-bold text-danger">DOKUMEN BELUM TERVERIFIKASI / TIDAK VALID</h4>
                        <p class="text-muted small mt-2 mb-3">
                            Token tanda tangan digital tidak ditemukan pada sistem, atau dokumen SPL ini masih dalam tahap proses persetujuan (belum berstatus <strong>VERIFIED_HR</strong>).
                        </p>
                        <div class="alert alert-light border small text-start mb-0">
                            <i class="fa-solid fa-circle-info text-primary me-1"></i>
                            Pastikan Anda memindai QR Code dari dokumen PDF e-SPL yang sudah selesai diverifikasi oleh Departemen HR.
                        </div>
                    </div>
                @endif
            </div>

            <div class="px-4 py-2 bg-light border-top d-flex justify-content-between align-items-center small text-muted">
                <span>{{ $brandConfig['company_name'] ?? 'PT. KCC Glass Indonesia' }}</span>
                @auth
                    <a href="{{ route('dashboard') }}" class="text-decoration-none fw-semibold">Buka Portal e-SPL &rarr;</a>
                @else
                    <a href="{{ route('login') }}" class="text-decoration-none fw-semibold">Login Portal e-SPL &rarr;</a>
                @endauth
            </div>
        </div>
    </div>
</body>
</html>
