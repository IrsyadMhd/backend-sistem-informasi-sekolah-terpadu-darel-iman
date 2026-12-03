<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAcademicCalendarPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->whereNull('deleted_at')],
            'semester_id' => ['nullable', 'uuid', Rule::exists('semesters', 'id')->whereNull('deleted_at')],
            'education_unit_id' => ['nullable', 'uuid', Rule::exists('education_units', 'id')->whereNull('deleted_at'), 'required_if:scope,unit'],
            'parent_period_id' => ['nullable', 'uuid', Rule::exists('academic_calendar_periods', 'id')->whereNull('deleted_at')],
            'scope' => ['required', Rule::in(['foundation', 'unit'])],
            'program_type' => ['required', Rule::in(['all', 'fullday', 'boarding'])],
            'period_type' => ['required', Rule::in(['effective_kbm', 'semester_holiday', 'ramadan', 'exam', 'special'])],
            'name' => ['required', 'string', 'max:150'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_instructional_day' => ['nullable', 'boolean'],
            'is_school_operational_day' => ['nullable', 'boolean'],
            'is_boarding_operational_day' => ['nullable', 'boolean'],
            'is_effective_day' => ['nullable', 'boolean'],
            'submit_for_approval' => ['nullable', 'boolean'],
            'metadata' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}

