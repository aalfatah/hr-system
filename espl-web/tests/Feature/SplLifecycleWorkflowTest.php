<?php

namespace Tests\Feature;

use App\Enums\SplStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\SplRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SplLifecycleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $cuttingAdmin;

    private User $cuttingManager;

    private User $maintManager;

    private User $hrVerifier;

    private Employee $cuttingOperator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->cuttingAdmin = User::where('email', 'admin.cutting@kccglass.co.id')->firstOrFail();
        $this->cuttingManager = User::where('email', 'manager.cutting@kccglass.co.id')->firstOrFail();
        $this->maintManager = User::where('email', 'manager.maintenance@kccglass.co.id')->firstOrFail();
        $this->hrVerifier = User::where('email', 'hr.verifier1@kccglass.co.id')->firstOrFail();
        $this->cuttingOperator = Employee::where('employee_code', '100142')->firstOrFail();
    }

    private function fakeRustCalculation(): void
    {
        Http::fake([
            '*/internal/calculate' => function ($request) {
                $payload = $request->data();
                $dayType = (string) ($payload['day_type'] ?? 'REGULAR');

                $items = collect($payload['items'] ?? [])->map(function (array $item) use ($dayType): array {
                    [$sh, $sm] = array_map('intval', explode(':', (string) $item['start_time']));
                    [$fh, $fm] = array_map('intval', explode(':', (string) $item['finish_time']));
                    $sMin = $sh * 60 + $sm;
                    $fMin = $fh * 60 + $fm;
                    $fAdj = $fMin < $sMin ? $fMin + 1440 : $fMin;
                    $actualHours = floor((($fAdj - $sMin) / 60) * 2) / 2;

                    $hrsStr = number_format($actualHours, 1, '.', '');
                    $idx15 = $dayType === 'REGULAR' ? min($actualHours, 1.0) : 0.0;
                    $idx2 = $dayType === 'REGULAR' ? max(0.0, $actualHours - 1.0) : min($actualHours, 8.0);
                    $tot = $idx15 * 1.5 + $idx2 * 2.0;

                    return [
                        'valid' => true,
                        'employee_id' => $item['employee_id'],
                        'overtime_date' => $item['overtime_date'],
                        'day_type' => $dayType,
                        'overtime_scheme' => $item['overtime_scheme'],
                        'overtime_category' => $item['overtime_scheme'].'_'.$dayType,
                        'overtime_category_label' => 'Simulated Rust Calc',
                        'cutoff_period' => [
                            'start_date' => '2026-11-16',
                            'end_date' => '2026-12-15',
                            'display_range' => '16/11/2026 - 15/12/2026',
                            'period_year' => 2026,
                            'period_month' => 12,
                        ],
                        'is_cross_midnight' => false,
                        'gross_hours' => number_format($actualHours, 2, '.', ''),
                        'break_hours' => '0.00',
                        'raw_net_hours' => number_format($actualHours, 2, '.', ''),
                        'actual_hours' => $hrsStr,
                        'idx_1_5x' => number_format($idx15, 2, '.', ''),
                        'idx_2x' => number_format($idx2, 2, '.', ''),
                        'idx_3x' => '0.00',
                        'idx_4x' => '0.00',
                        'total_index' => number_format($tot, 2, '.', ''),
                        'hourly_rate' => '0.00',
                        'estimated_cost' => '0.00',
                        'accumulated_hours' => $hrsStr,
                        'quota_exceeded' => false,
                        'submission_blocked' => false,
                        'warnings' => [],
                    ];
                })->all();

                $sumActual = collect($items)->sum(fn (array $i): float => (float) $i['actual_hours']);

                return Http::response([
                    'valid' => true,
                    'timezone' => 'Asia/Jakarta',
                    'ui_error_popup' => false,
                    'items' => $items,
                    'errors' => [],
                    'summary' => [
                        'total_items' => count($items),
                        'valid_items' => count($items),
                        'invalid_items' => 0,
                        'has_blocking_errors' => false,
                        'sum_gross_hours' => number_format($sumActual, 2, '.', ''),
                        'sum_break_hours' => '0.00',
                        'sum_actual_hours' => number_format($sumActual, 1, '.', ''),
                        'sum_total_index' => '5.50',
                    ],
                ], 200);
            },
        ]);
    }

    public function test_preview_endpoint_supports_both_json_and_htmx_html(): void
    {
        $this->fakeRustCalculation();

        $payload = [
            'overtime_date' => '2026-12-10',
            'day_type' => 'REGULAR',
            'items' => [
                [
                    'employee_id' => $this->cuttingOperator->id,
                    'start_time' => '17:00',
                    'finish_time' => '20:00',
                    'break_min' => 0,
                    'is_no_break' => true,
                ],
            ],
        ];

        $jsonRes = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl/preview-calculate', $payload);

        $jsonRes->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('data.items.0.actual_hours', '3.0');

        $htmxRes = $this->actingAs($this->cuttingAdmin)
            ->withHeader('HX-Request', 'true')
            ->post('/spl/preview-calculate', $payload);

        $htmxRes->assertOk()
            ->assertSee('Preview Kalkulasi Lembur')
            ->assertSee('INDEX_REGULAR');
    }

    public function test_full_e_spl_lifecycle_create_reject_revise_approve_verify_print_and_export(): void
    {
        $this->fakeRustCalculation();

        // 1. Admin Dept simpan DRAFT
        $storeRes = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-10',
                'day_type' => 'REGULAR',
                'shift' => 'A',
                'reason' => 'Percepatan pemenuhan order glass line A',
                'action' => 'draft',
                'items' => [
                    [
                        'employee_id' => $this->cuttingOperator->id,
                        'planned_start' => '17:00',
                        'planned_end' => '20:00',
                        'planned_break_min' => 0,
                        'is_no_break' => true,
                    ],
                ],
            ]);

        $storeRes->assertCreated()
            ->assertJsonPath('data.status', 'DRAFT')
            ->assertJsonPath('data.items.0.planned_hours', '3.00');

        $splId = (int) $storeRes->json('data.id');

        // 2. Anti-duplikasi jam sama di tanggal sama harus ditolak dengan pop-up error 422
        $dupRes = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-10',
                'day_type' => 'REGULAR',
                'reason' => 'Duplikasi jam yang sama',
                'items' => [
                    [
                        'employee_id' => $this->cuttingOperator->id,
                        'planned_start' => '17:00',
                        'planned_end' => '20:00',
                    ],
                ],
            ]);

        $dupRes->assertStatus(422)
            ->assertJsonPath('error_code', 'DUPLICATE_OVERTIME_SLOT')
            ->assertJsonPath('ui_error_popup', true);

        // 3. Admin Dept submit SPL
        $this->actingAs($this->cuttingAdmin)
            ->postJson("/spl/{$splId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        // 4. Manager departemen lain diblokir (403)
        $this->actingAs($this->maintManager)
            ->postJson("/spl/{$splId}/approve")
            ->assertForbidden();

        // 5. Manager Cutting reject wajib menyertakan catatan
        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/reject", ['notes' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['notes']);

        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/reject", ['notes' => 'Mohon sesuaikan jam mulai ke 17:30.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'REJECTED');

        // 6. Admin Dept revisi dan submit ulang saat status REJECTED
        $this->actingAs($this->cuttingAdmin)
            ->putJson("/spl/{$splId}", [
                'overtime_date' => '2026-12-10',
                'day_type' => 'REGULAR',
                'shift' => 'A',
                'reason' => 'Revisi jam lembur line A',
                'action' => 'submit',
                'items' => [
                    [
                        'employee_id' => $this->cuttingOperator->id,
                        'planned_start' => '17:30',
                        'planned_end' => '20:30',
                        'planned_break_min' => 0,
                        'is_no_break' => true,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        // 7. Manager approve -> APPROVED_MANAGER
        $this->actingAs($this->cuttingManager)
            ->postJson("/spl/{$splId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'APPROVED_MANAGER');

        // 8. Verifikasi HR mengisi jam realisasi & mengunci -> VERIFIED_HR
        $spl = SplRequest::with('items')->findOrFail($splId);
        $itemId = $spl->items->firstOrFail()->id;

        $verifyRes = $this->actingAs($this->hrVerifier)
            ->postJson("/spl/{$splId}/verify", [
                'notes' => 'Sesuai mesin absensi finger.',
                'items' => [
                    [
                        'spl_item_id' => $itemId,
                        'actual_start' => '17:30',
                        'actual_end' => '20:00',
                        'actual_break_min' => 0,
                        'is_no_break' => true,
                    ],
                ],
            ]);

        $verifyRes->assertOk()
            ->assertJsonPath('data.status', 'VERIFIED_HR')
            ->assertJsonPath('data.items.0.actual_hours', '2.50');

        $token = (string) $verifyRes->json('data.digital_signature_token');
        $this->assertNotEmpty($token);

        // 9. Semua role tidak dapat memodifikasi setelah VERIFIED_HR
        $this->actingAs($this->cuttingAdmin)
            ->putJson("/spl/{$splId}", [
                'overtime_date' => '2026-12-10',
                'reason' => 'Coba ubah paksa',
                'items' => [['employee_id' => $this->cuttingOperator->id, 'planned_start' => '17:00', 'planned_end' => '18:00']],
            ])
            ->assertForbidden();

        $this->actingAs($this->hrVerifier)
            ->postJson("/spl/{$splId}/verify", [
                'items' => [['spl_item_id' => $itemId, 'actual_start' => '17:30', 'actual_end' => '20:00']],
            ])
            ->assertForbidden();

        // 10. Audit log lengkap tercatat
        $spl->refresh();
        $this->assertGreaterThanOrEqual(6, $spl->approvalLogs()->count());

        // 11. Cetak PDF DomPDF + verifikasi token QR digital
        $pdfRes = $this->actingAs($this->cuttingAdmin)
            ->get("/spl/{$splId}/print");

        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        $this->getJson("/verify/{$token}")
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('spl_number', $spl->spl_number)
            ->assertJsonPath('status', 'VERIFIED_HR');

        // HTML QR Scan response (browser / HP tanpa login)
        $this->get("/verify/{$token}")
            ->assertOk()
            ->assertSee('DOKUMEN e-SPL SAH')
            ->assertSee($spl->spl_number);

        $this->get('/verify/invalid-token-xyz')
            ->assertStatus(404)
            ->assertSee('DOKUMEN BELUM TERVERIFIKASI');
    }

    public function test_hr_export_streams_xlsx_only_for_hr_verifier(): void
    {
        $fakeXlsx = "PK\x03\x04exported-bytes";

        Http::fake([
            '*/internal/export' => Http::response($fakeXlsx, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="SPL - CUTTING.xlsx"',
            ]),
            '*/internal/export-rows' => Http::response($fakeXlsx, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="SPL - CUTTING.xlsx"',
            ]),
        ]);

        // Non-HR ditolak
        $this->actingAs($this->cuttingAdmin)
            ->post('/hr/export', ['cutoff_year' => 2026, 'cutoff_month' => 12])
            ->assertForbidden();

        $this->actingAs($this->cuttingManager)
            ->post('/hr/export', ['cutoff_year' => 2026, 'cutoff_month' => 12])
            ->assertForbidden();

        // HR Verifier sukses download stream .xlsx
        $res = $this->actingAs($this->hrVerifier)
            ->post('/hr/export', ['cutoff_year' => 2026, 'cutoff_month' => 12]);

        $res->assertOk();
        $this->assertSame($fakeXlsx, $res->getContent());
        $this->assertStringContainsString('spreadsheetml', (string) $res->headers->get('Content-Type'));
    }

    public function test_store_returns_503_gracefully_when_rust_engine_is_offline(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection refused');
        });

        $initialCount = SplRequest::count();

        $res = $this->actingAs($this->cuttingAdmin)
            ->postJson('/spl', [
                'overtime_date' => '2026-12-11',
                'day_type' => 'REGULAR',
                'reason' => 'Test engine mati',
                'items' => [
                    [
                        'employee_id' => $this->cuttingOperator->id,
                        'planned_start' => '17:00',
                        'planned_end' => '19:00',
                    ],
                ],
            ]);

        $res->assertStatus(503)
            ->assertJsonPath('error_code', 'RUST_ENGINE_UNAVAILABLE')
            ->assertJsonPath('ui_error_popup', true);

        $this->assertSame($initialCount, SplRequest::count());
    }
}
