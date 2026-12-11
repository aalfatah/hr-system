<?php

namespace Tests\Feature;

use App\Enums\SplStatus;
use App\Models\SplRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebUiPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $cuttingAdmin;

    private User $cuttingManager;

    private User $hrVerifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->cuttingAdmin = User::where('email', 'admin.cutting@kccglass.co.id')->firstOrFail();
        $this->cuttingManager = User::where('email', 'manager.cutting@kccglass.co.id')->firstOrFail();
        $this->hrVerifier = User::where('email', 'hr.verifier1@kccglass.co.id')->firstOrFail();
    }

    public function test_login_logout_flow_works_and_blocks_inactive_users(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke Portal e-SPL')
            ->assertSee('css/espl-theme.css');

        $this->post('/login', [
            'email' => $this->cuttingAdmin->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email']);

        $this->post('/login', [
            'email' => $this->cuttingAdmin->email,
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->cuttingAdmin);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->cuttingAdmin->update(['is_active' => false]);
        $this->post('/login', [
            'email' => $this->cuttingAdmin->email,
            'password' => 'password123',
        ])->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_dashboard_and_spl_views_render_correctly_per_role(): void
    {
        $this->actingAs($this->cuttingAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard KPI Lembur')
            ->assertSee('Total Pengajuan SPL')
            ->assertSee('Total Jam Terverifikasi Bulan Berjalan');

        // Form buat SPL hanya untuk admin_dept
        $this->actingAs($this->cuttingAdmin)
            ->get('/spl/create')
            ->assertOk()
            ->assertSee('Ajukan Surat Perintah Lembur');

        $this->actingAs($this->cuttingManager)
            ->get('/spl/create')
            ->assertForbidden();

        $this->actingAs($this->hrVerifier)
            ->get('/spl/create')
            ->assertForbidden();

        // Daftar & detail SPL
        $this->actingAs($this->cuttingAdmin)
            ->get('/spl')
            ->assertOk()
            ->assertSee('KGI-FO-HR-0001');

        $draftSpl = SplRequest::where('spl_number', 'KGI-FO-HR-0001')->firstOrFail();
        $this->actingAs($this->cuttingAdmin)
            ->get("/spl/{$draftSpl->id}")
            ->assertOk()
            ->assertSee('Riwayat Audit Log')
            ->assertSee('Cetak PDF');
    }

    public function test_hr_verification_page_is_restricted_to_hr_verifier(): void
    {
        $this->actingAs($this->cuttingAdmin)
            ->get('/hr/verification')
            ->assertForbidden();

        $this->actingAs($this->cuttingManager)
            ->get('/hr/verification')
            ->assertForbidden();

        $approvedSpl = SplRequest::where('status', SplStatus::APPROVED_MANAGER)->firstOrFail();

        $this->actingAs($this->hrVerifier)
            ->get('/hr/verification?cutoff_year=2026&cutoff_month=12')
            ->assertOk()
            ->assertSee('Verifikasi HR')
            ->assertSee('Export Excel (.xlsx)')
            ->assertSee($approvedSpl->spl_number);

        $this->actingAs($this->hrVerifier)
            ->get("/hr/verification/{$approvedSpl->id}")
            ->assertOk()
            ->assertSee('Verifikasi & Kunci (VERIFIED_HR)');
    }

    public function test_browser_form_submit_redirects_cleanly(): void
    {
        Http::fake([
            '*/internal/calculate' => Http::response([
                'valid' => true,
                'items' => [
                    [
                        'valid' => true,
                        'employee_id' => (string) \App\Models\Employee::where('employee_code', '100408')->firstOrFail()->id,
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

        $emp = \App\Models\Employee::where('employee_code', '100408')->firstOrFail();

        $response = $this->actingAs($this->cuttingAdmin)->post('/spl', [
            'overtime_date' => '2026-12-14',
            'day_type' => 'REGULAR',
            'shift' => 'B',
            'reason' => 'Form browser submit test',
            'action' => 'draft',
            'items' => [
                [
                    'employee_id' => $emp->id,
                    'planned_start' => '17:00',
                    'planned_end' => '19:00',
                    'planned_break_min' => 0,
                    'is_no_break' => '1',
                ],
            ],
        ]);

        $created = SplRequest::where('reason', 'Form browser submit test')->firstOrFail();
        $response->assertRedirect(route('spl.show', $created));
    }

    public function test_all_layout_css_js_and_custom_font_assets_exist_in_public_directory(): void
    {
        $requiredAssets = [
            'css/bootstrap.min.css',
            'css/all.min.css',
            'css/styles.css',
            'css/style.v1.css',
            'css/bootstrap-datepicker.min.css',
            'css/espl-theme.css',
            'js/jquery.min.js',
            'js/bootstrap.bundle.min.js',
            'js/bootstrap-datepicker.min.js',
            'fonts/SIGText-Regular.woff2',
            'fonts/SIGText-Bold.woff',
            'fonts/SIGHeadline-Bold.woff',
            'fonts/fa-solid-900.woff2',
            'fonts/fa-regular-400.woff2',
            'fonts/fa-brands-400.woff2',
        ];

        foreach ($requiredAssets as $relativePath) {
            $this->assertFileExists(
                public_path($relativePath),
                "Aset publik wajib tidak ditemukan: public/{$relativePath}"
            );
        }
    }
}
