<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewCalculationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'exclude_spl_id' => ['nullable', 'integer', 'exists:spl_requests,id'],
            'overtime_date' => ['required', 'date_format:Y-m-d'],
            'day_type' => ['nullable', Rule::in(['REGULAR', 'HOLIDAY'])],
            'items' => ['required', 'array', 'min:1', 'max:16'],
            'items.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'items.*.start_time' => ['required', 'date_format:H:i'],
            'items.*.finish_time' => ['required', 'date_format:H:i'],
            'items.*.break_min' => ['nullable', 'integer', 'min:0', 'max:360'],
            'items.*.is_no_break' => ['nullable', 'boolean'],
            'items.*.has_manual_break_override' => ['nullable', 'boolean'],
        ];
    }
}
