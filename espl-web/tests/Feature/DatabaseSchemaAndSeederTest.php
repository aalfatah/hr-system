<?php

namespace Tests\Feature;

use App\Enums\DayType;
use App\Enums\OvertimeScheme;
use App\Enums\SplStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\SplApprovalLog;
use App\Models\SplItem;
use App\Models\SplRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class DatabaseSchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_timezone_is_locked_to_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_database_seeder_populates_departments_three_accounts_per_role_employees_holidays_and_spls(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('departments', 3);
        $this->assertDatabaseCount('users', 10);
        $this->assertSame(1, User::where('role', UserRole::SUPER_ADMIN)->count());
        $this->assertSame(3, User::where('role', UserRole::ADMIN_DEPT)->count());
        $this->assertSame(3, User::where('role', UserRole::MANAGER)->count());
        $this->assertSame(3, User::where('role', UserRole::HR_VERIFIER)->count());

        $this->assertGreaterThanOrEqual(10, Employee::count());
        $this->assertGreaterThanOrEqual(5, Holiday::count());
        $this->assertSame(4, SplRequest::count());

        $verifiedSpl = SplRequest::with(['items.employee', 'approvalLogs.actor', 'department', 'creator'])
            ->where('spl_number', 'KGI-FO-HR-0004')
            ->firstOrFail();

        $this->assertSame(SplStatus::VERIFIED_HR, $verifiedSpl->status);
        $this->assertSame(DayType::REGULAR, $verifiedSpl->day_type);
        $this->assertCount(1, $verifiedSpl->items);
        $this->assertSame(OvertimeScheme::INDEX, $verifiedSpl->items->first()->employee->overtime_scheme);
        $this->assertSame('7.50', $verifiedSpl->items->first()->calculation_meta_json['total_index']);
        $this->assertCount(3, $verifiedSpl->approvalLogs);
    }

    public function test_visible_to_scope_isolates_department_users_and_exposes_all_for_hr_verifier(): void
    {
        $this->seed(DatabaseSeeder::class);

        $cuttingAdmin = User::where('email', 'admin.cutting@kccglass.co.id')->firstOrFail();
        $maintenanceManager = User::where('email', 'manager.maintenance@kccglass.co.id')->firstOrFail();
        $hrVerifier = User::where('email', 'hr.verifier1@kccglass.co.id')->firstOrFail();

        $this->assertSame(3, SplRequest::visibleTo($cuttingAdmin)->count());
        $this->assertSame(1, SplRequest::visibleTo($maintenanceManager)->count());
        $this->assertSame(4, SplRequest::visibleTo($hrVerifier)->count());
    }

    public function test_verified_hr_spl_and_audit_logs_are_immutable_at_model_layer(): void
    {
        $this->seed(DatabaseSeeder::class);

        $verifiedSpl = SplRequest::where('status', SplStatus::VERIFIED_HR)->firstOrFail();
        $employee = Employee::firstOrFail();
        $item = $verifiedSpl->items()->firstOrFail();
        $log = $verifiedSpl->approvalLogs()->firstOrFail();

        try {
            $verifiedSpl->update(['reason' => 'Tampered reason']);
            $this->fail('Expected LogicException when updating VERIFIED_HR SplRequest.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('VERIFIED_HR', $e->getMessage());
        }

        try {
            $verifiedSpl->delete();
            $this->fail('Expected LogicException when deleting VERIFIED_HR SplRequest.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('VERIFIED_HR', $e->getMessage());
        }

        try {
            SplItem::create([
                'spl_request_id' => $verifiedSpl->id,
                'employee_id' => $employee->id,
                'planned_start' => '17:00',
                'planned_end' => '18:00',
                'planned_break_min' => 0,
                'planned_hours' => 1.00,
            ]);
            $this->fail('Expected LogicException when adding SplItem to VERIFIED_HR SplRequest.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('VERIFIED_HR', $e->getMessage());
        }

        try {
            $item->update(['actual_hours' => 9.00]);
            $this->fail('Expected LogicException when updating SplItem of VERIFIED_HR SplRequest.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('VERIFIED_HR', $e->getMessage());
        }

        try {
            $log->update(['notes' => 'Modified log']);
            $this->fail('Expected LogicException when modifying SplApprovalLog.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }
}
