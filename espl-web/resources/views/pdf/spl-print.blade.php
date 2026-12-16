<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Overtime Order — {{ $splRequest->spl_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 10mm;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            line-height: 1.22;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .bg-head { background-color: #f8fafc; }
        .section-title { font-weight: bold; font-size: 9.5px; margin-bottom: 3px; }

        .header-table { border: 1.5px solid #000000; margin-bottom: 5px; }
        .control-table td { border-bottom: 1px solid #000000; padding: 3px 6px; font-size: 9px; }
        .control-table tr:last-child td { border-bottom: none; }

        .meta-table { border: 1.5px solid #000000; margin-bottom: 6px; }
        .meta-inner td { padding: 2px 3px; font-size: 9px; vertical-align: middle; }

        .checkbox-box {
            display: inline-block;
            width: 11px;
            height: 11px;
            border: 1.2px solid #000000;
            text-align: center;
            line-height: 10px;
            font-size: 9px;
            font-weight: bold;
            vertical-align: middle;
            margin-right: 3px;
        }

        .uraian-box {
            border: 1px solid #000000;
            min-height: 30px;
            padding: 4px 7px;
            margin-bottom: 6px;
            font-size: 9px;
        }

        .emp-table { border: 1px solid #000000; margin-bottom: 7px; }
        .emp-table th, .emp-table td { border: 1px solid #000000; padding: 2px 4px; font-size: 8.5px; }
        .emp-row td { height: 17px; }

        .ttd-cell {
            vertical-align: bottom;
            padding: 1px 3px !important;
        }
        .ttd-inner {
            width: 100%;
            height: 31px;
            border-collapse: collapse;
        }
        .ttd-inner td {
            border: none !important;
            padding: 0 !important;
        }
        .ttd-sign-text {
            display: inline-block;
            font-family: "Courier New", Courier, monospace;
            font-weight: bold;
            font-size: 7px;
            color: #c90000;
            background-color: rgba(201, 0, 0, 0.06);
            text-transform: uppercase;
            letter-spacing: 1px;
            line-height: 1;
            padding: 2px 5px;
            margin-bottom: 3px;
            border: 1.5px dashed #c90000;
            border-radius: 2px;
            transform: rotate(-5deg);
        }
        .ttd-nik-sub {
            font-size: 6.5px;
            color: #94a3b8;
            line-height: 1.05;
            margin-top: 1px;
        }
        .ttd-num {
            vertical-align: bottom;
            text-align: left;
            color: #64748b;
            font-size: 7.5px;
            line-height: 1;
        }

        .sig-layout { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .sig-box { border: 1.5px solid #000000; }
        .sig-box th, .sig-box td { border: 1px solid #000000; padding: 3px 4px; text-align: center; }

        .sign-cell { height: 52px; vertical-align: middle; text-align: center; padding: 3px 4px !important; }
        .sign-img { max-height: 60px; max-width: 140px; width: auto; height: auto; display: block; margin: 0 auto; }
        .stamp-approved { color: #065f46; font-weight: bold; font-size: 8px; }
        .stamp-rejected { color: #b91c1c; font-weight: bold; font-size: 8px; }
        .stamp-pending { color: #64748b; font-size: 7.5px; }
        .stamp-time { color: #475569; font-size: 6.5px; margin-top: 1px; }

        .note-box { border: 1px solid #000000; padding: 4px 7px; font-size: 8px; line-height: 1.25; }
    </style>
</head>
<body>
    @php
        $cfg = $printConfig ?? \App\Models\AppSetting::printConfig();
        $hasOb2 = ! empty($splRequest->order_by_2_name);
        $hasAp2 = ! empty($splRequest->approved_by_2_name);
        $orderSpan = $hasOb2 ? 2 : 1;
        $approveSpan = $hasAp2 ? 2 : 1;
        $totalApprovalCols = $orderSpan + $approveSpan;
    @endphp

    <!-- KOP DOKUMEN & CONTROL BOX -->
    <table class="header-table">
        <tr>
            <td style="width: 58%; border-right: 1.5px solid #000000; padding: 7px 10px; vertical-align: middle;">
                @if(!empty($logoDataUri))
                    <img src="{{ $logoDataUri }}" alt="Logo Perusahaan"
                         style="max-height: {{ $cfg['logo_height_px'] }}px; max-width: {{ $cfg['logo_width_px'] }}px; width: auto; height: auto; display: block;">
                    @if(!empty($cfg['show_logo_subtitle']) && !empty($cfg['company_subtitle']))
                        <div style="font-size: 8.5px; font-weight: bold; color: #1a4298; letter-spacing: 0.4px; margin-top: 2px;">
                            {{ $cfg['company_subtitle'] }}
                        </div>
                    @endif
                @else
                    <div style="font-size: 21px; font-weight: bold; font-style: italic; color: #1a4298; letter-spacing: -0.5px;">
                        <span style="color: #cc0000;">/</span>KCC GLASS
                    </div>
                    @if(!empty($cfg['show_logo_subtitle']))
                        <div style="font-size: 9px; font-weight: bold; color: #1a4298; letter-spacing: 0.4px; margin-top: 2px;">
                            {{ $cfg['company_subtitle'] ?: 'PT. KCC GLASS INDONESIA' }}
                        </div>
                    @endif
                @endif
            </td>
            <td style="width: 42%; padding: 0; vertical-align: top;">
                <table class="control-table">
                    <tr>
                        <td style="width: 40%; border-right: 1px solid #000000;">Doc. No.</td>
                        <td class="mono font-bold">{{ $splRequest->spl_number }}</td>
                    </tr>
                    <tr>
                        <td style="border-right: 1px solid #000000;">Made Date</td>
                        <!-- <td>{{ $splRequest->overtime_date->format('d/m/Y') }}</td> -->
                        <td>25/06/2026</td> <!-- tanggal pengesahan dokumen (tidak boleh diubah)-->
                    </tr>
                    <tr>
                        <td style="border-right: 1px solid #000000;">Rev. No.</td>
                        <td class="mono">00</td>
                    </tr>
                    <tr>
                        <td style="border-right: 1px solid #000000;">Page</td>
                        <td class="mono">01</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- METADATA PENGAJUAN -->
    <table class="meta-table">
        <tr>
            <td style="width: 50%; border-right: 1.5px solid #000000; padding: 4px 6px; vertical-align: top;">
                <table class="meta-inner">
                    <tr>
                        <td class="font-bold" style="width: 118px;">TANGGAL SPL</td>
                        <td>: {{ optional($splRequest->created_at)->timezone('Asia/Jakarta')->format('Y-m-d') ?? $splRequest->overtime_date->format('Y-m-d') }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold">DEPARTEMEN/SECTION</td>
                        <td>: <span class="font-bold">{{ $splRequest->department?->code ?? '-' }}</span></td>
                    </tr>
                    <tr>
                        <td class="font-bold">SHIFT</td>
                        <td>: {{ $splRequest->shift ?: 'Non-Shift' }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 50%; padding: 4px 6px; vertical-align: top;">
                <table class="meta-inner">
                    <tr>
                        <td class="font-bold" style="width: 105px;">LEMBUR PADA</td>
                        <td>
                            : <span class="checkbox-box">{!! $splRequest->day_type->value === 'REGULAR' ? '&#10003;' : '&nbsp;' !!}</span>Hari Kerja
                            &nbsp;&nbsp;&nbsp;
                            <span class="checkbox-box">{!! $splRequest->day_type->value === 'HOLIDAY' ? '&#10003;' : '&nbsp;' !!}</span>Hari Libur
                        </td>
                    </tr>
                    <tr>
                        <td class="font-bold">TANGGAL LEMBUR</td>
                        <td>: <span class="font-bold">{{ $splRequest->overtime_date->format('Y-m-d') }}</span></td>
                    </tr>
                    <tr>
                        <td class="font-bold">STATUS</td>
                        <td>: <span class="font-bold">{{ $splRequest->status->value }}</span></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- URAIAN TUGAS KERJA LEMBUR -->
    <div class="section-title">Uraian tugas kerja lembur:</div>
    <div class="uraian-box">{{ $splRequest->reason }}</div>

    <!-- TABEL BARIS KARYAWAN -->
    <div class="section-title">Memberikan perintah lembur kepada :</div>
    <table class="emp-table">
        <thead>
            <tr class="bg-head text-center font-bold">
                <th rowspan="2" style="width: 22px;">NO</th>
                <th rowspan="2" class="text-left" style="width: 125px;">NAMA KARYAWAN</th>
                <th rowspan="2" class="text-center" style="width: 54px;">NIK</th>
                <th rowspan="2" class="text-left" style="width: 82px;">POSITION</th>
                <th colspan="2" style="width: 84px;">JAM LEMBUR</th>
                <th rowspan="2" colspan="2" style="width: 120px;">DISETUJUI<br>KARYAWAN (TTD)</th>
                <th rowspan="2" class="text-left">REMARK</th>
            </tr>
            <tr class="bg-head text-center font-bold">
                <th style="width: 42px; font-size: 8px;">MULAI</th>
                <th style="width: 42px; font-size: 8px;">SELESAI</th>
            </tr>
        </thead>
        <tbody>
            @php $items = $splRequest->items->values(); @endphp
            @for ($rowNum = 1; $rowNum <= 16; $rowNum++)
                @php
                    $item = $items->get($rowNum - 1);
                    $startTime = $item ? ($item->actual_start ?: $item->planned_start) : '';
                    $endTime = $item ? ($item->actual_end ?: $item->planned_end) : '';
                    $remarkText = $item?->notes ?? '';
                @endphp
                <tr class="emp-row">
                    <td class="text-center">{{ $rowNum }}</td>
                    <td class="font-bold">{{ $item?->employee?->full_name ?? '' }}</td>
                    <td class="text-center mono">{{ $item?->employee?->employee_code ?? '' }}</td>
                    <td>{{ $item?->employee?->position ?? '' }}</td>
                    <td class="text-center mono">{{ $startTime }}</td>
                    <td class="text-center mono">{{ $endTime }}</td>
                    @if ($rowNum % 2 === 1)
                        @foreach ([$rowNum, $rowNum + 1] as $ttdSlot)
                            @php $ttdItem = $items->get($ttdSlot - 1); @endphp
                            <td rowspan="2" class="ttd-cell" style="width: 60px;">
                                <table class="ttd-inner">
                                    <tr>
                                        <td class="text-center" style="vertical-align: middle; height: 32px; padding: 4px 2px;">
                                            @if ($ttdItem?->employee)
                                                <div class="ttd-sign-text">Signed</div>
                                                <div class="ttd-nik-sub mono">by {{ $ttdItem->employee->employee_code }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="ttd-num mono">{{ $ttdSlot }}</td>
                                    </tr>
                                </table>
                            </td>
                        @endforeach
                    @endif
                    <td>{{ $remarkText }}</td>
                </tr>
            @endfor
        </tbody>
    </table>

    <!-- BLOK TANDA TANGAN DINAMIS (2-4 KOLOM PERSETUJUAN + DIKETAHUI OLEH HR & QR) -->
    <table class="sig-layout">
        <tr>
            <td style="width: 66%; padding: 0; vertical-align: top;">
                <table class="sig-box">
                    <thead>
                        <tr class="bg-head font-bold">
                            <th colspan="{{ $totalApprovalCols }}">PERSETUJUAN</th>
                        </tr>
                        <tr class="bg-head font-bold" style="font-size: 8px;">
                            <th colspan="{{ $orderSpan }}">DIPERINTAHKAN OLEH</th>
                            <th colspan="{{ $approveSpan }}">DI SETUJUI OLEH</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <!-- Diperintahkan 1 -->
                            <td class="sign-cell">
                                @if ($splRequest->order_by_1_at)
                                    @if (!empty($signatures['order_by_1']))
                                        <img src="{{ $signatures['order_by_1'] }}" alt="TTD" class="sign-img">
                                    @else
                                        <div class="stamp-approved">Telah Disetujui</div>
                                        <div class="stamp-time mono">{{ $splRequest->order_by_1_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                    @endif
                                @else
                                    <div class="stamp-pending">{{ $splRequest->status->value === 'DRAFT' ? 'Draft' : 'Menunggu' }}</div>
                                @endif
                            </td>

                            <!-- Diperintahkan 2 (Opsional) -->
                            @if ($hasOb2)
                                <td class="sign-cell">
                                    @if ($splRequest->order_by_2_at)
                                        @if (!empty($signatures['order_by_2']))
                                            <img src="{{ $signatures['order_by_2'] }}" alt="TTD" class="sign-img">
                                        @else
                                            <div class="stamp-approved">Telah Disetujui</div>
                                            <div class="stamp-time mono">{{ $splRequest->order_by_2_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                        @endif
                                    @else
                                        <div class="stamp-pending">Menunggu</div>
                                    @endif
                                </td>
                            @endif

                            <!-- Disetujui 1 -->
                            @php
                                $ap1ApprovedAt = $splRequest->approved_by_1_at
                                    ?? ($splRequest->approved_by_1_user_id === null ? $splRequest->manager_approved_at : null);
                            @endphp
                            <td class="sign-cell">
                                @if ($ap1ApprovedAt)
                                    @if (!empty($signatures['approved_by_1']))
                                        <img src="{{ $signatures['approved_by_1'] }}" alt="TTD" class="sign-img">
                                    @else
                                        <div class="stamp-approved">Telah Disetujui</div>
                                        <div class="stamp-time mono">{{ $ap1ApprovedAt->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                    @endif
                                @elseif ($splRequest->status->value === 'REJECTED' && $splRequest->rejected_at)
                                    <div class="stamp-rejected">Ditolak</div>
                                    <div class="stamp-time mono">{{ $splRequest->rejected_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                @else
                                    <div class="stamp-pending">Menunggu</div>
                                @endif
                            </td>

                            <!-- Disetujui 2 (Opsional) -->
                            @if ($hasAp2)
                                <td class="sign-cell">
                                    @if ($splRequest->approved_by_2_at)
                                        @if (!empty($signatures['approved_by_2']))
                                            <img src="{{ $signatures['approved_by_2'] }}" alt="TTD" class="sign-img">
                                        @else
                                            <div class="stamp-approved">Telah Disetujui</div>
                                            <div class="stamp-time mono">{{ $splRequest->approved_by_2_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                        @endif
                                    @elseif ($splRequest->status->value === 'REJECTED' && $splRequest->rejected_at && $ap1ApprovedAt)
                                        <div class="stamp-rejected">Ditolak</div>
                                        <div class="stamp-time mono">{{ $splRequest->rejected_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                    @else
                                        <div class="stamp-pending">Menunggu</div>
                                    @endif
                                </td>
                            @endif
                        </tr>

                        <tr class="bg-head font-bold" style="font-size: 7.8px;">
                            <td>{{ $splRequest->order_by_1_pos ?: ($splRequest->creator?->position ?? 'Admin Departemen') }}</td>
                            @if ($hasOb2)
                                <td>{{ $splRequest->order_by_2_pos ?: 'Atasan' }}</td>
                            @endif
                            <td>{{ $splRequest->approved_by_1_pos ?: ($splRequest->managerApprover?->position ?? 'Manager Departemen') }}</td>
                            @if ($hasAp2)
                                <td>{{ $splRequest->approved_by_2_pos ?: 'Pimpinan' }}</td>
                            @endif
                        </tr>

                        <tr style="font-size: 7.8px;">
                            <td class="font-bold">{{ $splRequest->order_by_1_name ?: ($splRequest->creator?->name ?? '—') }}</td>
                            @if ($hasOb2)
                                <td class="font-bold">{{ $splRequest->order_by_2_name }}</td>
                            @endif
                            <td class="font-bold">{{ $splRequest->approved_by_1_name ?: ($splRequest->managerApprover?->name ?? '—') }}</td>
                            @if ($hasAp2)
                                <td class="font-bold">{{ $splRequest->approved_by_2_name }}</td>
                            @endif
                        </tr>
                    </tbody>
                </table>
            </td>

            <td style="width: 2%; padding: 0;"></td>

            <td style="width: 32%; padding: 0; vertical-align: top;">
                <table class="sig-box">
                    <thead>
                        <tr class="bg-head font-bold">
                            <th>DIKETAHUI OLEH</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="sign-cell" style="padding: 2px 4px; vertical-align: middle;">
                                <table style="width: 100%; border-collapse: collapse;">
                                    <tr>
                                        <td style="border: none; padding: 0; width: 42px; text-align: center; vertical-align: middle;">
                                            <img src="{{ $qrDataUri }}" alt="QR" style="width: 38px; height: 38px;">
                                        </td>
                                        <td style="border: none; padding: 0 0 0 4px; text-align: center; vertical-align: middle;">
                                            @if ($splRequest->hr_verified_at)
                                                @if (!empty($signatures['hr_verifier']))
                                                    <img src="{{ $signatures['hr_verifier'] }}" alt="TTD HR" style="max-height: 40px; max-width: 96px; width: auto; height: auto; display: block; margin: 0 auto;">
                                                @else
                                                    <div class="stamp-approved">Verified HR</div>
                                                    <div class="stamp-time mono">{{ $splRequest->hr_verified_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</div>
                                                @endif
                                            @else
                                                <div class="stamp-pending">Belum diverifikasi</div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <tr class="bg-head font-bold" style="font-size: 7.8px;">
                            <td>Departemen HR</td>
                        </tr>
                        <tr style="font-size: 7.8px;">
                            <td class="font-bold">{{ $splRequest->hrVerifier?->name ?? 'Verifikator HR' }}</td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <!-- CATATAN PENTING -->
    <div class="note-box">
        <div class="font-bold" style="margin-bottom: 1px;">Catatan Penting:</div>
        <div>1. Waktu lembur dilakukan berdasarkan persetujuan karyawan dan perintah resmi perusahaan sesuai ketentuan perundang-undangan yang berlaku.</div>
        <div>2. Waktu kerja lembur maksimal 4 (empat) jam dalam 1 (satu) hari dan 18 (delapan belas) jam dalam 1 (satu) minggu, tidak termasuk lembur pada hari istirahat mingguan atau hari libur.</div>
        @if ($splRequest->digital_signature_token)
            <!-- <div class="mono" style="margin-top: 2px; font-size: 6.8px; color: #334155;">
                Digital Sign Ref: {{ substr($splRequest->digital_signature_token, 0, 24) }}... | Verifikasi: {{ $verifyUrl }}
            </div> -->
        @endif
    </div>
</body>
</html>
