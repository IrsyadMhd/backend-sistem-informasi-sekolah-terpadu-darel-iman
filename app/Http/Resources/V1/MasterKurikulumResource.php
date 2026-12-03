<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MasterKurikulumResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kode_kurikulum' => $this->kode_kurikulum,
            'nama_kurikulum' => $this->nama_kurikulum,
            'jenis_kurikulum' => $this->jenis_kurikulum,
            'unit_pendidikan_id' => $this->unit_pendidikan_id,
            'unit_pendidikan_nama' => $this->unitPendidikan?->name,
            'jenjang' => $this->jenjang,
            'tahun_ajaran_id' => $this->tahun_ajaran_id,
            'tahun_ajaran_nama' => $this->tahunAjaran?->name,
            'semester_id' => $this->semester_id,
            'semester_nama' => $this->semester?->name,
            'tanggal_mulai' => $this->tanggal_mulai ? $this->tanggal_mulai->format('Y-m-d') : null,
            'tanggal_selesai' => $this->tanggal_selesai ? $this->tanggal_selesai->format('Y-m-d') : null,
            'status' => (bool) $this->status,
            'program_type' => $this->program_type ?? 'fullday',
            'version' => (int) ($this->version ?? 1),
            'parent_kurikulum_id' => $this->parent_kurikulum_id,
            'approval_status' => $this->approval_status ?? 'approved',
            'approved_by' => $this->approved_by,
            'approver_name' => $this->whenLoaded('approver', fn () => $this->approver?->name),
            'approved_at' => $this->approved_at ? $this->approved_at->format('Y-m-d H:i:s') : null,
            'approval_notes' => $this->approval_notes,
            'deskripsi' => $this->deskripsi,
            'subjects_count' => $this->subjects_count ?? ($this->relationLoaded('subjects') ? $this->subjects->count() : 0),
            'subject_ids' => $this->whenLoaded('subjects', fn () => $this->subjects->pluck('id')->values()->all(), []),
            'subjects' => $this->whenLoaded('subjects', fn () => $this->subjects->map(fn ($s) => [
                'id' => $s->id,
                'kode_mapel' => $s->kode_mapel ?: $s->code,
                'nama_mapel' => $s->nama_mapel ?: $s->name,
                'kelompok_mapel' => $s->kelompok_mapel,
                'kategori' => $s->kategori,
            ])->values()->all(), []),
            'created_by' => $this->created_by,
            'creator_name' => $this->creator?->name,
            'updated_by' => $this->updated_by,
            'updater_name' => $this->updater?->name,
            'deleted_by' => $this->deleted_by,
            'deleter_name' => $this->deleter?->name,
            'created_at' => $this->created_at ? $this->created_at->format('Y-m-d H:i:s') : null,
            'updated_at' => $this->updated_at ? $this->updated_at->format('Y-m-d H:i:s') : null,
            'deleted_at' => $this->deleted_at ? $this->deleted_at->format('Y-m-d H:i:s') : null,
        ];
    }
}
