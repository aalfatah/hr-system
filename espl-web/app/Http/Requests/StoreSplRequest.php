<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSplRequest extends FormRequest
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
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'overtime_date' => ['required', 'date_format:Y-m-d'],
            'day_type' => ['nullable', Rule::in(['REGULAR', 'HOLIDAY'])],
            'shift' => ['nullable', 'string', 'max:32'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'action' => ['nullable', Rule::in(['draft', 'submit'])],
            'order_by_1_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'order_by_2_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'approved_by_1_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'approved_by_2_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1', 'max:16'],
            'items.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'items.*.planned_start' => ['required', 'date_format:H:i'],
            'items.*.planned_end' => ['required', 'date_format:H:i'],
            'items.*.planned_break_min' => ['nullable', 'integer', 'min:0', 'max:360'],
            'items.*.is_no_break' => ['nullable', 'boolean'],
            'items.*.has_manual_break_override' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
