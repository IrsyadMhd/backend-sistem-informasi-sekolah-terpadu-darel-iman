<?php

namespace App\Services;

use App\Models\LmsRapor;
use App\Models\StudentGrade;
use App\Repositories\Contracts\LmsRaporRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class LmsRaporService
{
    public function __construct(
        protected LmsRaporRepositoryInterface $raporRepository
    ) {}

    public function dapatkanDaftar(array $filters = [], int $perPage = 15, string $orderBy = 'created_at', string $orderDir = 'desc'): LengthAwarePaginator
    {
        return $this->raporRepository->getFiltered($filters, $perPage, $orderBy, $orderDir);
    }

    public function cariBerdasarkanId(string $id, bool $withTrashed = false): ?LmsRapor
    {
        return $this->raporRepository->findById($id, $withTrashed);
    }

    public function simpan(array $data): LmsRapor
    {
        $rapor = $this->raporRepository->create($data);

        Log::info('[AUDIT LOG] Membuat Rapor Digital Siswa Manual', [
            'rapor_id' => $rapor->id,
            'siswa_id' => $rapor->siswa_id,
            'semester_id' => $rapor->semester_id,
            'tahun_ajaran_id' => $rapor->tahun_ajaran_id,
            'user_id' => auth()->id(),
        ]);

        return $rapor;
    }

    public function ubah(string $id, array $data): ?LmsRapor
    {
        $existing = $this->raporRepository->findById($id);
        if (! $existing) {
            return null;
        }

        $updated = $this->raporRepository->update($id, $data);

        Log::info('[AUDIT LOG] Memperbarui Data / Catatan Rapor Digital', [
            'rapor_id' => $id,
            'siswa_id' => $existing->siswa_id,
            'status_sebelum' => $existing->status_rapor,
            'status_sesudah' => $updated->status_rapor,
            'user_id' => auth()->id(),
        ]);

        return $updated;
    }

    public function hapus(string $id): bool
    {
        $rapor = $this->raporRepository->findById($id);
        if (! $rapor) {
            return false;
        }

        Log::info('[AUDIT LOG] Menghapus Rapor Digital Siswa (Soft Delete)', [
            'rapor_id' => $id,
            'siswa_id' => $rapor->siswa_id,
            'user_id' => auth()->id(),
        ]);

        return $this->raporRepository->delete($id);
    }

    public function pulihkan(string $id): bool
    {
        Log::info('[AUDIT LOG] Memulihkan Rapor Digital Siswa', [
            'rapor_id' => $id,
            'user_id' => auth()->id(),
        ]);

        return $this->raporRepository->restore($id);
    }

    public function generateClass(string $kelasId, string $semesterId, string $tahunAjaranId): Collection
    {
        $records = $this->raporRepository->generateForClass($kelasId, $semesterId, $tahunAjaranId);

        Log::info('[AUDIT LOG] Auto-Generate & Kalkulasi Rapor Kelas', [
            'kelas_id' => $kelasId,
            'semester_id' => $semesterId,
            'tahun_ajaran_id' => $tahunAjaranId,
            'total_rapor' => $records->count(),
            'user_id' => auth()->id(),
        ]);

        return $records;
    }

    public function generateStudent(string $siswaId, string $semesterId, string $tahunAjaranId, ?string $kelasId = null): LmsRapor
    {
        $rapor = $this->raporRepository->generateForStudent($siswaId, $semesterId, $tahunAjaranId, $kelasId);

        Log::info('[AUDIT LOG] Auto-Generate Rapor Individual Siswa', [
            'siswa_id' => $siswaId,
            'rapor_id' => $rapor->id,
            'user_id' => auth()->id(),
        ]);

        return $rapor;
    }

    public function getPdfData(string $id): array
    {
        $rapor = $this->raporRepository->findById($id, true);
        if (! $rapor) {
            throw new \Exception('Rapor tidak ditemukan.');
        }

        $rapor->loadMissing([
            'siswa.educationUnit',
            'kelas.unitPendidikan',
            'kelas.waliKelas',
            'semester',
            'tahunAjaran',
            'waliKelas',
        ]);

        // Ambil per-subject StudentGrade (Penilaian) untuk rincian tabel Rapor
        $grades = StudentGrade::with(['subject'])
            ->where('student_id', $rapor->siswa_id)
            ->where('semester_id', $rapor->semester_id)
            ->where('academic_year_id', $rapor->tahun_ajaran_id)
            ->get();

        // Fallback jika periode akademik pada student_grades belum ter-bind exact
        if ($grades->isEmpty()) {
            $grades = StudentGrade::with(['subject'])
                ->where('student_id', $rapor->siswa_id)
                ->whereNotNull('final_score')
                ->get();
        }

        $unit = $rapor->kelas?->unitPendidikan ?? $rapor->siswa?->educationUnit;
        $unitMeta = is_array($unit?->metadata) ? $unit->metadata : [];

        $siteSetting = \App\Models\SiteSetting::query()->first();
        $foundationName = $siteSetting?->school_name ?: 'Yayasan Dar el-Iman';
        $logoUrl = $unit?->logo_url ?: $siteSetting?->logo_url;

        // Cari Kepala Sekolah asli dari metadata unit atau pegawai berjabatan Kepala Sekolah/Mudir di unit tersebut
        $principalName = $unitMeta['principal_name'] ?? $unitMeta['kepala_sekolah'] ?? null;
        $principalNip = $unitMeta['principal_nip'] ?? $unitMeta['nip_kepsek'] ?? null;

        if (! $principalName && $unit?->id) {
            $kepsekEmployee = \App\Models\Employee::query()
                ->where('unit_id', $unit->id)
                ->where(function ($q) {
                    $q->where('position', 'ilike', '%kepala sekolah%')
                        ->orWhere('position', 'ilike', '%mudir%')
                        ->orWhere('position', 'ilike', '%pimpinan%');
                })
                ->first();
            if ($kepsekEmployee) {
                $principalName = $kepsekEmployee->full_name;
                $principalNip = $principalNip ?: ($kepsekEmployee->niy ?? $kepsekEmployee->nip ?? '-');
            }
        }

        $wali = $rapor->waliKelas ?? $rapor->kelas?->waliKelas;

        $mappedGrades = $grades->map(function ($g) {
            $score = $g->final_score !== null ? round((float) $g->final_score, 2) : null;
            $letter = $score !== null ? StudentGrade::getGradeLetter((float) $score) : ($g->grade_letter ?? '-');
            $kkm = $g->subject?->kkm !== null ? (float) $g->subject->kkm : 75.0;

            return [
                'id' => $g->id,
                'subject_id' => $g->subject_id,
                'subject_name' => $g->subject?->nama_mapel ?? $g->subject?->nama_pelajaran ?? $g->subject?->name ?? 'Mata Pelajaran',
                'subject_code' => $g->subject?->kode_mapel ?? $g->subject?->kode_pelajaran ?? $g->subject?->code ?? 'MP',
                'kkm' => $kkm,
                'score_assignment' => $g->score_assignment,
                'score_quiz' => $g->score_quiz,
                'score_project' => $g->score_project,
                'score_midterm' => $g->score_midterm,
                'score_final' => $g->score_final,
                'final_score' => $score,
                'grade' => $letter,
                'grade_letter' => $letter,
                'is_passed' => $score !== null ? $score >= $kkm : (bool) $g->is_passed,
                'catatan' => $g->notes,
                'notes' => $g->notes,
            ];
        })->values();

        return [
            'rapor' => $rapor,
            'siswa' => [
                'id' => $rapor->siswa?->id,
                'name' => $rapor->siswa?->full_name ?? $rapor->siswa?->name ?? '-',
                'full_name' => $rapor->siswa?->full_name ?? $rapor->siswa?->name ?? '-',
                'nis' => $rapor->siswa?->nis ?? '-',
                'nisn' => $rapor->siswa?->nisn ?? '-',
            ],
            'kelas' => $rapor->kelas,
            'semester' => $rapor->semester,
            'tahun_ajaran' => $rapor->tahunAjaran,
            'wali_kelas' => [
                'id' => $wali?->id,
                'name' => $wali?->full_name ?? $wali?->name ?? null,
                'nip' => $wali?->niy ?? $wali?->nip ?? '-',
            ],
            'grades' => $mappedGrades,
            'nilai_mapel' => $mappedGrades,
            'school_info' => [
                'foundation_name' => $foundationName,
                'name' => $unit?->name ?? $foundationName,
                'nama_sekolah' => $unit?->name ?? $foundationName,
                'logo_url' => $logoUrl,
                'npsn' => $unitMeta['npsn'] ?? '-',
                'address' => $unitMeta['address'] ?? $unitMeta['alamat'] ?? $siteSetting?->address ?? '',
                'alamat' => $unitMeta['address'] ?? $unitMeta['alamat'] ?? $siteSetting?->address ?? '',
                'phone' => $unitMeta['phone'] ?? $unitMeta['telepon'] ?? $siteSetting?->phone ?? '',
                'kepala_sekolah' => $principalName ?: 'Kepala Sekolah',
                'nip_kepsek' => $principalNip ?: '-',
            ],
        ];
    }

    public function statistik(array $filters = []): array
    {
        return $this->raporRepository->getStats($filters);
    }

    public function opsi(): array
    {
        return $this->raporRepository->getOptions();
    }
}
