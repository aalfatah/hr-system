<?php

namespace Database\Seeders;

use App\Enums\DayType;
use App\Enums\SplStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\SplApprovalLog;
use App\Models\SplItem;
use App\Models\SplRequest;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SplSampleSeeder extends Seeder
{
    public function run(): void
    {
        $departments = Department::pluck('id', 'code');
        $users = User::pluck('id', 'email');
        $employees = Employee::pluck('id', 'employee_code');

        // 1. DRAFT — Cutting Regular
        if (! SplRequest::where('spl_number', 'KGI-FO-HR-0001')->exists()) {
            $draft = SplRequest::create([
                'spl_number' => 'KGI-FO-HR-0001',
                'department_id' => $departments['CUTTING'],
                'overtime_date' => '2026-12-08',
                'day_type' => DayType::REGULAR,
                'shift' => 'A',
                'reason' => 'Percepatan pemenuhan PO ekspor kaca temper line A.',
                'status' => SplStatus::DRAFT,
                'created_by' => $users['admin.cutting@kccglass.co.id'],
            ]);

            SplItem::create([
                'spl_request_id' => $draft->id,
                'employee_id' => $employees['100142'],
                'planned_start' => '17:00',
                'planned_end' => '19:00',
                'planned_break_min' => 0,
                'planned_hours' => 2.00,
                'notes' => 'Operator Cutting Line A',
            ]);

            SplApprovalLog::create([
                'spl_request_id' => $draft->id,
                'actor_id' => $users['admin.cutting@kccglass.co.id'],
                'from_status' => null,
                'to_status' => SplStatus::DRAFT,
                'notes' => 'Dokumen SPL dibuat sebagai draft.',
                'ip_address' => '127.0.0.1',
                'acted_at' => now()->subHours(5),
            ]);
        }

        // 2. SUBMITTED — Maintenance Holiday
        if (! SplRequest::where('spl_number', 'KGI-FO-HR-0002')->exists()) {
            $submitted = SplRequest::create([
                'spl_number' => 'KGI-FO-HR-0002',
                'department_id' => $departments['MAINTENANCE'],
                'overtime_date' => '2026-12-12',
                'day_type' => DayType::HOLIDAY,
                'shift' => 'Non-Shift',
                'reason' => 'Overhaul Preventive Maintenance panel utama substation.',
                'status' => SplStatus::SUBMITTED,
                'created_by' => $users['admin.maintenance@kccglass.co.id'],
                'submitted_at' => now()->subHours(3),
            ]);

            SplItem::create([
                'spl_request_id' => $submitted->id,
                'employee_id' => $employees['100701'],
                'planned_start' => '08:00',
                'planned_end' => '17:00',
                'planned_break_min' => 60,
                'planned_hours' => 8.00,
                'notes' => 'Potongan istirahat siang hari libur 60 menit (12:00-13:00).',
            ]);

            SplApprovalLog::insert([
                [
                    'spl_request_id' => $submitted->id,
                    'actor_id' => $users['admin.maintenance@kccglass.co.id'],
                    'from_status' => null,
                    'to_status' => SplStatus::DRAFT->value,
                    'notes' => 'Pembuatan rancangan lembur Maintenance.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subHours(4),
                ],
                [
                    'spl_request_id' => $submitted->id,
                    'actor_id' => $users['admin.maintenance@kccglass.co.id'],
                    'from_status' => SplStatus::DRAFT->value,
                    'to_status' => SplStatus::SUBMITTED->value,
                    'notes' => 'Diajukan ke Manajer Maintenance.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subHours(3),
                ],
            ]);
        }

        // 3. APPROVED_MANAGER — Cutting Ready for HR Verification
        if (! SplRequest::where('spl_number', 'KGI-FO-HR-0003')->exists()) {
            $approved = SplRequest::create([
                'spl_number' => 'KGI-FO-HR-0003',
                'department_id' => $departments['CUTTING'],
                'overtime_date' => '2026-12-07',
                'day_type' => DayType::REGULAR,
                'shift' => 'A',
                'reason' => 'Repair Tooling & Dies Mesin Cutting B.',
                'status' => SplStatus::APPROVED_MANAGER,
                'created_by' => $users['admin.cutting@kccglass.co.id'],
                'submitted_at' => now()->subDay()->subHours(4),
                'manager_approved_by' => $users['manager.cutting@kccglass.co.id'],
                'manager_approved_at' => now()->subDay()->subHours(2),
            ]);

            SplItem::create([
                'spl_request_id' => $approved->id,
                'employee_id' => $employees['100140'],
                'planned_start' => '17:00',
                'planned_end' => '18:30',
                'planned_break_min' => 0,
                'planned_hours' => 1.50,
            ]);

            SplApprovalLog::insert([
                [
                    'spl_request_id' => $approved->id,
                    'actor_id' => $users['admin.cutting@kccglass.co.id'],
                    'from_status' => SplStatus::DRAFT->value,
                    'to_status' => SplStatus::SUBMITTED->value,
                    'notes' => 'Pengajuan SPL repair tooling.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subDay()->subHours(4),
                ],
                [
                    'spl_request_id' => $approved->id,
                    'actor_id' => $users['manager.cutting@kccglass.co.id'],
                    'from_status' => SplStatus::SUBMITTED->value,
                    'to_status' => SplStatus::APPROVED_MANAGER->value,
                    'notes' => 'Disetujui Manajer Cutting.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subDay()->subHours(2),
                ],
            ]);
        }

        // 4. VERIFIED_HR — Immutable finalized record (created before locking to VERIFIED_HR)
        if (! SplRequest::where('spl_number', 'KGI-FO-HR-0004')->exists()) {
            $verified = SplRequest::create([
                'spl_number' => 'KGI-FO-HR-0004',
                'department_id' => $departments['CUTTING'],
                'overtime_date' => '2026-12-06',
                'day_type' => DayType::REGULAR,
                'shift' => 'A',
                'reason' => 'Penyelesaian pengiriman container malam.',
                'status' => SplStatus::APPROVED_MANAGER,
                'created_by' => $users['admin.cutting@kccglass.co.id'],
                'submitted_at' => now()->subDays(2)->subHours(5),
                'manager_approved_by' => $users['manager.cutting@kccglass.co.id'],
                'manager_approved_at' => now()->subDays(2)->subHours(3),
            ]);

            SplItem::create([
                'spl_request_id' => $verified->id,
                'employee_id' => $employees['100218'],
                'planned_start' => '19:00',
                'planned_end' => '23:00',
                'planned_break_min' => 0,
                'planned_hours' => 4.00,
                'actual_start' => '19:00',
                'actual_end' => '23:00',
                'actual_break_min' => 0,
                'actual_hours' => 4.00,
                'calculation_meta_json' => [
                    'overtime_scheme' => 'INDEX',
                    'day_type' => 'REGULAR',
                    'is_cross_midnight' => false,
                    'gross_hours' => '4.00',
                    'break_hours' => '0.00',
                    'raw_net_hours' => '4.00',
                    'actual_hours' => '4.0',
                    'idx_1_5x' => '1.00',
                    'idx_2x' => '3.00',
                    'idx_3x' => '0.00',
                    'idx_4x' => '0.00',
                    'total_index' => '7.50',
                ],
            ]);

            $verified->update([
                'status' => SplStatus::VERIFIED_HR,
                'hr_verified_by' => $users['hr.verifier1@kccglass.co.id'],
                'hr_verified_at' => now()->subDay(),
                'digital_signature_token' => hash('sha256', 'KGI-FO-HR-0004|'.Str::uuid()),
            ]);

            SplApprovalLog::insert([
                [
                    'spl_request_id' => $verified->id,
                    'actor_id' => $users['admin.cutting@kccglass.co.id'],
                    'from_status' => SplStatus::DRAFT->value,
                    'to_status' => SplStatus::SUBMITTED->value,
                    'notes' => 'Diajukan untuk loading malam.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subDays(2)->subHours(5),
                ],
                [
                    'spl_request_id' => $verified->id,
                    'actor_id' => $users['manager.cutting@kccglass.co.id'],
                    'from_status' => SplStatus::SUBMITTED->value,
                    'to_status' => SplStatus::APPROVED_MANAGER->value,
                    'notes' => 'Approved oleh Manager Cutting.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subDays(2)->subHours(3),
                ],
                [
                    'spl_request_id' => $verified->id,
                    'actor_id' => $users['hr.verifier1@kccglass.co.id'],
                    'from_status' => SplStatus::APPROVED_MANAGER->value,
                    'to_status' => SplStatus::VERIFIED_HR->value,
                    'notes' => 'Realisasi sesuai dan terverifikasi HR untuk payroll.',
                    'ip_address' => '127.0.0.1',
                    'acted_at' => now()->subDay(),
                ],
            ]);
        }
    }
}
