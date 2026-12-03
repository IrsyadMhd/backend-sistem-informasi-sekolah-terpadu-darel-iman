<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SemesterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_year_id' => $this->academic_year_id,
            'academic_year' => $this->whenLoaded('academicYear', fn () => [
                'id' => $this->academicYear->id,
                'name' => $this->academicYear->name,
                'start_date' => $this->academicYear->start_date?->format('Y-m-d'),
                'end_date' => $this->academicYear->end_date?->format('Y-m-d'),
                'is_active' => (bool) $this->academicYear->is_active,
            ]),
            'name' => $this->name,
            'sequence' => (int) $this->sequence,
            'tipe_semester' => $this->tipe_semester,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'is_active' => (bool) $this->is_active,
            'keterangan' => $this->metadata['keterangan'] ?? null,
            'metadata' => $this->metadata,
            'deleted_at' => $this->deleted_at?->format('Y-m-d H:i:s'),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}

