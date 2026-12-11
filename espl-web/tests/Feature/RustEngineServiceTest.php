<?php

namespace Tests\Feature;

use App\Exceptions\RustEngineUnavailableException;
use App\Exceptions\RustEngineValidationException;
use App\Services\RustEngineService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class RustEngineServiceTest extends TestCase
{
    public function test_calculate_sends_x_internal_secret_and_returns_decoded_payload(): void
    {
        config([
            'services.rust_engine.url' => 'http://127.0.0.1:8081',
            'services.rust_engine.secret' => 'test-secret-123',
            'services.rust_engine.timeout' => 10,
        ]);

        Http::fake([
            'http://127.0.0.1:8081/internal/calculate' => Http::response([
                'valid' => true,
                'timezone' => 'Asia/Jakarta',
                'items' => [
                    [
                        'valid' => true,
                        'employee_id' => '1',
                        'actual_hours' => '3.5',
                        'total_index' => '6.50',
                    ],
                ],
                'errors' => [],
                'summary' => ['sum_actual_hours' => '3.5'],
            ], 200),
        ]);

        $service = new RustEngineService();
        $result = $service->calculate([
            'overtime_date' => '2026-12-08',
            'items' => [],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('3.5', $result['items'][0]['actual_hours']);

        Http::assertSent(function (HttpClientRequest $req): bool {
            return $req->url() === 'http://127.0.0.1:8081/internal/calculate'
                && $req->hasHeader('X-Internal-Secret', 'test-secret-123');
        });
    }

    public function test_calculate_throws_validation_exception_and_logs_warning_on_422(): void
    {
        Http::fake([
            '*/internal/calculate' => Http::response([
                'valid' => false,
                'ui_error_popup' => true,
                'errors' => [
                    [
                        'error_code' => 'INVALID_TIME_RANGE',
                        'message' => 'Jam mulai dan jam selesai tidak boleh sama pada tanggal yang sama.',
                    ],
                ],
            ], 422),
        ]);

        Log::spy();

        $service = new RustEngineService();

        try {
            $service->calculate(['items' => []]);
            $this->fail('Expected RustEngineValidationException');
        } catch (RustEngineValidationException $e) {
            $this->assertSame('INVALID_TIME_RANGE', $e->errorCode);
            $this->assertTrue($e->uiErrorPopup);
            $this->assertStringContainsString('tidak boleh sama', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_connection_failure_logs_error_and_throws_unavailable_exception(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection refused to 127.0.0.1:8081');
        });

        Log::spy();

        $service = new RustEngineService();

        try {
            $service->health();
            $this->fail('Expected RustEngineUnavailableException');
        } catch (RustEngineUnavailableException $e) {
            $this->assertSame(503, $e->getCode());
            $this->assertStringContainsString('espl-engine', $e->getMessage());
        }

        Log::shouldHaveReceived('error')->once();
    }

    public function test_export_xlsx_returns_binary_stream_and_sanitized_filename(): void
    {
        $fakeZipBytes = "PK\x03\x04fake-xlsx-content";

        Http::fake([
            '*/internal/export' => Http::response($fakeZipBytes, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="SPL - CUTTING.xlsx"',
            ]),
        ]);

        $service = new RustEngineService();
        $export = $service->exportXlsx(['department_id' => 1]);

        $this->assertSame($fakeZipBytes, $export['bytes']);
        $this->assertSame('SPL - CUTTING.xlsx', $export['filename']);
    }
}
