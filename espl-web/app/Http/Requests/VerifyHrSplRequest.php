<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyHrSplRequest extends FormRequest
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
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.spl_item_id' => ['required', 'integer', 'exists:spl_items,id'],
            'items.*.actual_start' => ['required', 'date_format:H:i'],
            'items.*.actual_end' => ['required', 'date_format:H:i'],
            'items.*.actual_break_min' => ['nullable', 'integer', 'min:0', 'max:360'],
            'items.*.is_no_break' => ['nullable', 'boolean'],
            'items.*.has_manual_break_override' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
