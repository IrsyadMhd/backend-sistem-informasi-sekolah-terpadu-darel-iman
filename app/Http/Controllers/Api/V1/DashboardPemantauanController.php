<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PemantauanDashboard\DaftarPemantauanDashboardRequest;
use App\Http\Requests\PemantauanDashboard\SimpanIndikatorKinerjaUtamaRequest;
use App\Http\Requests\PemantauanDashboard\SimpanLaporanBulananPemantauanRequest;
use App\Http\Requests\PemantauanDashboard\SimpanPemantauanDivisiRequest;
use App\Http\Requests\PemantauanDashboard\SimpanPengumumanSekolahRequest;
use App\Http\Requests\PemantauanDashboard\SimpanRekapPrestasiSiswaRequest;
use App\Http\Resources\RingkasanDashboardPemantauanResource;
use App\Models\IndikatorKinerjaUtama;
use App\Models\LaporanBulanan;
use App\Models\PemantauanDivisi;
use App\Models\PengumumanSekolah;
use App\Models\RekapPrestasiSiswa;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardPemantauanController extends Controller
{
    private const ROLE_AKSES = [
        'Super Admin',
        'Kepala Sekolah',
        'Divisi Pendidikan',
        'Guru',
    ];

    private const PERMISSION_AKSES = 'dashboard.pemantauan.lihat';
    private const PERMISSION_KELOLA = 'dashboard.pemantauan.kelola';

    /**
     * Kembalikan array unit_id yang diizinkan untuk user non-global/non-cross-unit,
     * atau null jika user bebas mengakses semua unit (Super Admin, Admin, Yayasan, Divisi Pendidikan).
     *
     * @return array<string>|null
     */
    private function resolveRestrictedUnitIds(?\App\Models\User $user): ?array
    {
        if (! $user) {
            return [];
        }

        $accessScope = app(\App\Services\AccessScopeService::class);
        if ($accessScope->hasCrossUnitScope($user)) {
            return null;
        }

        return $accessScope->getAccessibleUnitIds($user);
    }

    /**
     * Terapkan filter kepemilikan unit untuk tabel yang punya unit_id & opsional unit_pendidikan string.
     */
    private function scopeByUnitColumns($query, ?array $allowedUnitIds, ?string $textColumn = null): void
    {
        if ($allowedUnitIds === null) {
            return;
        }

        if (empty($allowedUnitIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $unitNames = $textColumn
            ? \App\Models\EducationUnit::whereIn('id', $allowedUnitIds)->pluck('name')->filter()->values()->all()
            : [];

        $query->where(function ($sub) use ($allowedUnitIds, $textColumn, $unitNames) {
            $sub->whereIn('unit_id', $allowedUnitIds);
            if ($textColumn && ! empty($unitNames)) {
                $sub->orWhere(function ($txt) use ($textColumn, $unitNames) {
                    $txt->whereNull('unit_id')->whereIn($textColumn, $unitNames);
                });
            }
        });
    }

    private function assertUnitIdsAllowed(?\App\Models\User $user, ?string $unitId, ?string $unitName = null): void
    {
        $allowedUnitIds = $this->resolveRestrictedUnitIds($user);
        if ($allowedUnitIds === null) {
            return;
        }

        if ($unitId) {
            abort_unless(
                in_array((string) $unitId, $allowedUnitIds, true),
                403,
                'Akses ditolak: Data berada di luar cakupan unit pendidikan Anda.'
            );
            return;
        }

        if ($unitName) {
            $matched = \App\Models\EducationUnit::whereIn('id', $allowedUnitIds)
                ->where(fn ($q) => $q->where('name', $unitName)->orWhere('code', $unitName))
                ->exists();
            abort_unless($matched, 403, 'Akses ditolak: Unit data berada di luar cakupan Anda.');
            return;
        }

        abort(403, 'Akses ditolak: Data tidak terasosiasi dengan unit pendidikan Anda.');
    }

    public function ringkasan(Request $request): RingkasanDashboardPemantauanResource
    {
        $this->pastikanHakAkses($request);

        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($user);
        $unitNames = $allowedUnitIds !== null && ! empty($allowedUnitIds)
            ? \App\Models\EducationUnit::whereIn('id', $allowedUnitIds)->pluck('name')->filter()->values()->all()
            : [];

        $hariIni = now()->toDateString();
        $awalMinggu = now()->subDays(6)->toDateString();

        $scopeKey = $allowedUnitIds === null
            ? 'global'
            : (empty($allowedUnitIds) ? 'empty' : md5(json_encode($allowedUnitIds)));
        $cacheKey = "dashboard_pemantauan_ringkasan_{$hariIni}_{$scopeKey}";

        $cachedData = Cache::remember($cacheKey, 120, function () use ($hariIni, $awalMinggu, $user, $accessScope, $allowedUnitIds, $unitNames) {
            if ($allowedUnitIds !== null && empty($allowedUnitIds)) {
                return [
                    'total_siswa' => 0,
                    'total_guru' => 0,
                    'kehadiran_hari_ini' => 0,
                    'statistik_keterlambatan' => 0,
                    'statistik_ketidakhadiran' => 0,
                    'donut_chart' => [
                        ['label' => 'Hadir', 'nilai' => 0],
                        ['label' => 'Terlambat', 'nilai' => 0],
                        ['label' => 'Tidak Hadir', 'nilai' => 0],
                    ],
                    'line_chart_kehadiran_mingguan' => collect(),
                    'bar_chart_tahfizh' => collect(),
                    'progress_target_tahfizh' => ['target_baris_per_hari' => 10, 'realisasi_rata_baris' => 0, 'persentase' => 0],
                    'progress_ibadah_siswa' => ['rata_tilawah_baris' => 0, 'persen_puasa_sunnah' => 0],
                    'data_tabel_rekap_prestasi' => collect(),
                    'pengumuman_sekolah' => collect(),
                    'indikator_kinerja_utama' => [],
                ];
            }

            if (Schema::hasTable('attendances')) {
                $applyAttendanceScope = function ($query) use ($allowedUnitIds) {
                    if ($allowedUnitIds === null) {
                        return;
                    }
                    if (Schema::hasColumn('attendances', 'unit_pendidikan_id')) {
                        $query->where(function ($q) use ($allowedUnitIds) {
                            $q->whereIn('attendances.unit_pendidikan_id', $allowedUnitIds)
                                ->orWhereExists(function ($sq) use ($allowedUnitIds) {
                                    $sq->selectRaw(1)
                                        ->from('students')
                                        ->whereColumn('students.id', 'attendances.student_id')
                                        ->whereIn('students.unit_id', $allowedUnitIds);
                                });
                        });
                    } else {
                        $query->join('students', 'students.id', '=', 'attendances.student_id')
                            ->whereIn('students.unit_id', $allowedUnitIds);
                    }
                };

                $attendanceTodayQuery = DB::table('attendances')
                    ->where('attendance_date', $hariIni);
                $applyAttendanceScope($attendanceTodayQuery);

                $attendanceCounts = $attendanceTodayQuery
                    ->selectRaw("
                        COUNT(*) as total,
                        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as terlambat,
                        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as tidak_hadir
                    ")
                    ->first();

                $hadirHariIni = (int) ($attendanceCounts->total ?? 0);
                $terlambatHariIni = (int) ($attendanceCounts->terlambat ?? 0);
                $tidakHadirHariIni = (int) ($attendanceCounts->tidak_hadir ?? 0);

                $lineChartQuery = DB::table('attendances')
                    ->selectRaw('attendance_date as label, count(*) as total')
                    ->whereBetween('attendance_date', [$awalMinggu, $hariIni]);
                $applyAttendanceScope($lineChartQuery);

                $lineChartMingguan = $lineChartQuery
                    ->groupBy('attendance_date')
                    ->orderBy('attendance_date')
                    ->get();
            } else {
                $hadirHariIni = 0;
                $terlambatHariIni = 0;
                $tidakHadirHariIni = 0;
                $lineChartMingguan = collect();
            }

            $donutChart = [
                ['label' => 'Hadir', 'nilai' => max($hadirHariIni - $terlambatHariIni - $tidakHadirHariIni, 0)],
                ['label' => 'Terlambat', 'nilai' => $terlambatHariIni],
                ['label' => 'Tidak Hadir', 'nilai' => $tidakHadirHariIni],
            ];

            if (Schema::hasTable('tahfizh_records') && Schema::hasTable('classes')) {
                $barTahfizh = DB::table('tahfizh_records')
                    ->join('classes', 'classes.id', '=', 'tahfizh_records.class_id')
                    ->when($allowedUnitIds !== null && Schema::hasColumn('tahfizh_records', 'student_id'), function ($q) use ($allowedUnitIds) {
                        $q->join('students', 'students.id', '=', 'tahfizh_records.student_id')
                            ->whereIn('students.unit_id', $allowedUnitIds);
                    })
                    ->selectRaw('classes.name as kelas, COALESCE(SUM(tahfizh_records.line_count), 0) as total_baris')
                    ->whereBetween('record_date', [$awalMinggu, $hariIni])
                    ->groupBy('classes.name')
                    ->orderByDesc('total_baris')
                    ->limit(7)
                    ->get();

                $rataBarisTahfizh = (float) DB::table('tahfizh_records')
                    ->when($allowedUnitIds !== null && Schema::hasColumn('tahfizh_records', 'student_id'), function ($q) use ($allowedUnitIds) {
                        $q->join('students', 'students.id', '=', 'tahfizh_records.student_id')
                            ->whereIn('students.unit_id', $allowedUnitIds);
                    })
                    ->whereBetween('record_date', [now()->subDays(30)->toDateString(), $hariIni])
                    ->avg('line_count');
            } else {
                $barTahfizh = collect();
                $rataBarisTahfizh = 0;
            }

            if (Schema::hasTable('mutabaah_records')) {
                $ibadahRingkas = DB::table('mutabaah_records')
                    ->when($allowedUnitIds !== null && Schema::hasColumn('mutabaah_records', 'student_id'), function ($q) use ($allowedUnitIds) {
                        $q->join('students', 'students.id', '=', 'mutabaah_records.student_id')
                            ->whereIn('students.unit_id', $allowedUnitIds);
                    })
                    ->selectRaw('COALESCE(AVG(tilawah_lines), 0) as rata_tilawah, COALESCE(AVG(CASE WHEN sunnah_fasting THEN 100 ELSE 0 END), 0) as persen_puasa_sunnah')
                    ->whereBetween('record_date', [$awalMinggu, $hariIni])
                    ->first();
            } else {
                $ibadahRingkas = (object) [
                    'rata_tilawah' => 0,
                    'persen_puasa_sunnah' => 0,
                ];
            }

            $targetBaris = 10;
            $persenTargetTahfizh = $targetBaris > 0 ? min(round(($rataBarisTahfizh / $targetBaris) * 100, 2), 100) : 0;

            $pengumumanQuery = PengumumanSekolah::query()
                ->where('status_aktif', true)
                ->where(function ($query) {
                    $query->whereNull('selesai_tampil')->orWhere('selesai_tampil', '>=', now());
                })
                ->where('mulai_tampil', '<=', now());
            $accessScope->scopeSchoolAnnouncements($pengumumanQuery, $user, true, $allowedUnitIds);

            return [
                'total_siswa' => Student::query()
                    ->when($allowedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $allowedUnitIds))
                    ->count(),
                'total_guru' => Teacher::query()
                    ->when($allowedUnitIds !== null, fn ($q) => $q->whereHas('employee', fn ($e) => $e->whereIn('unit_id', $allowedUnitIds)))
                    ->count(),
                'kehadiran_hari_ini' => $hadirHariIni,
                'statistik_keterlambatan' => $terlambatHariIni,
                'statistik_ketidakhadiran' => $tidakHadirHariIni,
                'donut_chart' => $donutChart,
                'line_chart_kehadiran_mingguan' => $lineChartMingguan,
                'bar_chart_tahfizh' => $barTahfizh,
                'progress_target_tahfizh' => [
                    'target_baris_per_hari' => $targetBaris,
                    'realisasi_rata_baris' => round($rataBarisTahfizh, 2),
                    'persentase' => $persenTargetTahfizh,
                ],
                'progress_ibadah_siswa' => [
                    'rata_tilawah_baris' => round((float) ($ibadahRingkas->rata_tilawah ?? 0), 2),
                    'persen_puasa_sunnah' => round((float) ($ibadahRingkas->persen_puasa_sunnah ?? 0), 2),
                ],
                'data_tabel_rekap_prestasi' => RekapPrestasiSiswa::query()
                    ->when($allowedUnitIds !== null, fn ($q) => $q->whereHas('siswa', fn ($s) => $s->whereIn('unit_id', $allowedUnitIds)))
                    ->latest('tanggal_prestasi')
                    ->limit(10)
                    ->get(),
                'pengumuman_sekolah' => $pengumumanQuery
                    ->orderByDesc('prioritas')
                    ->orderByDesc('mulai_tampil')
                    ->limit(10)
                    ->get(),
                'indikator_kinerja_utama' => $this->hitungIndikatorPerluPerhatian($allowedUnitIds, $unitNames),
            ];
        });

        return new RingkasanDashboardPemantauanResource($cachedData);
    }

    private function isDivisiRestrictedUser(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->is_superadmin) {
            return false;
        }

        // Pengurus Yayasan dan Super Admin berhak memonitor seluruh struktur
        if ($user->hasAnyRole(['Super Admin', 'Admin', 'Yayasan', 'Ketua Yayasan', 'Sekretaris Yayasan', 'Bendahara Yayasan', 'Pengurus Yayasan'])) {
            return false;
        }

        // Divisi Pendidikan hanya memonitor kepala sekolah dan pegawai guru di seluruh unit, BUKAN pengurus yayasan
        return $user->hasRole('Divisi Pendidikan') ||
            $user->roles()->where('name', 'ilike', '%divisi%')->exists();
    }

    public function daftarPemantauanDivisi(DaftarPemantauanDashboardRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $user = $request->user();
        $isDivisi = $this->isDivisiRestrictedUser($user);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($user);

        if ($allowedUnitIds !== null && $request->filled('unit_id') && $request->validated('unit_id') !== 'all') {
            $this->assertUnitIdsAllowed($user, (string) $request->validated('unit_id'));
        }
        if ($allowedUnitIds !== null && $request->filled('unit_pendidikan') && $request->validated('unit_pendidikan') !== 'all') {
            $this->assertUnitIdsAllowed($user, null, (string) $request->validated('unit_pendidikan'));
        }

        $query = PemantauanDivisi::query()
            ->with(['unit:id,name,code', 'division:id,name,code'])
            ->when($isDivisi, function ($query) {
                // Divisi Pendidikan tidak berhak memonitoring pengurus yayasan
                $query->where('nama_divisi', 'not ilike', '%yayasan%');
            });

        $this->scopeByUnitColumns($query, $allowedUnitIds, 'unit_pendidikan');

        $paginator = $query
            ->when($request->filled('unit_id') && $request->validated('unit_id') !== 'all', function ($query) use ($request) {
                $uid = (string) $request->validated('unit_id');
                $query->where(function ($q) use ($uid) {
                    $q->where('unit_id', $uid)
                      ->orWhere('unit_pendidikan', $uid);
                });
            })
            ->when($request->filled('unit_pendidikan') && $request->validated('unit_pendidikan') !== 'all', function ($query) use ($request) {
                $query->where('unit_pendidikan', $request->validated('unit_pendidikan'));
            })
            ->when($request->filled('nama_divisi') && $request->validated('nama_divisi') !== 'all', function ($query) use ($request) {
                $query->where('nama_divisi', 'ilike', '%' . $request->validated('nama_divisi') . '%');
            })
            ->when($request->filled('status_pemantauan') && $request->validated('status_pemantauan') !== 'all', function ($query) use ($request) {
                $query->where('status_pemantauan', $request->validated('status_pemantauan'));
            })
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = (string) $request->validated('search');
                $query->where(function ($inner) use ($search) {
                    $inner->where('nama_divisi', 'ilike', "%{$search}%")
                        ->orWhere('aspek_pemantauan', 'ilike', "%{$search}%")
                        ->orWhere('status_pemantauan', 'ilike', "%{$search}%")
                        ->orWhere('unit_pendidikan', 'ilike', "%{$search}%")
                        ->orWhere('petugas_supervisi', 'ilike', "%{$search}%")
                        ->orWhere('catatan', 'ilike', "%{$search}%");
                });
            })
            ->latest('tanggal_pemantauan')
            ->paginate((int) $request->validated('per_page', 15));

        $paginator->getCollection()->transform(function ($item) {
            if (empty($item->unit_pendidikan) && $item->unit) {
                $item->unit_pendidikan = $item->unit->name;
            }
            return $item;
        });

        return response()->json($paginator);
    }

    public function simpanPemantauanDivisi(SimpanPemantauanDivisiRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request, true);

        if ($this->isDivisiRestrictedUser($request->user()) && preg_match('/yayasan/i', (string) $request->input('nama_divisi'))) {
            abort(403, 'Divisi Pendidikan tidak berhak memantau atau menginput pemantauan Pengurus Yayasan. Anda hanya berwenang memonitor Kepala Sekolah dan Pegawai/Guru di seluruh unit.');
        }

        $validated = $request->validated();
        if (empty($validated['unit_id']) && !empty($validated['unit_pendidikan'])) {
            $unit = \App\Models\EducationUnit::where('name', $validated['unit_pendidikan'])->orWhere('code', $validated['unit_pendidikan'])->first();
            if ($unit) {
                $validated['unit_id'] = $unit->id;
            }
        } elseif (!empty($validated['unit_id']) && empty($validated['unit_pendidikan'])) {
            $unit = \App\Models\EducationUnit::find($validated['unit_id']);
            if ($unit) {
                $validated['unit_pendidikan'] = $unit->name;
            }
        }
        $this->assertUnitIdsAllowed($request->user(), $validated['unit_id'] ?? null, $validated['unit_pendidikan'] ?? null);

        $model = DB::transaction(function () use ($validated, $request) {
            return PemantauanDivisi::query()->create([
                ...$validated,
                'id_penginput' => $request->user()->id,
            ]);
        });

        return response()->json(['message' => 'Data pemantauan divisi berhasil disimpan.', 'data' => $model], 201);
    }

    public function detailPemantauanDivisi(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request);

        $model = PemantauanDivisi::query()->findOrFail($id);
        if ($this->isDivisiRestrictedUser($request->user()) && preg_match('/yayasan/i', (string) $model->nama_divisi)) {
            abort(403, 'Divisi Pendidikan tidak berhak mengakses data pemantauan Pengurus Yayasan.');
        }
        $this->assertUnitIdsAllowed($request->user(), $model->unit_id, $model->unit_pendidikan);

        return response()->json($model);
    }

    public function ubahPemantauanDivisi(SimpanPemantauanDivisiRequest $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);

        if ($this->isDivisiRestrictedUser($request->user()) && preg_match('/yayasan/i', (string) $request->input('nama_divisi'))) {
            abort(403, 'Divisi Pendidikan tidak berhak mengelola data pemantauan Pengurus Yayasan.');
        }

        $validated = $request->validated();
        if (empty($validated['unit_id']) && !empty($validated['unit_pendidikan'])) {
            $unit = \App\Models\EducationUnit::where('name', $validated['unit_pendidikan'])->orWhere('code', $validated['unit_pendidikan'])->first();
            if ($unit) {
                $validated['unit_id'] = $unit->id;
            }
        } elseif (!empty($validated['unit_id']) && empty($validated['unit_pendidikan'])) {
            $unit = \App\Models\EducationUnit::find($validated['unit_id']);
            if ($unit) {
                $validated['unit_pendidikan'] = $unit->name;
            }
        }

        $model = DB::transaction(function () use ($validated, $id, $request) {
            $model = PemantauanDivisi::query()->findOrFail($id);
            $this->assertUnitIdsAllowed($request->user(), $model->unit_id, $model->unit_pendidikan);
            $this->assertUnitIdsAllowed($request->user(), $validated['unit_id'] ?? null, $validated['unit_pendidikan'] ?? null);
            $model->update($validated);

            return $model->fresh();
        });

        return response()->json(['message' => 'Data pemantauan divisi berhasil diperbarui.', 'data' => $model]);
    }

    public function hapusPemantauanDivisi(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $model = PemantauanDivisi::query()->findOrFail($id);
        if ($this->isDivisiRestrictedUser($request->user()) && preg_match('/yayasan/i', (string) $model->nama_divisi)) {
            abort(403, 'Divisi Pendidikan tidak berhak menghapus data pemantauan Pengurus Yayasan.');
        }
        $this->assertUnitIdsAllowed($request->user(), $model->unit_id, $model->unit_pendidikan);
        $model->delete();

        return response()->json(['message' => 'Data pemantauan divisi berhasil dihapus.']);
    }

    public function daftarLaporanBulanan(DaftarPemantauanDashboardRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());

        $query = LaporanBulanan::query();
        $this->scopeByUnitColumns($query, $allowedUnitIds);

        $data = $query
            ->when($request->filled('bulan'), fn ($query) => $query->where('bulan', (int) $request->validated('bulan')))
            ->when($request->filled('tahun'), fn ($query) => $query->where('tahun', (int) $request->validated('tahun')))
            ->latest('tahun')
            ->latest('bulan')
            ->paginate((int) $request->validated('per_page', 15));

        return response()->json($data);
    }

    public function simpanLaporanBulanan(SimpanLaporanBulananPemantauanRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $validated = $request->validated();
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());
        if ($allowedUnitIds !== null) {
            $unitId = $validated['unit_id'] ?? ($allowedUnitIds[0] ?? null);
            $this->assertUnitIdsAllowed($request->user(), $unitId);
            $validated['unit_id'] = $unitId;
        }

        $model = LaporanBulanan::query()->create([
            ...$validated,
            'id_penginput' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Laporan bulanan berhasil disimpan.', 'data' => $model], 201);
    }

    public function detailLaporanBulanan(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $model = LaporanBulanan::query()->findOrFail($id);
        $this->assertUnitIdsAllowed($request->user(), $model->unit_id);

        return response()->json($model);
    }

    public function ubahLaporanBulanan(SimpanLaporanBulananPemantauanRequest $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);

        $model = LaporanBulanan::query()->findOrFail($id);
        $this->assertUnitIdsAllowed($request->user(), $model->unit_id);
        $validated = $request->validated();
        $this->assertUnitIdsAllowed($request->user(), $validated['unit_id'] ?? $model->unit_id);
        $model->update($validated);

        return response()->json(['message' => 'Laporan bulanan berhasil diperbarui.', 'data' => $model->fresh()]);
    }

    public function hapusLaporanBulanan(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $model = LaporanBulanan::query()->findOrFail($id);
        $this->assertUnitIdsAllowed($request->user(), $model->unit_id);
        $model->delete();

        return response()->json(['message' => 'Laporan bulanan berhasil dihapus.']);
    }

    public function daftarRekapPrestasiSiswa(DaftarPemantauanDashboardRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);

        $query = RekapPrestasiSiswa::query()
            ->with(['siswa.educationUnit:id,name,code', 'siswa.kelas:id,nama_kelas']);

        $rawUnitId = $request->query('unit_id');
        $isUnitAll = empty($rawUnitId) || in_array(strtolower((string) $rawUnitId), ['all', 'semua'], true);

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values();
            if (! $isUnitAll) {
                $requestedUnit = (string) $rawUnitId;
                if (! \Illuminate\Support\Str::isUuid($requestedUnit)) {
                    abort(403, 'Unit pendidikan tidak berada dalam cakupan akun.');
                }
                $accessScope->assertEducationUnitAccess($user, $requestedUnit);
                $query->whereHas('siswa', fn ($sq) => $sq->where('unit_id', $requestedUnit));
            } else {
                $query->whereHas('siswa', function ($sq) use ($allowedUnitIds) {
                    $sq->whereIn('unit_id', $allowedUnitIds);
                });
            }
        } elseif (! $isUnitAll) {
            $unitId = (string) $rawUnitId;
            if (\Illuminate\Support\Str::isUuid($unitId)) {
                $query->whereHas('siswa', fn ($sq) => $sq->where('unit_id', $unitId));
            }
        }

        if ($request->filled('jenis_prestasi')) {
            $jenis = (string) $request->query('jenis_prestasi');
            if (! in_array(strtolower($jenis), ['all', 'semua'], true)) {
                $query->where('jenis_prestasi', 'ilike', "%{$jenis}%");
            }
        }

        if ($request->filled('tingkat_prestasi')) {
            $tingkat = (string) $request->query('tingkat_prestasi');
            if (! in_array(strtolower($tingkat), ['all', 'semua'], true)) {
                $query->where('tingkat_prestasi', 'ilike', "%{$tingkat}%");
            }
        }

        if ($request->filled('period')) {
            $period = strtolower((string) $request->query('period'));
            if ($period === 'today' || $period === 'hari') {
                $query->whereDate('tanggal_prestasi', now()->toDateString());
            } elseif ($period === 'month' || $period === 'bulan') {
                $query->whereMonth('tanggal_prestasi', now()->month)
                    ->whereYear('tanggal_prestasi', now()->year);
            } elseif ($period === 'year' || $period === 'tahun') {
                $query->whereYear('tanggal_prestasi', now()->year);
            }
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search) {
                $inner->where('nama_prestasi', 'ilike', "%{$search}%")
                    ->orWhere('jenis_prestasi', 'ilike', "%{$search}%")
                    ->orWhere('tingkat_prestasi', 'ilike', "%{$search}%")
                    ->orWhereHas('siswa', fn ($sq) => $sq->where('full_name', 'ilike', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"));
            });
        }

        $perPage = (int) ($request->query('per_page') ?? 15);
        if ($perPage < 1) {
            $perPage = 15;
        } elseif ($perPage > 100) {
            $perPage = 100;
        }

        $data = $query->latest('tanggal_prestasi')->paginate($perPage);

        return response()->json($data);
    }

    public function simpanRekapPrestasiSiswa(SimpanRekapPrestasiSiswaRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values();
            $targetStudent = Student::findOrFail($request->validated('id_siswa'));
            abort_unless($targetStudent->unit_id && $allowedUnitIds->contains($targetStudent->unit_id), 403, 'Akses input prestasi siswa lintas unit tidak diizinkan.');
        }

        $model = RekapPrestasiSiswa::query()->create([
            ...$request->validated(),
            'id_penginput' => $request->user()->id,
        ]);

        if ($model->id_siswa) {
            $judulPrestasi = $model->nama_prestasi ?? $model->judul ?? 'Prestasi Siswa';
            $tingkat = $model->tingkat ? " ({$model->tingkat})" : '';
            app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $model->id_siswa,
                title: "Prestasi Baru: {$judulPrestasi}",
                body: "Ananda tercatat meraih prestasi {$judulPrestasi}{$tingkat}.",
                channel: 'achievement',
                metadata: [
                    'type' => 'student_achievement',
                    'achievement_id' => (string) $model->id,
                ]
            );
        }

        return response()->json(['message' => 'Rekap prestasi siswa berhasil disimpan.', 'data' => $model], 201);
    }

    public function detailRekapPrestasiSiswa(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);

        if (! \Illuminate\Support\Str::isUuid($id)) {
            abort(404, 'Data prestasi siswa tidak ditemukan.');
        }

        $model = RekapPrestasiSiswa::query()->with(['siswa.educationUnit:id,name,code', 'siswa.kelas:id,nama_kelas'])->findOrFail($id);

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values();
            abort_unless($model->siswa && $allowedUnitIds->contains($model->siswa->unit_id), 403, 'Akses prestasi siswa di luar unit wewenang Anda tidak diizinkan.');
        }

        return response()->json($model);
    }

    public function ubahRekapPrestasiSiswa(SimpanRekapPrestasiSiswaRequest $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);

        if (! \Illuminate\Support\Str::isUuid($id)) {
            abort(404, 'Data prestasi siswa tidak ditemukan.');
        }

        $model = RekapPrestasiSiswa::query()->with('siswa:id,unit_id')->findOrFail($id);

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values();
            abort_unless($model->siswa && $allowedUnitIds->contains($model->siswa->unit_id), 403, 'Akses ubah prestasi siswa di luar unit wewenang Anda tidak diizinkan.');
            if ($request->filled('id_siswa')) {
                $targetStudent = Student::findOrFail($request->validated('id_siswa'));
                abort_unless($targetStudent->unit_id && $allowedUnitIds->contains($targetStudent->unit_id), 403, 'Akses pemindahan prestasi ke siswa lintas unit tidak diizinkan.');
            }
        }

        $model->update($request->validated());

        return response()->json(['message' => 'Rekap prestasi siswa berhasil diperbarui.', 'data' => $model->fresh()]);
    }

    public function hapusRekapPrestasiSiswa(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);

        if (! \Illuminate\Support\Str::isUuid($id)) {
            abort(404, 'Data prestasi siswa tidak ditemukan.');
        }

        $model = RekapPrestasiSiswa::query()->with('siswa:id,unit_id')->findOrFail($id);

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values();
            abort_unless($model->siswa && $allowedUnitIds->contains($model->siswa->unit_id), 403, 'Akses hapus prestasi siswa di luar unit wewenang Anda tidak diizinkan.');
        }

        $model->delete();

        return response()->json(['message' => 'Rekap prestasi siswa berhasil dihapus.']);
    }

    public function daftarPengumumanSekolah(DaftarPemantauanDashboardRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $accessScope = app(\App\Services\AccessScopeService::class);
        $query = PengumumanSekolah::query();
        $accessScope->scopeSchoolAnnouncements($query, $request->user(), true);

        $data = $query
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = (string) $request->validated('search');
                $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->where(fn ($q) => $q->where('judul_pengumuman', $likeOp, "%{$search}%")
                    ->orWhere('isi_pengumuman', $likeOp, "%{$search}%"));
            })
            ->latest('mulai_tampil')
            ->paginate((int) $request->validated('per_page', 15));

        return response()->json($data);
    }

    public function simpanPengumumanSekolah(SimpanPengumumanSekolahRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $validated = $request->validated();
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());

        if ($allowedUnitIds !== null && ! empty($allowedUnitIds)) {
            $meta = is_array($validated['data_tambahan'] ?? null) ? $validated['data_tambahan'] : [];
            $requestedMetaUnit = $meta['unit_id'] ?? $meta['education_unit_id'] ?? null;
            if ($requestedMetaUnit && $requestedMetaUnit !== 'all') {
                $this->assertUnitIdsAllowed($request->user(), (string) $requestedMetaUnit);
            } else {
                $meta['unit_id'] = (string) $allowedUnitIds[0];
                $meta['education_unit_id'] = (string) $allowedUnitIds[0];
            }
            $validated['data_tambahan'] = $meta;
        }

        $model = PengumumanSekolah::query()->create([
            ...$validated,
            'prioritas' => (int) $request->validated('prioritas', 1),
            'id_penerbit' => $request->user()->id,
        ]);

        $this->notifySchoolAnnouncementRecipients($model);

        return response()->json(['message' => 'Pengumuman sekolah berhasil dipublikasikan.', 'data' => $model], 201);
    }

    private function notifySchoolAnnouncementRecipients(PengumumanSekolah $model): void
    {
        try {
            $isActive = $model->status_aktif ?? true;
            if (! $isActive) {
                return;
            }

            $unitId = $model->unit_id ?? $model->education_unit_id ?? null;
            $studentQuery = \App\Models\Student::active();
            if ($unitId) {
                $studentQuery->where(function ($q) use ($unitId) {
                    $q->where('unit_id', $unitId)
                        ->orWhereHas('kelas', fn ($kq) => $kq->where('unit_pendidikan_id', $unitId));
                });
            }

            $students = $studentQuery->limit(1500)->get(['id', 'user_id', 'parent_id']);
            if ($students->isEmpty()) {
                return;
            }

            $studentIds = $students->pluck('id')->all();
            $directParentIds = $students->pluck('parent_id')->filter()->unique()->all();

            $directParentUserIds = ! empty($directParentIds)
                ? \Illuminate\Support\Facades\DB::table('parents')
                    ->whereIn('id', $directParentIds)
                    ->whereNotNull('user_id')
                    ->pluck('user_id')
                : collect();

            $pivotParentUserIds = \Illuminate\Support\Facades\Schema::hasTable('student_parents')
                ? \Illuminate\Support\Facades\DB::table('student_parents')
                    ->join('parents', 'student_parents.parent_id', '=', 'parents.id')
                    ->whereIn('student_parents.student_id', $studentIds)
                    ->whereNotNull('parents.user_id')
                    ->pluck('parents.user_id')
                : collect();

            $studentUserIds = $students->pluck('user_id')->filter();
            $recipientIds = $directParentUserIds
                ->concat($pivotParentUserIds)
                ->concat($studentUserIds)
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->filter();

            if ($recipientIds->isEmpty()) {
                return;
            }

            $title = 'Informasi Sekolah: ' . ($model->judul ?? 'Pengumuman Baru');
            $body = \Illuminate\Support\Str::limit(strip_tags((string) ($model->isi ?? $model->ringkasan ?? 'Ada pengumuman baru dari sekolah.')), 140);

            foreach ($recipientIds as $recipientUserId) {
                \App\Models\Notification::deliver(
                    userId: $recipientUserId,
                    title: $title,
                    body: $body,
                    channel: 'school_info',
                    metadata: [
                        'type' => 'school_announcement',
                        'announcement_id' => (string) $model->id,
                        'unit_id' => $unitId ? (string) $unitId : null,
                    ]
                );
            }
        } catch (\Throwable) {
            // Jangan gagalkan publikasi pengumuman jika pengiriman notifikasi bermasalah
        }
    }

    public function detailPengumumanSekolah(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $query = PengumumanSekolah::query()->whereKey($id);
        app(\App\Services\AccessScopeService::class)->scopeSchoolAnnouncements($query, $request->user(), true);

        return response()->json($query->firstOrFail());
    }

    public function ubahPengumumanSekolah(SimpanPengumumanSekolahRequest $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $query = PengumumanSekolah::query()->whereKey($id);
        app(\App\Services\AccessScopeService::class)->scopeSchoolAnnouncements($query, $request->user(), true);

        $model = $query->firstOrFail();
        $model->update($request->validated());

        return response()->json(['message' => 'Pengumuman sekolah berhasil diperbarui.', 'data' => $model->fresh()]);
    }

    public function hapusPengumumanSekolah(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $query = PengumumanSekolah::query()->whereKey($id);
        app(\App\Services\AccessScopeService::class)->scopeSchoolAnnouncements($query, $request->user(), true);

        $query->firstOrFail()->delete();

        return response()->json(['message' => 'Pengumuman sekolah berhasil dihapus.']);
    }

    public function daftarIndikatorKinerjaUtama(DaftarPemantauanDashboardRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());

        $data = IndikatorKinerjaUtama::query()
            ->when($allowedUnitIds !== null, function ($q) use ($allowedUnitIds) {
                $q->where(function ($sub) use ($allowedUnitIds) {
                    $sub->whereIn('data_tambahan->unit_id', $allowedUnitIds)
                        ->orWhereIn('data_tambahan->education_unit_id', $allowedUnitIds);
                });
            })
            ->when($request->filled('bulan'), fn ($query) => $query->where('bulan_periode', (int) $request->validated('bulan')))
            ->when($request->filled('tahun'), fn ($query) => $query->where('tahun_periode', (int) $request->validated('tahun')))
            ->orderBy('urutan_tampil')
            ->paginate((int) $request->validated('per_page', 15));

        return response()->json($data);
    }

    public function simpanIndikatorKinerjaUtama(SimpanIndikatorKinerjaUtamaRequest $request): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $validated = $request->validated();
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());
        if ($allowedUnitIds !== null && ! empty($allowedUnitIds)) {
            $meta = is_array($validated['data_tambahan'] ?? null) ? $validated['data_tambahan'] : [];
            $meta['unit_id'] = $meta['unit_id'] ?? (string) $allowedUnitIds[0];
            $this->assertUnitIdsAllowed($request->user(), (string) $meta['unit_id']);
            $validated['data_tambahan'] = $meta;
        }

        $model = IndikatorKinerjaUtama::query()->updateOrCreate(
            ['kode_indikator' => (string) $request->validated('kode_indikator')],
            [
                ...$validated,
                'urutan_tampil' => (int) $request->validated('urutan_tampil', 0),
                'id_penginput' => $request->user()->id,
            ]
        );

        return response()->json(['message' => 'Indikator kinerja utama berhasil disimpan.', 'data' => $model], 201);
    }

    public function detailIndikatorKinerjaUtama(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());
        $model = IndikatorKinerjaUtama::query()->findOrFail($id);
        if ($allowedUnitIds !== null) {
            $metaUnit = data_get($model->data_tambahan, 'unit_id') ?? data_get($model->data_tambahan, 'education_unit_id');
            $this->assertUnitIdsAllowed($request->user(), $metaUnit ? (string) $metaUnit : null);
        }

        return response()->json($model);
    }

    public function ubahIndikatorKinerjaUtama(SimpanIndikatorKinerjaUtamaRequest $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());
        $model = IndikatorKinerjaUtama::query()->findOrFail($id);
        if ($allowedUnitIds !== null) {
            $metaUnit = data_get($model->data_tambahan, 'unit_id') ?? data_get($model->data_tambahan, 'education_unit_id');
            $this->assertUnitIdsAllowed($request->user(), $metaUnit ? (string) $metaUnit : null);
        }
        $model->update($request->validated());

        return response()->json(['message' => 'Indikator kinerja utama berhasil diperbarui.', 'data' => $model->fresh()]);
    }

    public function hapusIndikatorKinerjaUtama(Request $request, string $id): JsonResponse
    {
        $this->pastikanHakAkses($request, true);
        $allowedUnitIds = $this->resolveRestrictedUnitIds($request->user());
        $model = IndikatorKinerjaUtama::query()->findOrFail($id);
        if ($allowedUnitIds !== null) {
            $metaUnit = data_get($model->data_tambahan, 'unit_id') ?? data_get($model->data_tambahan, 'education_unit_id');
            $this->assertUnitIdsAllowed($request->user(), $metaUnit ? (string) $metaUnit : null);
        }
        $model->delete();

        return response()->json(['message' => 'Indikator kinerja utama berhasil dihapus.']);
    }

    private function pastikanHakAkses(Request $request, bool $butuhKelola = false): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->hasAnyRole([
            'Super Admin', 'Kepala Sekolah', 'Divisi Pendidikan', 'Yayasan', 'Admin',
            'Waka Kurikulum', 'Wakil Kurikulum', 'waka_kurikulum',
            'Waka Kesiswaan', 'Wakil Kesiswaan', 'waka_kesiswaan',
            'Wakil Kepala Sekolah', 'Tata Usaha', 'TU', 'Operator',
        ])) {
            return;
        }

        if (! $butuhKelola && $user->can('kesiswaan.rekap_prestasi')) {
            return;
        }

        $izin = $butuhKelola ? self::PERMISSION_KELOLA : self::PERMISSION_AKSES;

        if (! $user->can($izin)) {
            abort(403, 'Anda tidak memiliki izin modul dashboard pemantauan.');
        }
    }

    /**
     * Menghitung indikator kinerja operasional yang perlu perhatian secara dinamis dari database riil
     * (tanpa hardcode), mencakup tabel IKU, pemantauan divisi, presensi kesiswaan, dan jadwal pengajaran.
     *
     * @return array<int, array<string, mixed>>
     */
    private function hitungIndikatorPerluPerhatian(?array $allowedUnitIds = null, array $unitNames = []): array
    {
        $alerts = collect();

        // 1. Data IKU tersimpan di database jika ada yang belum mencapai target (nilai < target_nilai)
        if (Schema::hasTable('indikator_kinerja_utamas')) {
            $ikuData = IndikatorKinerjaUtama::query()
                ->when($allowedUnitIds !== null, function ($q) use ($allowedUnitIds) {
                    $q->where(function ($sub) use ($allowedUnitIds) {
                        $sub->whereIn('data_tambahan->unit_id', $allowedUnitIds)
                            ->orWhereIn('data_tambahan->education_unit_id', $allowedUnitIds);
                    });
                })
                ->where(function ($outer) {
                    $outer->where(function ($query) {
                        $query->whereNotNull('target_nilai')
                            ->whereColumn('nilai', '<', 'target_nilai');
                    })->orWhere('kategori_indikator', 'kritis');
                })
                ->orderBy('urutan_tampil')
                ->limit(5)
                ->get();

            foreach ($ikuData as $iku) {
                $alerts->push([
                    'id' => (string) $iku->id,
                    'nama_indikator' => "IKU [{$iku->kategori_indikator}]: {$iku->nama_indikator} (Capaian: {$iku->nilai}/{$iku->target_nilai} {$iku->satuan})",
                    'status' => 'perlu_perhatian',
                ]);
            }
        }

        // 2. Pemantauan Divisi: Aspek dengan persentase capaian terendah (< 75%) atau status belum tercapai
        if (Schema::hasTable('pemantauan_divisis')) {
            $divQuery = DB::table('pemantauan_divisis');
            if ($allowedUnitIds !== null) {
                if (empty($allowedUnitIds)) {
                    $divQuery->whereRaw('1 = 0');
                } else {
                    $divQuery->where(function ($sub) use ($allowedUnitIds, $unitNames) {
                        $sub->whereIn('unit_id', $allowedUnitIds);
                        if (! empty($unitNames)) {
                            $sub->orWhere(function ($txt) use ($unitNames) {
                                $txt->whereNull('unit_id')->whereIn('unit_pendidikan', $unitNames);
                            });
                        }
                    });
                }
            }
            $divisiPerluPerhatian = $divQuery
                ->where(function ($q) {
                    $q->where('persentase_capaian', '<', 75)
                        ->orWhereIn('status_pemantauan', ['belum_tercapai', 'tertunda', 'proses']);
                })
                ->orderBy('persentase_capaian', 'asc')
                ->limit(3)
                ->get(['id', 'nama_divisi', 'aspek_pemantauan', 'persentase_capaian', 'status_pemantauan']);

            foreach ($divisiPerluPerhatian as $div) {
                $capaian = round((float) $div->persentase_capaian);
                $alerts->push([
                    'id' => (string) $div->id,
                    'nama_indikator' => "Evaluasi Divisi {$div->nama_divisi}: {$div->aspek_pemantauan} (Realisasi: {$capaian}%)",
                    'status' => 'perlu_perhatian',
                ]);
            }
        }

        // 3. Presensi Kesiswaan: Deteksi ketidakhadiran atau keterlambatan siswa dari sesi presensi terbaru
        if (Schema::hasTable('attendances')) {
            $baseAtt = DB::table('attendances')
                ->when($allowedUnitIds !== null, function ($q) use ($allowedUnitIds) {
                    if (Schema::hasColumn('attendances', 'unit_pendidikan_id')) {
                        $q->where(function ($sub) use ($allowedUnitIds) {
                            $sub->whereIn('attendances.unit_pendidikan_id', $allowedUnitIds)
                                ->orWhereExists(function ($sq) use ($allowedUnitIds) {
                                    $sq->selectRaw(1)
                                        ->from('students')
                                        ->whereColumn('students.id', 'attendances.student_id')
                                        ->whereIn('students.unit_id', $allowedUnitIds);
                                });
                        });
                    } else {
                        $q->join('students', 'students.id', '=', 'attendances.student_id')
                            ->whereIn('students.unit_id', $allowedUnitIds);
                    }
                });

            $latestDate = (clone $baseAtt)->max('attendance_date');
            if ($latestDate) {
                $stats = (clone $baseAtt)
                    ->where('attendance_date', $latestDate)
                    ->selectRaw("
                        COUNT(*) as total,
                        SUM(CASE WHEN UPPER(status) = 'TERLAMBAT' OR status = 'late' THEN 1 ELSE 0 END) as terlambat,
                        SUM(CASE WHEN UPPER(status) IN ('SAKIT', 'IZIN', 'ALPHA', 'ALPA', 'absent') THEN 1 ELSE 0 END) as tidak_hadir
                    ")
                    ->first();

                if ($stats && (int) $stats->tidak_hadir > 0) {
                    $alerts->push([
                        'id' => 'alert-attendance-absence-' . $latestDate,
                        'nama_indikator' => "Presensi Siswa ({$latestDate}): {$stats->tidak_hadir} siswa tidak hadir dari {$stats->total} siswa terdata",
                        'status' => 'perlu_perhatian',
                    ]);
                }

                if ($stats && (int) $stats->terlambat > 0) {
                    $alerts->push([
                        'id' => 'alert-attendance-late-' . $latestDate,
                        'nama_indikator' => "Ketepatan Waktu Siswa ({$latestDate}): {$stats->terlambat} siswa tercatat datang terlambat",
                        'status' => 'perlu_perhatian',
                    ]);
                }
            }
        }

        return $alerts->take(5)->values()->all();
    }
}
