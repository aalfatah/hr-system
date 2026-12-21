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
        $cuttingSupervisor = User::create([
            'name' => 'Cutting Supervisor Order',
            'email' => 'cutting.spv@kccglass.co.id',
            'password' => 'password123',
            'role' => 'admin_dept',
            'position' => 'Supervisor Cutting',
            'department_id' => $this->cuttingAdmin->department_id,
            'is_active' => true,
        ]);
        $cuttingManager2 = User::create([
            'name' => 'Cutting Manager Level 2',
            'email' => 'cutting.head2@kccglass.co.id',
            'password' => 'password123',
            'role' => 'manager',
            'position' => $this->cuttingManager->position ?: 'Manajer Cutting',
            'department_id' => $this->cuttingAdmin->department_id,
            'is_active' => true,
        ]);

        // Submit SPL where order_by_1 is another user (supervisor) and approved_by_1 & 2 are same-position Managers
        $res = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-15',
                'day_type' => 'REGULAR',
                'reason' => 'Uji approval berurutan ketat',
                'action' => 'submit',
                'order_by_1_user_id' => $cuttingSupervisor->id,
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
            ->assertJsonPath('data.current_approval_step', 'ORDER_BY_1')
            ->assertJsonPath('data.order_by_1_at', null);

        $splId = (int) $res->json('data.id');
        $splModel = \App\Models\SplRequest::with(['department', 'creator', 'orderBy1User', 'approvedBy1User', 'approvedBy2User', 'hrVerifier', 'items.employee'])->findOrFail($splId);

        // Right after submit (before anyone approved), print HTML must show Menunggu & Belum diverifikasi — NOT Telah Disetujui / Verified HR
        $htmlInitial = view('pdf.spl-print', [
            'splRequest' => $splModel,
            'qrDataUri' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
            'signatures' => [
                'order_by_1' => 'data:image/png;base64,SIG_OB1',
                'approved_by_1' => 'data:image/png;base64,SIG_AP1',
                'approved_by_2' => 'data:image/png;base64,SIG_AP2',
                'hr_verifier' => 'data:image/png;base64,SIG_HR',
            ],
        ])->render();
        $this->assertStringNotContainsString('Telah Disetujui', $htmlInitial);
        $this->assertStringNotContainsString('Verified HR', $htmlInitial);
        $this->assertStringNotContainsString('SIG_OB1', $htmlInitial);
        $this->assertStringNotContainsString('SIG_AP1', $htmlInitial);
        $this->assertStringNotContainsString('SIG_AP2', $htmlInitial);
        $this->assertStringNotContainsString('SIG_HR', $htmlInitial);

        // Manager Level 1 CANNOT jump ahead of Supervisor (ORDER_BY_1)
        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/approve")
            ->assertForbidden();

        // Supervisor approves ORDER_BY_1 -> advances to APPROVED_BY_1
        $this->actingAs($cuttingSupervisor)
            ->postJson("/spl/{$splId}/approve")
            ->assertOk()
            ->assertJsonPath('data.current_approval_step', 'APPROVED_BY_1');

        // Manager Level 2 (same role & position!) CANNOT skip Level 1
        $this->actingAs($cuttingManager2)
            ->postJson("/spl/{$splId}/approve")
            ->assertForbidden();

        // Manager Level 1 approves -> advances to APPROVED_BY_2 (still SUBMITTED)
        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.current_approval_step', 'APPROVED_BY_2');

        // Manager Level 1 CANNOT double-approve Level 2
        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/approve")
            ->assertForbidden();

        // Check print HTML midway: OB1 and AP1 show uploaded signatures cleanly without Telah Disetujui text; AP2 and HR still pending
        $splModel->refresh();
        $htmlMid = view('pdf.spl-print', [
            'splRequest' => $splModel,
            'qrDataUri' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
            'signatures' => [
                'order_by_1' => 'data:image/png;base64,SIG_OB1',
                'approved_by_1' => 'data:image/png;base64,SIG_AP1',
                'approved_by_2' => 'data:image/png;base64,SIG_AP2',
                'hr_verifier' => 'data:image/png;base64,SIG_HR',
            ],
        ])->render();
        $this->assertStringContainsString('SIG_OB1', $htmlMid);
        $this->assertStringContainsString('SIG_AP1', $htmlMid);
        $this->assertStringNotContainsString('SIG_AP2', $htmlMid);
        $this->assertStringNotContainsString('SIG_HR', $htmlMid);
        $this->assertStringNotContainsString('Telah Disetujui', $htmlMid);
        $this->assertStringNotContainsString('Verified HR', $htmlMid);

        // Manager Level 2 completes APPROVED_BY_2 -> APPROVED_MANAGER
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

    public function test_super_admin_has_no_department_and_cross_dept_controlled_approvers(): void
    {
        $this->assertNull($this->superAdmin->department_id);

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

        $otherDept = Department::where('id', '!=', $this->cuttingAdmin->department_id)->firstOrFail();
        $otherManager = User::where('department_id', $otherDept->id)->where('role', 'manager')->firstOrFail();
        $otherAdmin = User::where('department_id', $otherDept->id)->where('role', 'admin_dept')->firstOrFail();

        // Super Admin opens create page for Cutting: shows own users + cross-dept Managers, excludes non-approver admins from other depts & super_admin
        $createRes = $this->actingAs($this->superAdmin)
            ->get("/spl/create?department_id={$this->cuttingAdmin->department_id}");
        $createRes->assertOk();
        $createRes->assertSee('Approver Lintas Departemen');
        $createRes->assertSee($otherManager->name);
        $createRes->assertDontSee($otherAdmin->name);

        // Selecting a non-approver admin_dept from another department is STILL rejected
        $emp = Employee::where('employee_code', '100142')->firstOrFail();
        $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-16',
                'day_type' => 'REGULAR',
                'reason' => 'Uji tolak non-approver lintas dept',
                'action' => 'draft',
                'order_by_1_user_id' => $this->cuttingAdmin->id,
                'approved_by_1_user_id' => $otherAdmin->id,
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

        // Many-to-one cross-department approval: Cutting SPL assigns Manager from another department (e.g. Produksi)
        $crossRes = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-17',
                'day_type' => 'REGULAR',
                'reason' => 'Uji many-to-one approver lintas departemen',
                'action' => 'submit',
                'order_by_1_user_id' => $this->cuttingAdmin->id,
                'approved_by_1_user_id' => $otherManager->id,
                'items' => [
                    [
                        'employee_id' => $emp->id,
                        'planned_start' => '17:00',
                        'planned_end' => '19:00',
                    ],
                ],
            ]);

        $crossRes->assertCreated();
        $crossSplId = (int) $crossRes->json('data.id');

        // Unassigned SPL in Cutting stays hidden from otherManager, while assigned SPL is visible & approvable
        $unassignedCuttingSpl = \App\Models\SplRequest::where('department_id', $this->cuttingAdmin->department_id)
            ->where('id', '!=', $crossSplId)
            ->first();
        if ($unassignedCuttingSpl) {
            $this->actingAs($otherManager)->getJson("/spl/{$unassignedCuttingSpl->id}")->assertForbidden();
        }

        $this->actingAs($otherManager)->getJson("/spl/{$crossSplId}")->assertOk();
        $this->actingAs($otherManager)
            ->postJson("/spl/{$crossSplId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'APPROVED_MANAGER');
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

    public function test_draft_show_page_prompts_approval_modal_before_submit(): void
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

        $draftRes = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-17',
                'day_type' => 'REGULAR',
                'reason' => 'Draft SPL sebelum pilih approval line',
                'action' => 'draft',
                'items' => [
                    [
                        'employee_id' => $emp->id,
                        'planned_start' => '17:00',
                        'planned_end' => '19:00',
                    ],
                ],
            ])
            ->assertCreated();

        $splId = (int) $draftRes->json('data.id');

        // Draft detail page renders approval selection modal before submit
        $this->actingAs($this->cuttingAdmin)
            ->get("/spl/{$splId}")
            ->assertOk()
            ->assertSee('submitApprovalModal')
            ->assertSee($this->cuttingManager->name);

        // Submitting Draft with selected approval line updates stage & submits sequentially
        $this->actingAs($this->cuttingAdmin)
            ->postJson("/spl/{$splId}/submit", [
                'order_by_1_user_id' => $this->cuttingAdmin->id,
                'approved_by_1_user_id' => $this->cuttingManager->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.current_approval_step', 'APPROVED_BY_1')
            ->assertJsonPath('data.approved_by_1_user_id', $this->cuttingManager->id);
    }
}
