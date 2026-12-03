<?php

namespace App\Http\Requests\V1;

use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UbahSemesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $name = preg_replace('/\s+/', ' ', trim((string) $this->name));
            $this->merge(['name' => $name]);
        }

        if ($this->has('sequence')) {
            $this->merge(['sequence' => (int) $this->sequence]);
        }
    }

    public function rules(): array
    {
        $id = $this->route('id') ?? $this->route('semester');
        $existing = $id ? Semester::withTrashed()->find($id) : null;
        $academicYearId = $this->input('academic_year_id', $existing?->academic_year_id);

        return [
            'academic_year_id' => [
                'sometimes',
                'required',
                'uuid',
                Rule::exists('academic_years', 'id')->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:32'],
            'sequence' => [
                'required',
                'integer',
                Rule::in([1, 2]),
                Rule::unique('semesters', 'sequence')
                    ->ignore($id)
                    ->where(fn ($q) => $q->where('academic_year_id', $academicYearId)->whereNull('deleted_at')),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_active' => ['nullable', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'academic_year_id.exists' => 'Tahun ajaran tidak ditemukan atau sudah dihapus.',
            'name.required' => 'Nama semester wajib diisi.',
            'sequence.required' => 'Tipe semester (Ganjil/Genap) wajib dipilih.',
            'sequence.in' => 'Tipe semester harus bernilai 1 (Ganjil) atau 2 (Genap).',
            'sequence.unique' => 'Semester dengan tipe tersebut sudah terdaftar pada tahun ajaran ini.',
            'start_date.required' => 'Tanggal mulai semester wajib diisi.',
            'end_date.required' => 'Tanggal selesai semester wajib diisi.',
            'end_date.after' => 'Tanggal selesai harus setelah tanggal mulai.',
        ];
    }
}

