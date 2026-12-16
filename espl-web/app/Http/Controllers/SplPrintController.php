<?php

namespace App\Http\Controllers;

use App\Enums\SplStatus;
use App\Models\AppSetting;
use App\Models\SplRequest;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

class SplPrintController extends Controller
{
    public function print(Request $request, SplRequest $splRequest): Response
    {
        $this->authorize('view', $splRequest);

        $splRequest->load([
            'department',
            'creator',
            'orderBy1User',
            'orderBy2User',
            'approvedBy1User',
            'approvedBy2User',
            'managerApprover',
            'rejector',
            'hrVerifier',
            'items.employee',
        ]);

        $token = $splRequest->digital_signature_token
            ?: hash_hmac('sha256', 'PREVIEW|'.$splRequest->spl_number, (string) config('app.key'));

        $verifyUrl = route('spl.verify-signature', ['token' => $token]);

        $renderer = new ImageRenderer(
            new RendererStyle(96, 1),
            new SvgImageBackEnd()
        );
        $qrSvg = (new Writer($renderer))->writeString($verifyUrl);
        $qrDataUri = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);

        $printConfig = AppSetting::printConfig();
        $logoDataUri = $this->toImageDataUri($printConfig['logo_path'] ?? null);

        $signatures = [
            'order_by_1' => $this->toImageDataUri(($splRequest->orderBy1User ?? $splRequest->creator)?->signature_path),
            'order_by_2' => $this->toImageDataUri($splRequest->orderBy2User?->signature_path),
            'approved_by_1' => $this->toImageDataUri(($splRequest->approvedBy1User ?? $splRequest->managerApprover)?->signature_path),
            'approved_by_2' => $this->toImageDataUri(($splRequest->approvedBy2User ?? $splRequest->managerApprover)?->signature_path),
            'hr_verifier' => $this->toImageDataUri($splRequest->hrVerifier?->signature_path),
        ];

        $pdf = Pdf::loadView('pdf.spl-print', [
            'splRequest' => $splRequest,
            'qrDataUri' => $qrDataUri,
            'verifyUrl' => $verifyUrl,
            'printConfig' => $printConfig,
            'logoDataUri' => $logoDataUri,
            'signatures' => $signatures,
        ])->setPaper('a4', 'portrait');

        $filename = $splRequest->spl_number.'.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    private function toImageDataUri(?string $relativePath): ?string
    {
        if (! $relativePath) {
            return null;
        }

        $fullPath = public_path($relativePath);
        if (! File::exists($fullPath)) {
            return null;
        }

        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return 'data:'.$mime.';base64,'.base64_encode(File::get($fullPath));
    }

    public function verifySignature(Request $request, string $token): JsonResponse|Response
    {
        $splRequest = SplRequest::query()
            ->with(['department', 'creator', 'managerApprover', 'hrVerifier', 'items'])
            ->where('digital_signature_token', $token)
            ->where('status', SplStatus::VERIFIED_HR)
            ->first();

        if (! $splRequest) {
            if ($request->expectsJson()) {
                return response()->json([
                    'verified' => false,
                    'message' => 'Token verifikasi digital tidak ditemukan atau SPL belum berstatus VERIFIED_HR.',
                ], 404);
            }

            return response()->view('spl.verify-signature', [
                'verified' => false,
                'splRequest' => null,
                'token' => $token,
                'brandConfig' => AppSetting::printConfig(),
            ], 404);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'verified' => true,
                'spl_number' => $splRequest->spl_number,
                'department' => $splRequest->department?->code,
                'overtime_date' => $splRequest->overtime_date->toDateString(),
                'status' => $splRequest->status->value,
                'ordered_by' => $splRequest->creator?->name,
                'approved_by' => $splRequest->managerApprover?->name,
                'verified_by_hr' => $splRequest->hrVerifier?->name,
                'hr_verified_at' => optional($splRequest->hr_verified_at)->timezone('Asia/Jakarta')->toIso8601String(),
            ]);
        }

        return response()->view('spl.verify-signature', [
            'verified' => true,
            'splRequest' => $splRequest,
            'token' => $token,
            'brandConfig' => AppSetting::printConfig(),
        ], 200);
    }
}
