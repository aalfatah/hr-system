<?php

namespace Tests\Feature;

use App\Enums\SplStatus;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ShiftSchedule;
use App\Models\SplRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminAndShiftFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $cuttingAdmin;

    private User $cuttingManager;

    private User $hrVerifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->superAdmin = User::where('email', 'super.admin@kccglass.co.id')->firstOrFail();
        $this->cuttingAdmin = User::where('email', 'admin.cutting@kccglass.co.id')->firstOrFail();
        $this->cuttingManager = User::where('email', 'manager.cutting@kccglass.co.id')->firstOrFail();
        $this->hrVerifier = User::where('email', 'hr.verifier1@kccglass.co.id')->firstOrFail();
    }

    public function test_super_admin_can_manage_departments_users_and_granular_checkbox_permissions(): void
    {
        // Non-super-admin blocked
        $this->actingAs($this->cuttingAdmin)->get('/admin/departments')->assertForbidden();
        $this->actingAs($this->cuttingAdmin)->get('/admin/users')->assertForbidden();
        $this->actingAs($this->cuttingAdmin)->get('/admin/settings')->assertForbidden();

        // Create Department
        $this->actingAs($this->superAdmin)
            ->post('/admin/departments', [
                'code' => 'PACKING',
                'name' => 'Packing & Dispatch',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $packing = Department::where('code', 'PACKING')->firstOrFail();

        // Create User with custom checkbox permissions
        $this->actingAs($this->superAdmin)
            ->post('/admin/users', [
                'name' => 'Custom Operator Admin',
                'email' => 'custom.packing@kccglass.co.id',
                'role' => UserRole::ADMIN_DEPT->value,
                'department_id' => $packing->id,
                'position' => 'Packing Admin',
                'password' => 'secret123',
                'is_active' => '1',
                'permissions' => ['spl.view', 'spl.create', 'shift.manage'],
            ])
            ->assertRedirect();

        $createdUser = User::where('email', 'custom.packing@kccglass.co.id')->firstOrFail();
        $this->assertTrue($createdUser->hasPermission('shift.manage'));
        $this->assertFalse($createdUser->hasPermission('spl.edit'));

        // Super admin still cannot mutate VERIFIED_HR
        $verified = SplRequest::where('status', SplStatus::VERIFIED_HR)->firstOrFail();
        $this->assertFalse($this->superAdmin->can('update', $verified));
        $this->assertFalse($this->superAdmin->can('delete', $verified));
        $this->assertFalse($this->superAdmin->can('verify', $verified));
    }

    public function test_logo_upload_size_and_subtitle_settings_reflect_in_pdf_print(): void
    {
        $svgLogo = UploadedFile::fake()->createWithContent(
            'kcc-logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="40"><rect width="100" height="40" fill="#1a4298"/></svg>'
        );

        $this->actingAs($this->superAdmin)
            ->post('/admin/settings', [
                'company_name' => 'PT. KCC GLASS INDONESIA',
                'company_subtitle' => 'PLANT KARAWANG',
                'show_logo_subtitle' => '0',
                'logo_height_px' => 64,
                'logo_width_px' => 240,
                'logo_file' => $svgLogo,
            ])
            ->assertRedirect();

        $cfg = AppSetting::printConfig();
        $this->assertFalse($cfg['show_logo_subtitle']);
        $this->assertSame(64, $cfg['logo_height_px']);
        $this->assertNotEmpty($cfg['logo_path']);

        // Clean up uploaded fake file after verifying
        if ($cfg['logo_path'] && file_exists(public_path($cfg['logo_path']))) {
            @unlink(public_path($cfg['logo_path']));
        }
    }

    public function test_shift_schedule_manual_and_csv_import_respect_department_isolation(): void
    {
        $cuttingEmp = Employee::where('employee_code', '100142')->firstOrFail();
        $maintEmp = Employee::where('employee_code', '100701')->firstOrFail();

        // Admin Cutting cannot set shift for Maintenance employee
        $this->actingAs($this->cuttingAdmin)
            ->post('/shifts', [
                'employee_id' => $maintEmp->id,
                'shift_date' => '2026-12-10',
                'shift_code' => 'B',
            ])
            ->assertForbidden();

        // Admin Cutting can set shift for Cutting employee
        $this->actingAs($this->cuttingAdmin)
            ->post('/shifts', [
                'employee_id' => $cuttingEmp->id,
                'shift_date' => '2026-12-10',
                'shift_code' => 'B',
                'start_time' => '15:00',
                'end_time' => '23:00',
                'sync_default_shift' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('shift_schedules', [
            'employee_id' => $cuttingEmp->id,
            'shift_code' => 'B',
        ]);
        $this->assertSame('B', $cuttingEmp->fresh()->group_shift);

        // CSV Import skips Maintenance employee when imported by Cutting Admin
        $csv = UploadedFile::fake()->createWithContent(
            'shifts.csv',
            "NIK,Tanggal,Shift,Jam_Mulai,Jam_Selesai,Catatan\n"
            ."100142,2026-12-11,C,23:00,07:00,Night\n"
            ."100701,2026-12-11,A,07:00,16:00,IgnoredCrossDept\n"
        );

        $this->actingAs($this->cuttingAdmin)
            ->post('/shifts/import', ['csv_file' => $csv])
            ->assertRedirect();

        $this->assertDatabaseHas('shift_schedules', [
            'employee_id' => $cuttingEmp->id,
            'shift_code' => 'C',
        ]);
        $this->assertSame(0, ShiftSchedule::where('employee_id', $maintEmp->id)->count());
    }

    public function test_optional_multi_stage_approval_advances_and_renders_dynamically_in_pdf(): void
    {
        Http::fake([
            '*/internal/calculate' => Http::response([
                'valid' => true,
                'items' => [
                    [
                        'valid' => true,
                        'employee_id' => (string) Employee::where('employee_code', '100142')->firstOrFail()->id,
                        'day_type' => 'REGULAR',
                        'actual_hours' => '2.0',
                        'total_index' => '3.50',
                        'submission_blocked' => false,
                        'warnings' => [],
                    ],
                ],
                'errors' => [],
                'summary' => ['sum_actual_hours' => '2.0'],
            ], 200),
        ]);

        $emp = Employee::where('employee_code', '100142')->firstOrFail();
        $cuttingManager2 = User::create([
            'name' => 'Cutting Dept Head 2',
            'email' => 'cutting.head2@kccglass.co.id',
            'password' => 'password123',
            'role' => 'manager',
            'position' => 'Dept Head Cutting',
            'department_id' => $this->cuttingAdmin->department_id,
            'is_active' => true,
        ]);

        // Submit SPL with optional Level 2 approver (approved_by_2) within same department
        $res = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-15',
                'day_type' => 'REGULAR',
                'reason' => 'Uji approval opsional 2 level',
                'action' => 'submit',
                'order_by_1_user_id' => $this->cuttingAdmin->id,
                'approved_by_1_user_id' => $this->cuttingManager->id,
                'approved_by_2_user_id' => $cuttingManager2->id,
                'items' => [
                    [
                        'employee_id' => $emp->id,
                        'planned_start' => '17:00',
                        'planned_end' => '19:00',
                    ],
                ],
            ]);

        $res->assertCreated()
            ->assertJsonPath('data.current_approval_step', 'APPROVED_BY_1');

        $splId = (int) $res->json('data.id');

        // Manager approves Level 1 -> advances to APPROVED_BY_2 (still SUBMITTED)
        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.current_approval_step', 'APPROVED_BY_2');

        // Level 2 approver completes Level 2 -> APPROVED_MANAGER
        $this->actingAs($cuttingManager2)
            ->postJson("/spl/{$splId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'APPROVED_MANAGER')
            ->assertJsonPath('data.current_approval_step', 'COMPLETED');

        // Print PDF renders cleanly with dynamic columns
        $pdf = $this->actingAs($this->cuttingAdmin)->get("/spl/{$splId}/print");
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_super_admin_has_no_department_and_approvers_are_department_scoped(): void
    {
        $this->assertNull($this->superAdmin->department_id);

        $maintDept = Department::where('id', '!=', $this->cuttingAdmin->department_id)->firstOrFail();
        $maintManager = User::where('department_id', $maintDept->id)->where('role', 'manager')->firstOrFail();

        // Super Admin opens create page scoped to Maintenance department
        $createRes = $this->actingAs($this->superAdmin)
            ->get("/spl/create?department_id={$maintDept->id}");
        $createRes->assertOk();
        $createRes->assertSee($maintManager->name);
        $createRes->assertDontSee($this->cuttingManager->name);

        // Selecting an approver from another department is rejected
        $emp = Employee::where('employee_code', '100142')->firstOrFail();
        $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-16',
                'day_type' => 'REGULAR',
                'reason' => 'Uji isolasi approver',
                'action' => 'draft',
                'order_by_1_user_id' => $this->cuttingAdmin->id,
                'approved_by_1_user_id' => $maintManager->id,
                'items' => [
                    [
                        'employee_id' => $emp->id,
                        'planned_start' => '17:00',
                        'planned_end' => '19:00',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['approved_by_1_user_id']);
    }

    public function test_navbar_and_login_logo_upload_and_hr_excel_export_with_string_cutoff(): void
    {
        $svgLogo = UploadedFile::fake()->createWithContent(
            'brand.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40"><rect width="120" height="40" fill="#1a4298"/></svg>'
        );
        $svgLogin = UploadedFile::fake()->createWithContent(
            'login.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="140" height="50"><rect width="140" height="50" fill="#ffffff"/></svg>'
        );

        $this->actingAs($this->superAdmin)
            ->post('/admin/settings', [
                'company_name' => 'PT. KCC GLASS INDONESIA',
                'company_subtitle' => 'PLANT KARAWANG',
                'show_logo_subtitle' => '1',
                'logo_height_px' => 52,
                'logo_width_px' => 180,
                'navbar_logo_file' => $svgLogo,
                'navbar_logo_height_px' => 38,
                'login_logo_file' => $svgLogin,
                'login_logo_height_px' => 56,
            ])
            ->assertRedirect();

        $cfg = AppSetting::printConfig();
        $this->assertNotEmpty($cfg['navbar_logo_path']);
        $this->assertNotEmpty($cfg['login_logo_path']);
        $this->assertSame(38, $cfg['navbar_logo_height_px']);
        $this->assertSame(56, $cfg['login_logo_height_px']);

        auth()->logout();
        $this->get('/login')
            ->assertOk()
            ->assertSee($cfg['login_logo_path']);

        foreach (['navbar_logo_path', 'login_logo_path'] as $key) {
            if (! empty($cfg[$key]) && file_exists(public_path($cfg[$key]))) {
                @unlink(public_path($cfg[$key]));
            }
        }

        Http::fake([
            '*/internal/export-rows' => Http::response(
                "PK\x03\x04fake-xlsx-binary",
                200,
                [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="SPL-Export_2026-12-09_ALL.xlsx"',
                ]
            ),
        ]);

        $hr = User::where('role', 'hr_verifier')->firstOrFail();
        $exportRes = $this->actingAs($hr)
            ->post('/hr/export', [
                'cutoff_year' => '2026',
                'cutoff_month' => '12',
                'status' => 'ALL',
            ]);

        $exportRes->assertOk();
        $this->assertStringStartsWith("PK\x03\x04", $exportRes->getContent());
    }
}
