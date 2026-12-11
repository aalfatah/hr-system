<div class="card border">
    <div class="card-header bg-danger text-white fw-bold">
        Preview Kalkulasi Lembur (Asia/Jakarta WIB)
    </div>
    <div class="card-body p-2">
        <table class="table table-sm table-bordered mb-2">
            <thead>
                <tr>
                    <th>ID Karyawan</th>
                    <th>Kategori</th>
                    <th>Gross</th>
                    <th>Break</th>
                    <th>Net Aktual</th>
                    <th>1.5x</th>
                    <th>2x</th>
                    <th>3x</th>
                    <th>4x</th>
                    <th>Total Index</th>
                </tr>
            </thead>
            <tbody>
                @foreach(($preview['items'] ?? []) as $item)
                    @if(!empty($item['valid']))
                        <tr class="{{ !empty($item['submission_blocked']) ? 'table-danger' : '' }}">
                            <td>{{ $item['employee_id'] ?? '-' }}</td>
                            <td>{{ $item['overtime_category'] ?? '-' }}</td>
                            <td>{{ $item['gross_hours'] ?? '0.00' }}</td>
                            <td>{{ $item['break_hours'] ?? '0.00' }}</td>
                            <td class="fw-bold">{{ $item['actual_hours'] ?? '0.0' }}</td>
                            <td>{{ $item['idx_1_5x'] ?? '0.00' }}</td>
                            <td>{{ $item['idx_2x'] ?? '0.00' }}</td>
                            <td>{{ $item['idx_3x'] ?? '0.00' }}</td>
                            <td>{{ $item['idx_4x'] ?? '0.00' }}</td>
                            <td class="fw-bold">{{ $item['total_index'] ?? '0.00' }}</td>
                        </tr>
                    @else
                        <tr class="table-danger">
                            <td colspan="10">
                                <strong>{{ $item['error_code'] ?? 'ERROR' }}:</strong> {{ $item['message'] ?? 'Input tidak valid.' }}
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
</div>
