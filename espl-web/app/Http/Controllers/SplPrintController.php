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
        $logoDataUri = null;
        if (! empty($printConfig['logo_path'])) {
            $fullLogoPath = public_path($printConfig['logo_path']);
            if (File::exists($fullLogoPath)) {
                $ext = strtolower(pathinfo($fullLogoPath, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'svg' => 'image/svg+xml',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'webp' => 'image/webp',
                    default => 'image/png',
                };
                $logoDataUri = 'data:'.$mime.';base64,'.base64_encode(File::get($fullLogoPath));
            }
        }

        $pdf = Pdf::loadView('pdf.spl-print', [
            'splRequest' => $splRequest,
            'qrDataUri' => $qrDataUri,
            'verifyUrl' => $verifyUrl,
            'printConfig' => $printConfig,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'portrait');

        $filename = $splRequest->spl_number.'.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    public function verifySignature(string $token): JsonResponse
    {
        $splRequest = SplRequest::query()
            ->with(['department', 'creator', 'managerApprover', 'hrVerifier'])
            ->where('digital_signature_token', $token)
            ->where('status', SplStatus::VERIFIED_HR)
            ->first();

        if (! $splRequest) {
            return response()->json([
                'verified' => false,
                'message' => 'Token verifikasi digital tidak ditemukan atau SPL belum berstatus VERIFIED_HR.',
            ], 404);
        }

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
}
