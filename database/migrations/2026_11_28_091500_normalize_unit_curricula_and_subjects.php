<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $activeYear = DB::table('academic_years')
                ->where('is_active', true)
                ->orderByDesc('start_date')
                ->first()
                ?? DB::table('academic_years')->orderByDesc('start_date')->first();

            if (! $activeYear) {
                return;
            }

            $units = DB::table('education_units')
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'program_type']);

            $now = now();

            foreach ($units as $unit) {
                // Pastikan setiap unit pendidikan aktif minimal memiliki 1 kurikulum aktif
                $existingKur = DB::table('master_kurikulum')
                    ->where('unit_pendidikan_id', $unit->id)
                    ->whereNull('deleted_at')
                    ->orderByDesc('status')
                    ->orderBy('created_at')
                    ->first();

                if (! $existingKur) {
                    // Ambil jenjang secara dinamis dari mapel unit yang sudah ada, atau dari kode/nama unit
                    $subjectJenjang = DB::table('subjects')
                        ->where('unit_pendidikan_id', $unit->id)
                        ->whereNull('deleted_at')
                        ->whereNotNull('jenjang')
                        ->value('jenjang');

                    $jenjang = $subjectJenjang ?: $this->resolveJenjangFromUnit($unit);
                    $jenis = strtolower((string) ($unit->program_type ?? '')) === 'boarding' ? 'Pesantren' : 'SIT';
                    $unitCode = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string) $unit->code) ?: 'UNIT');
                    $kodeKur = 'KUR-' . $unitCode . '-' . substr((string) $activeYear->name, 0, 4);

                    // Pastikan kode_kurikulum unik
                    $suffix = 1;
                    $candidateKode = $kodeKur;
                    while (DB::table('master_kurikulum')->where('kode_kurikulum', $candidateKode)->exists()) {
                        $candidateKode = $kodeKur . '-' . $suffix;
                        $suffix++;
                    }

                    $kurId = (string) Str::uuid();
                    DB::table('master_kurikulum')->insert([
                        'id' => $kurId,
                        'kode_kurikulum' => $candidateKode,
                        'nama_kurikulum' => 'Kurikulum Terpadu ' . $unit->name,
                        'jenis_kurikulum' => $jenis,
                        'unit_pendidikan_id' => $unit->id,
                        'jenjang' => $jenjang,
                        'tahun_ajaran_id' => $activeYear->id,
                        'semester_id' => null,
                        'tanggal_mulai' => $activeYear->start_date ?? $now->toDateString(),
                        'tanggal_selesai' => $activeYear->end_date ?? null,
                        'status' => true,
                        'deskripsi' => 'Kurikulum aktif unit ' . $unit->name . ' (' . ($unit->program_type ?? 'fullday') . ')',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $targetKurId = $kurId;
                } else {
                    $targetKurId = $existingKur->id;
                }

                // 1. Arahkan mapel milik unit ini yang kurikulum_id-nya masih NULL ke kurikulum aktif unit ini
                DB::table('subjects')
                    ->where('unit_pendidikan_id', $unit->id)
                    ->whereNull('kurikulum_id')
                    ->update([
                        'kurikulum_id' => $targetKurId,
                        'updated_at' => $now,
                    ]);

                // 2. Arahkan mapel milik unit ini yang kurikulum_id-nya menunjuk ke kurikulum unit LAIN
                //    agar kembali menunjuk ke kurikulum milik unitnya sendiri (tanpa mengubah ID mapel)
                $mismatchedIds = DB::table('subjects')
                    ->join('master_kurikulum', 'subjects.kurikulum_id', '=', 'master_kurikulum.id')
                    ->where('subjects.unit_pendidikan_id', $unit->id)
                    ->whereColumn('subjects.unit_pendidikan_id', '!=', 'master_kurikulum.unit_pendidikan_id')
                    ->pluck('subjects.id')
                    ->all();

                if (! empty($mismatchedIds)) {
                    DB::table('subjects')
                        ->whereIn('id', $mismatchedIds)
                        ->update([
                            'kurikulum_id' => $targetKurId,
                            'updated_at' => $now,
                        ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Normalisasi data bersifat non-destruktif; tidak ada rollback otomatis agar relasi tetap konsisten.
    }

    private function resolveJenjangFromUnit(object $unit): string
    {
        $haystack = strtoupper(trim(($unit->code ?? '') . ' ' . ($unit->name ?? '')));
        if (str_contains($haystack, 'TAUD') || str_contains($haystack, 'PAUD')) {
            return 'PAUD';
        }
        if (str_contains($haystack, 'TK')) {
            return 'TK';
        }
        if (str_contains($haystack, 'MIT') || preg_match('/\bMI\b/', $haystack)) {
            return 'MI';
        }
        if (str_contains($haystack, 'SD')) {
            return 'SD';
        }
        if (str_contains($haystack, 'MTS')) {
            return 'MTs';
        }
        if (str_contains($haystack, 'SMP')) {
            return 'SMP';
        }
        if (str_contains($haystack, 'SMA')) {
            return 'SMA';
        }
        if (str_contains($haystack, 'PONPES') || str_contains($haystack, 'PESANTREN') || str_contains($haystack, 'MAHAD')) {
            return 'Pesantren';
        }

        return 'SD';
    }
};

