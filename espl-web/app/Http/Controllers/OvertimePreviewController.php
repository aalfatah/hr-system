<?php

namespace App\Http\Controllers;

use App\Http\Requests\PreviewCalculationRequest;
use App\Models\Employee;
use App\Services\SplWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class OvertimePreviewController extends Controller
{
    public function __construct(
        private readonly SplWorkflowService $workflow
    ) {}

    /**
     * Endpoint AJAX/HTMX preview kalkulasi jam lembur real-time via Rust engine.
     */
    public function __invoke(PreviewCalculationRequest $request): JsonResponse|Response
    {
        $user = $request->user();
        $validated = $request->validated();
        $overtimeDate = (string) $validated['overtime_date'];
        $excludeSplId = isset($validated['exclude_spl_id']) ? (int) $validated['exclude_spl_id'] : null;

        // Isolasi departemen ketat: cegah Admin Dept mem-preview karyawan departemen lain
        if (! $user->isSuperAdmin() && ! $user->isHrVerifier()) {
            $empIds = array_values(array_unique(array_map(
                fn (array $item): int => (int) $item['employee_id'],
                $validated['items']
            )));

            $validCount = Employee::query()
                ->where('department_id', $user->department_id)
                ->whereIn('id', $empIds)
                ->count();

            if ($validCount !== count($empIds)) {
                throw ValidationException::withMessages([
                    'items' => ['Anda hanya dapat menghitung lembur karyawan milik departemen Anda sendiri.'],
                ]);
            }
        }

        $this->workflow->assertNoTimeConflicts($overtimeDate, $validated['items'], $excludeSplId);

        $calculation = $this->workflow->calculateWithRust(
            overtimeDate: $overtimeDate,
            dayType: $validated['day_type'] ?? null,
            rawItems: $validated['items'],
            excludeSplId: $excludeSplId,
            failOnBlockingWarnings: false,
        );

        $enginePayload = $calculation['engine_response'];

        if ($request->header('HX-Request')) {
            return response()->view('partials.preview-calculation', [
                'preview' => $enginePayload,
            ]);
        }

        return response()->json([
            'valid' => true,
            'data' => $enginePayload,
        ]);
    }
}
