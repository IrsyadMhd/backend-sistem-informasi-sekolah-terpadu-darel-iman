<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAcademicCalendarPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['sometimes', 'uuid', Rule::exists('academic_years', 'id')->whereNull('deleted_at')],
            'semester_id' => ['nullable', 'uuid', Rule::exists('semesters', 'id')->whereNull('deleted_at')],
            'program_type' => ['sometimes', Rule::in(['all', 'fullday', 'boarding'])],
            'period_type' => ['sometimes', Rule::in(['effective_kbm', 'semester_holiday', 'ramadan', 'exam', 'special'])],
            'name' => ['sometimes', 'string', 'max:150'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_instructional_day' => ['nullable', 'boolean'],
            'is_school_operational_day' => ['nullable', 'boolean'],
            'is_boarding_operational_day' => ['nullable', 'boolean'],
            'is_effective_day' => ['nullable', 'boolean'],
            'metadata' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}

