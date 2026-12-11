<?php

namespace App\Services;

use App\Exceptions\RustEngineUnavailableException;
use App\Exceptions\RustEngineValidationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RustEngineService
{
    private string $baseUrl;

    private string $secret;

    private int $timeoutSeconds;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.rust_engine.url', env('RUST_ENGINE_URL', 'http://127.0.0.1:8081')), '/');
        $this->secret = (string) config('services.rust_engine.secret', env('INTERNAL_API_SECRET', ''));
        $this->timeoutSeconds = max(1, (int) config('services.rust_engine.timeout', 10));
    }

    /**
     * Cek kesehatan service espl-engine (GET /internal/health).
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $response = $this->send('GET', '/internal/health');

        return $response->json() ?? [];
    }

    /**
     * Hitung jam lembur otoritatif via Rust engine (POST /internal/calculate).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws RustEngineValidationException
     * @throws RustEngineUnavailableException
     */
    public function calculate(array $payload): array
    {
        $response = $this->send('POST', '/internal/calculate', $payload);

        if ($response->status() === 422) {
            $body = $response->json() ?? [];
            $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
            $firstMessage = $errors[0]['message']
                ?? $body['message']
                ?? 'Input perhitungan jam lembur tidak valid.';
            $errorCode = $errors[0]['error_code']
                ?? $body['error_code']
                ?? 'INVALID_INPUT';

            Log::warning('Rust engine menolak payload kalkulasi lembur (HTTP 422)', [
                'endpoint' => '/internal/calculate',
                'error_code' => $errorCode,
                'errors' => $errors,
            ]);

            throw new RustEngineValidationException(
                message: (string) $firstMessage,
                errorCode: (string) $errorCode,
                errors: $errors,
                payload: $body,
                uiErrorPopup: (bool) ($body['ui_error_popup'] ?? true),
            );
        }

        if ($response->failed()) {
            $this->logUnexpectedFailure('/internal/calculate', $response);
            throw new RustEngineUnavailableException(
                'Gagal menghitung jam lembur: layanan kalkulasi mengembalikan status '.$response->status().'.'
            );
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            Log::error('Rust engine mengembalikan respons JSON tidak valid pada /internal/calculate', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);
            throw new RustEngineUnavailableException('Respons layanan kalkulasi lembur tidak valid.');
        }

        return $decoded;
    }

    /**
     * Ekspor laporan transaksi lembur .xlsx read-only dari PostgreSQL via Rust engine (POST /internal/export).
     *
     * @param  array<string, mixed>  $filters
     * @return array{bytes: string, filename: string, content_type: string}
     *
     * @throws RustEngineValidationException
     * @throws RustEngineUnavailableException
     */
    public function exportXlsx(array $filters): array
    {
        foreach (['cutoff_year', 'cutoff_month', 'department_id'] as $intKey) {
            if (array_key_exists($intKey, $filters) && $filters[$intKey] !== null && $filters[$intKey] !== '') {
                $filters[$intKey] = (int) $filters[$intKey];
            } else {
                unset($filters[$intKey]);
            }
        }

        return $this->sendExportRequest('/internal/export', $filters);
    }

    /**
     * Ekspor laporan transaksi lembur .xlsx dari data baris pre-fetched (untuk SQLite/non-PostgreSQL)
     * via Rust engine (POST /internal/export-rows).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $metadata
     * @return array{bytes: string, filename: string, content_type: string}
     *
     * @throws RustEngineValidationException
     * @throws RustEngineUnavailableException
     */
    public function exportXlsxFromRows(array $rows, array $metadata): array
    {
        return $this->sendExportRequest('/internal/export-rows', [
            'rows' => array_values($rows),
            'metadata' => $metadata,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{bytes: string, filename: string, content_type: string}
     */
    private function sendExportRequest(string $path, array $payload): array
    {
        $response = $this->send('POST', $path, $payload);

        if ($response->status() === 422) {
            $body = $response->json() ?? [];
            throw new RustEngineValidationException(
                message: (string) ($body['message'] ?? 'Filter export tidak valid.'),
                errorCode: (string) ($body['error_code'] ?? 'INVALID_FILTER'),
                errors: is_array($body['errors'] ?? null) ? $body['errors'] : [],
                payload: $body,
            );
        }

        if ($response->failed()) {
            $this->logUnexpectedFailure($path, $response);
            throw new RustEngineUnavailableException(
                'Gagal menghasilkan file Excel: layanan export mengembalikan status '.$response->status().'.'
            );
        }

        $disposition = (string) ($response->header('Content-Disposition') ?? '');
        $filename = 'SPL-Export.xlsx';
        if (preg_match('/filename="([^"]+)"/', $disposition, $matches) === 1) {
            $filename = basename($matches[1]);
        }

        return [
            'bytes' => $response->body(),
            'filename' => $filename,
            'content_type' => $response->header('Content-Type')
                ?: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders([
                'X-Internal-Secret' => $this->secret,
                'Accept' => 'application/json',
            ])
            ->connectTimeout(5)
            ->timeout($this->timeoutSeconds);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function send(string $method, string $path, ?array $payload = null): Response
    {
        try {
            $request = $this->client();

            return match (strtoupper($method)) {
                'GET' => $request->get($path),
                'POST' => $request->asJson()->post($path, $payload ?? []),
                default => throw new RustEngineUnavailableException("Metode HTTP tidak didukung: {$method}"),
            };
        } catch (ConnectionException $e) {
            Log::error('Koneksi ke Rust espl-engine gagal atau timeout', [
                'method' => $method,
                'url' => $this->baseUrl.$path,
                'timeout_sec' => $this->timeoutSeconds,
                'exception' => $e->getMessage(),
            ]);

            throw new RustEngineUnavailableException(
                'Layanan kalkulasi lembur (espl-engine) sedang tidak aktif atau tidak merespons dalam '.$this->timeoutSeconds.' detik.',
                503,
                $e
            );
        } catch (RequestException $e) {
            Log::error('Kesalahan HTTP saat memanggil Rust espl-engine', [
                'method' => $method,
                'url' => $this->baseUrl.$path,
                'status' => $e->response?->status(),
                'exception' => $e->getMessage(),
            ]);

            throw new RustEngineUnavailableException(
                'Terjadi kegagalan komunikasi internal dengan layanan espl-engine.',
                503,
                $e
            );
        } catch (Throwable $e) {
            Log::error('Error tak terduga saat memanggil Rust espl-engine', [
                'method' => $method,
                'url' => $this->baseUrl.$path,
                'exception' => $e->getMessage(),
            ]);

            throw new RustEngineUnavailableException(
                'Layanan kalkulasi lembur gagal diakses.',
                503,
                $e
            );
        }
    }

    private function logUnexpectedFailure(string $path, Response $response): void
    {
        Log::error('Rust espl-engine mengembalikan respons error tak terduga', [
            'url' => $this->baseUrl.$path,
            'status' => $response->status(),
            'body' => mb_substr($response->body(), 0, 500),
        ]);
    }
}
