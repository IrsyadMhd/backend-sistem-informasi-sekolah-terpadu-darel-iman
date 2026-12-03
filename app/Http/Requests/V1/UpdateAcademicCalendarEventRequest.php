<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAcademicCalendarEventRequest extends FormRequest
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
            'period_id' => ['nullable', 'uuid', Rule::exists('academic_calendar_periods', 'id')->whereNull('deleted_at')],
            'program_type' => ['sometimes', Rule::in(['all', 'fullday', 'boarding'])],
            'event_kind' => ['sometimes', Rule::in(['national_holiday', 'semester_holiday', 'ramadan_agenda', 'academic_agenda', 'boarding_agenda', 'school_agenda', 'special_event'])],
            'category_code' => ['nullable', 'string', 'max:50'],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
            'time_start' => ['nullable', 'date_format:H:i'],
            'time_end' => ['nullable', 'date_format:H:i'],
            'is_instructional_day' => ['nullable', 'boolean'],
            'is_school_operational_day' => ['nullable', 'boolean'],
            'is_boarding_operational_day' => ['nullable', 'boolean'],
            'is_effective_day' => ['nullable', 'boolean'],
            'color' => ['nullable', 'string', 'max:30'],
            'audience' => ['nullable', 'string', 'max:60'],
            'target_module' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:150'],
            'metadata' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}

