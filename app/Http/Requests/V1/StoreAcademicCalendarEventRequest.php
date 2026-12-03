<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAcademicCalendarEventRequest extends FormRequest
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
            'period_id' => ['nullable', 'uuid', Rule::exists('academic_calendar_periods', 'id')->whereNull('deleted_at')],
            'education_unit_id' => ['nullable', 'uuid', Rule::exists('education_units', 'id')->whereNull('deleted_at'), 'required_if:scope,unit'],
            'parent_event_id' => ['nullable', 'uuid', Rule::exists('academic_calendar_events', 'id')->whereNull('deleted_at')],
            'scope' => ['required', Rule::in(['foundation', 'unit'])],
            'program_type' => ['required', Rule::in(['all', 'fullday', 'boarding'])],
            'event_kind' => ['required', Rule::in(['national_holiday', 'semester_holiday', 'ramadan_agenda', 'academic_agenda', 'boarding_agenda', 'school_agenda', 'special_event'])],
            'category_code' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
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

