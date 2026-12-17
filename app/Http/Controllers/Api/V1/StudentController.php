<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\StudentExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\IndexRequest;
use App\Http\Requests\V1\StoreStudentRequest;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use App\Repositories\Contracts\StudentRepositoryInterface;
use App\Services\ChildPortalGateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class StudentController extends Controller
{
    public function __construct(private readonly StudentRepositoryInterface $studentRepository) {}

    public function index(IndexRequest $request): JsonResponse
    {
        [$canAccessAllUnits, $unitId] = $this->scopeForUser($request->user());

        $requestedUnitId = $request->validated('unit_id')
            ?? $request->query('unit_id')
            ?? $request->query('unit_pendidikan_id')
            ?? $request->query('education_unit_id');

        if (! $canAccessAllUnits) {
            abort_unless($unitId, 403, 'Akun tidak memiliki cakupan unit pendidikan.');
            abort_if($requestedUnitId && $requestedUnitId !== $unitId, 403, 'Akses data lintas unit tidak diizinkan.');
            $effectiveUnitId = $unitId;
        } else {
            $effectiveUnitId = ($requestedUnitId && ! in_array(strtolower((string) $requestedUnitId), ['all', 'semua'], true))
                ? $requestedUnitId
                : null;
        }

        $requestedKelasId = $request->validated('kelas_id')
            ?? $request->query('kelas_id')
            ?? $request->query('class_id');

        $requestedStatus = $request->validated('status')
            ?? $request->query('status');

        $data = $this->studentRepository->paginate(
            search: (string) $request->validated('search', ''),
            perPage: min(max((int) $request->validated('per_page', 15), 1), 100),
            unitId: $effectiveUnitId,
            canAccessAllUnits: $canAccessAllUnits && empty($requestedUnitId),
            kelasId: $requestedKelasId,
            status: $requestedStatus
        );

        $gateService = app(ChildPortalGateService::class);

        $data->getCollection()->transform(function (Student $studentItem) use ($gateService) {
            $evaluated = $gateService->evaluatePortalAccessFromCacheOnly($studentItem);
            $hasActiveOverride = $studentItem->hasActivePortalGateOverride();

            $studentItem->setAttribute('portal_gate_effective_unlocked', (bool) ($evaluated['allowed'] ?? false));
            $studentItem->setAttribute('portal_gate_payment_status', $evaluated['payment_status'] ?? null);
            $studentItem->setAttribute('portal_gate_reason', $evaluated['reason'] ?? ($hasActiveOverride ? ($studentItem->portal_gate_unlock_reason ?: 'Akses portal dibuka manual oleh admin') : null));
            $studentItem->setAttribute('portal_gate_manual_override', (bool) ($evaluated['manual_override'] ?? false));
            $studentItem->setAttribute('portal_gate_manual_partial_unlock', (bool) ($evaluated['manual_partial_unlock'] ?? false));
            $studentItem->setAttribute('portal_gate_override_active', $hasActiveOverride);
            $studentItem->setAttribute(
                'sipdei_payment_id',
                data_get($studentItem->portal_gate_snapshot, 'sipdei_meta.nis_pembayaran')
                    ?: $studentItem->resolvePaymentIdentifier()
            );

            return $studentItem;
        });

        $summaryQuery = Student::query()
            ->when(! ($canAccessAllUnits && empty($requestedUnitId)), function ($q) use ($effectiveUnitId) {
                if ($effectiveUnitId) {
                    if (\Illuminate\Support\Str::isUuid($effectiveUnitId)) {
                        $q->where('unit_id', $effectiveUnitId);
                    } else {
                        $resolvedId = \App\Models\EducationUnit::where('name', $effectiveUnitId)
                            ->orWhere('code', $effectiveUnitId)
                            ->value('id');
                        if ($resolvedId) {
                            $q->where('unit_id', $resolvedId);
                        }
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->when($requestedStatus, function ($q) use ($requestedStatus) {
                $st = strtolower(trim((string) $requestedStatus));
                if ($st === 'aktif') {
                    $q->where('is_active', true);
                } elseif ($st === 'nonaktif') {
                    $q->where('is_active', false);
                }
            });

        $summaryRow = (clone $summaryQuery)->toBase()->selectRaw("
            COUNT(*) as total_students,
            SUM(CASE WHEN gender IN ('male', 'L') THEN 1 ELSE 0 END) as total_male,
            SUM(CASE WHEN gender IN ('female', 'P') THEN 1 ELSE 0 END) as total_female,
            SUM(CASE WHEN is_active = true THEN 1 ELSE 0 END) as total_active
        ")->first();

        $payload = $data->toArray();
        $payload['summary'] = [
            'total' => (int) ($summaryRow->total_students ?? $data->total()),
            'male' => (int) ($summaryRow->total_male ?? 0),
            'female' => (int) ($summaryRow->total_female ?? 0),
            'active' => (int) ($summaryRow->total_active ?? 0),
        ];

        return response()->json($payload);
    }

    public function store(StoreStudentRequest $request): JsonResponse
    {
        $payload = $this->mappedPayload($request->validated());
        if (empty($payload['unit_id']) && ! empty($payload['kelas_id'])) {
            $payload['unit_id'] = Kelas::whereKey($payload['kelas_id'])->value('unit_pendidikan_id');
        }
        $payload['unit_id'] = $this->authorizedUnitId($request->user(), $payload['unit_id']);
        $payload['kelas_id'] = $this->authorizedKelasId($payload['kelas_id'], $payload['unit_id']);
        $student = Student::query()->create($payload);

        $this->syncUserAvatar($student);

        return response()->json([
            'message' => 'Data siswa berhasil disimpan.',
            'data' => $student,
        ], 201);
    }

    public function show(Request $request, string $student): JsonResponse
    {
        if (! Str::isUuid($student)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        return response()->json($this->scopedStudentQuery($request->user())->findOrFail($student));
    }

    public function update(StoreStudentRequest $request, string $student): JsonResponse
    {
        if (! Str::isUuid($student)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $model = $this->scopedStudentQuery($request->user())->findOrFail($student);
        $validated = $request->validated();
        $payload = $this->mappedPayload($validated);

        if (array_key_exists('unit_id', $validated)) {
            $payload['unit_id'] = $this->authorizedUnitId($request->user(), $payload['unit_id']);
        } else {
            unset($payload['unit_id']);
        }

        if (array_key_exists('kelas_id', $validated)) {
            $payload['kelas_id'] = $this->authorizedKelasId($payload['kelas_id'], $payload['unit_id'] ?? $model->unit_id, $student);
        } else {
            unset($payload['kelas_id']);
        }

        $model->update($payload);
        $this->syncUserAvatar($model->fresh());

        return response()->json([
            'message' => 'Data siswa berhasil diperbarui.',
            'data' => $model->fresh(),
        ]);
    }

    public function destroy(Request $request, string $student): JsonResponse
    {
        if (! Str::isUuid($student)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $this->scopedStudentQuery($request->user())->findOrFail($student)->delete();

        return response()->json([
            'message' => 'Data siswa berhasil dihapus.',
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        [$bolehSemuaUnit, $unitPengguna, $employee] = $this->scopeForUser($request->user());
        $requestedUnitId = $request->query('unit_id') ?? $request->query('unit_pendidikan_id');

        if (! $bolehSemuaUnit) {
            abort_unless($unitPengguna, 403, 'Akun tidak memiliki cakupan unit pendidikan.');
            abort_if($requestedUnitId && $requestedUnitId !== $unitPengguna, 403, 'Akses data lintas unit tidak diizinkan.');
            $effectiveUnitId = $unitPengguna;
        } else {
            $effectiveUnitId = ($requestedUnitId && ! in_array(strtolower((string) $requestedUnitId), ['all', 'semua'], true))
                ? $requestedUnitId
                : null;
        }

        $studentQuery = Student::query()
            ->with([
                'educationUnit:id,name,level',
                'kelas:id,nama_kelas,tingkat',
            ]);

        if (! empty($effectiveUnitId)) {
            $studentQuery->where('unit_id', $effectiveUnitId);
        } else {
            $this->applyUnitScope($studentQuery, $bolehSemuaUnit, $unitPengguna);
        }

        $counts = (clone $studentQuery)
            ->selectRaw("
                COUNT(*) as total_siswa,
                COUNT(CASE WHEN is_active = true THEN 1 END) as siswa_aktif,
                COUNT(CASE WHEN is_active = false THEN 1 END) as siswa_nonaktif,
                COUNT(CASE WHEN created_at >= ? THEN 1 END) as siswa_baru,
                COUNT(CASE WHEN metadata->>'mutasi_type' = 'keluar' OR (is_active = false AND metadata->>'mutasi_type' IS NOT NULL) THEN 1 END) as mutasi_keluar,
                COUNT(CASE WHEN metadata->>'is_alumni' = 'true' 
                            OR LOWER(COALESCE(metadata->>'status_siswa', '')) IN ('alumni', 'lulus') 
                            OR LOWER(COALESCE(metadata->>'status_alumni', '')) IN ('alumni', 'lulus', 'tamat')
                            OR LOWER(COALESCE(metadata->>'status', '')) IN ('alumni', 'lulus') THEN 1 END) as alumni,
                COUNT(CASE WHEN metadata->>'mutasi_type' = 'masuk' THEN 1 END) as mutasi_masuk,
                COUNT(CASE WHEN LOWER(gender) IN ('l', 'laki-laki', 'laki laki', 'male') THEN 1 END) as laki_laki,
                COUNT(CASE WHEN LOWER(gender) IN ('p', 'perempuan', 'female') THEN 1 END) as perempuan
            ", [now()->startOfYear()])
            ->first();

        $totalSiswa = (int) ($counts->total_siswa ?? 0);
        $siswaAktif = (int) ($counts->siswa_aktif ?? 0);
        $siswaNonaktif = (int) ($counts->siswa_nonaktif ?? 0);
        $siswaBaru = (int) ($counts->siswa_baru ?? 0);
        $mutasiKeluar = (int) ($counts->mutasi_keluar ?? 0);
        $alumni = (int) ($counts->alumni ?? 0);
        $mutasiMasuk = (int) ($counts->mutasi_masuk ?? 0);
        $lakiLaki = (int) ($counts->laki_laki ?? 0);
        $perempuan = (int) ($counts->perempuan ?? 0);

        $classQuery = Kelas::query();
        if (! empty($effectiveUnitId)) {
            $classQuery->where('unit_pendidikan_id', $effectiveUnitId);
        }
        $totalKelas = (clone $classQuery)->count();
        $classes = (clone $classQuery)
            ->withCount('siswa')
            ->orderBy('nama_kelas')
            ->get(['id', 'nama_kelas', 'tingkat', 'wali_kelas_id', 'kapasitas']);

        $daftarKelas = $classes->map(function (Kelas $class) {
            return [
                'id' => $class->id,
                'nama' => $class->nama_kelas,
                'level' => $class->tingkat,
                'wali_kelas_id' => $class->wali_kelas_id,
                'kapasitas' => (int) $class->kapasitas,
                'jumlah_siswa' => (int) ($class->siswa_count ?? 0),
            ];
        })->values();

        $tahunSekarang = (int) now()->format('Y');
        $grafikRaw = (clone $studentQuery)
            ->where('created_at', '>=', now()->subYears(3)->startOfYear())
            ->selectRaw("EXTRACT(YEAR FROM created_at)::int as tahun, COUNT(*) as jumlah")
            ->groupByRaw("EXTRACT(YEAR FROM created_at)")
            ->pluck('jumlah', 'tahun')
            ->all();

        $grafik = collect(range($tahunSekarang - 3, $tahunSekarang))
            ->map(fn (int $tahun) => [
                'tahun' => (string) $tahun,
                'jumlah' => (int) ($grafikRaw[$tahun] ?? 0),
            ])
            ->values();

        // Selected single student for quick preview card (limit 1)
        $selected = (clone $studentQuery)
            ->with([
                'educationUnit:id,name,level',
                'kelas:id,nama_kelas,tingkat',
            ])
            ->orderBy('full_name')
            ->first();

        // Include daftar_siswa if requested (with_list=true) or default for backwards compatibility
        // Uses high-speed DB query instead of hydrating thousands of Eloquent models
        $includeList = $request->boolean('with_list', true);
        $daftarSiswa = $includeList
            ? \Illuminate\Support\Facades\DB::table('students')
                ->whereNull('students.deleted_at')
                ->leftJoin('education_units', 'students.unit_id', '=', 'education_units.id')
                ->leftJoin('tbl_kelas', 'students.kelas_id', '=', 'tbl_kelas.id')
                ->when(! empty($effectiveUnitId), fn ($q) => $q->where('students.unit_id', $effectiveUnitId))
                ->select([
                    'students.id',
                    'students.nis',
                    'students.full_name as nama',
                    'students.photo',
                    'students.photo_thumb',
                    \Illuminate\Support\Facades\DB::raw("students.metadata->>'foto_url' as foto_url"),
                    'education_units.name as unit',
                    'education_units.level as jenjang',
                    'tbl_kelas.nama_kelas as kelas',
                    'students.gender as jenis_kelamin',
                    'students.is_active as aktif',
                    \Illuminate\Support\Facades\DB::raw("
                        CASE 
                            WHEN students.metadata->>'is_alumni' = 'true' OR LOWER(COALESCE(students.metadata->>'status_siswa', '')) IN ('alumni', 'lulus') OR LOWER(COALESCE(students.metadata->>'status_alumni', '')) IN ('alumni', 'lulus', 'tamat') THEN 'alumni'
                            WHEN students.metadata->>'mutasi_type' = 'keluar' THEN 'mutasi_keluar'
                            WHEN students.metadata->>'mutasi_type' = 'berhenti' THEN 'nonaktif'
                            WHEN students.metadata->>'mutasi_type' = 'antar_unit' THEN 'mutasi'
                            WHEN students.metadata->>'status' IS NOT NULL THEN students.metadata->>'status'
                            WHEN students.is_active = true THEN 'aktif'
                            ELSE 'nonaktif'
                        END as status
                    "),
                    \Illuminate\Support\Facades\DB::raw("
                        CASE 
                            WHEN students.metadata->>'is_alumni' = 'true' OR LOWER(COALESCE(students.metadata->>'status_siswa', '')) IN ('alumni', 'lulus') OR LOWER(COALESCE(students.metadata->>'status_alumni', '')) IN ('alumni', 'lulus', 'tamat') THEN true
                            ELSE false
                        END as is_alumni
                    "),
                    \Illuminate\Support\Facades\DB::raw("students.metadata->>'mutasi_type' as mutasi_type"),
                ])
                ->orderBy('students.full_name')
                ->get()
            : [];

        $activeAcademicYear = AcademicYear::query()->where('is_active', true)->first();
        $activeSemester = Semester::query()->where('is_active', true)->first();

        return response()->json([
            'academic_year' => $activeAcademicYear?->name ?? 'Tahun Ajaran Aktif',
            'semester' => $activeSemester?->name ?? 'Semester Aktif',
            'akses' => [
                'semua_unit' => $bolehSemuaUnit,
                'unit_id' => $bolehSemuaUnit ? null : $unitPengguna,
                'unit_nama' => $bolehSemuaUnit ? 'Seluruh Unit Pendidikan' : ($employee?->unit?->name ?? null),
            ],
            'statistik' => [
                'total_siswa' => $totalSiswa,
                'total_kelas' => $totalKelas,
                'siswa_baru' => $siswaBaru,
                'mutasi_keluar' => $mutasiKeluar,
                'alumni' => $alumni,
                'siswa_aktif' => $siswaAktif,
                'siswa_nonaktif' => $siswaNonaktif,
                'total_prestasi' => \App\Models\RekapPrestasiSiswa::query()->when(! empty($effectiveUnitId), fn ($q) => $q->whereHas('siswa', fn ($sq) => $sq->where('unit_id', $effectiveUnitId)))->count(),
            ],
            'komposisi_gender' => [
                'laki_laki' => $lakiLaki,
                'perempuan' => $perempuan,
            ],
            'daftar_siswa' => $daftarSiswa,
            'siswa_terpilih' => $selected ? [
                'id' => $selected->id,
                'nis' => $selected->nis,
                'nama' => $selected->full_name,
                'jenis_kelamin' => $selected->gender,
                'tempat_lahir' => $selected->birth_place,
                'tanggal_lahir' => optional($selected->birth_date)->toDateString(),
                'alamat' => $selected->address,
                'status' => $selected->is_active ? 'Aktif' : 'Nonaktif',
                'kelas' => $selected->kelas?->nama_kelas ?? '-',
                'tahun_masuk' => $selected->metadata['tahun_masuk'] ?? '-',
                'orang_tua' => [
                    'nama_ayah' => $selected->metadata['nama_ayah'] ?? '-',
                    'nama_ibu' => $selected->metadata['nama_ibu'] ?? '-',
                    'no_hp' => $selected->metadata['no_hp'] ?? '-',
                    'pekerjaan_ayah' => $selected->metadata['pekerjaan_ayah'] ?? '-',
                    'pekerjaan_ibu' => $selected->metadata['pekerjaan_ibu'] ?? '-',
                ],
            ] : null,
            'kelas_rombel' => $daftarKelas,
            'laporan_siswa' => [
                'siswa_baru' => $siswaBaru,
                'mutasi_masuk' => $mutasiMasuk,
                'mutasi_keluar' => $mutasiKeluar,
                'siswa_lulus' => $alumni,
                'grafik_tahunan' => $grafik,
            ],
        ]);
    }

    private function mappedPayload(array $validated): array
    {
        $metadata = $validated['metadata'] ?? [];
        if (!empty($metadata['no_va']) && empty($metadata['nis_pembayaran'])) {
            $metadata['nis_pembayaran'] = $metadata['no_va'];
        } elseif (!empty($metadata['nis_pembayaran']) && empty($metadata['no_va'])) {
            $metadata['no_va'] = $metadata['nis_pembayaran'];
        }

        $photoCandidate = $validated['photo'] ?? $validated['foto'] ?? $metadata['foto_url'] ?? $metadata['photo'] ?? $metadata['foto'] ?? null;
        $hasExplicitPhotoRemoval = (
            (array_key_exists('photo', $validated) && empty($validated['photo'])) ||
            (array_key_exists('foto', $validated) && empty($validated['foto'])) ||
            (array_key_exists('foto_url', $metadata) && empty($metadata['foto_url']))
        );
        $resolvedPhotoPath = $this->handlePhotoData($photoCandidate);

        $payload = [
            'parent_id' => $validated['parent_id'] ?? null,
            'unit_id' => $validated['unit_id'] ?? null,
            'kelas_id' => $validated['kelas_id'] ?? null,
            'nis' => $validated['nis'],
            'nisn' => $validated['nisn'] ?? Arr::get($validated, 'metadata.nisn'),
            'full_name' => $validated['full_name'],
            'gender' => $validated['gender'],
            'birth_date' => $validated['birth_date'] ?? null,
            'birth_place' => $validated['birth_place'] ?? null,
            'address' => $validated['address'] ?? null,
            'is_active' => Arr::get($validated, 'is_active', true),
        ];

        if ($resolvedPhotoPath !== null) {
            $payload['photo'] = $resolvedPhotoPath;
            $payload['photo_thumb'] = $resolvedPhotoPath;
            $metadata['photo'] = $resolvedPhotoPath;
            $metadata['foto'] = $resolvedPhotoPath;
            $metadata['foto_url'] = str_starts_with($resolvedPhotoPath, 'http') || str_starts_with($resolvedPhotoPath, 'data:')
                ? $resolvedPhotoPath
                : asset('storage/' . ltrim($resolvedPhotoPath, '/'));
        } elseif ($hasExplicitPhotoRemoval && empty($metadata['photo']) && empty($metadata['foto'])) {
            $payload['photo'] = null;
            $payload['photo_thumb'] = null;
            unset($metadata['photo'], $metadata['foto'], $metadata['foto_url']);
        }

        $payload['metadata'] = $metadata;

        return $payload;
    }

    private function handlePhotoData(?string $photoCandidate): ?string
    {
        if (empty($photoCandidate) || !is_string($photoCandidate)) {
            return null;
        }

        $photoCandidate = trim($photoCandidate);

        // Jangan proses blob URL lokal peramban (misal blob:http://localhost:5173/...)
        if (str_starts_with($photoCandidate, 'blob:')) {
            return null;
        }

        // Jika Base64 data URI
        if (str_starts_with($photoCandidate, 'data:image/')) {
            $ext = 'jpg';
            if (preg_match('#^data:image\/(\w+);base64,#i', $photoCandidate, $m)) {
                $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
            }
            $b64 = substr($photoCandidate, strpos($photoCandidate, ',') + 1);
            $binary = base64_decode($b64, true);
            if ($binary !== false) {
                $filename = 'students/photos/std_' . Str::uuid()->toString() . '.' . $ext;
                Storage::disk('public')->put($filename, $binary);
                return $filename;
            }
            return null;
        }

        // Jika URL lengkap yang mengarah ke storage lokal
        if (str_starts_with($photoCandidate, 'http://') || str_starts_with($photoCandidate, 'https://')) {
            if (preg_match('#/storage/(.+)$#', $photoCandidate, $matches)) {
                return $matches[1];
            }
            return $photoCandidate;
        }

        // Relative path
        $clean = ltrim($photoCandidate, '/');
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }

        return $clean;
    }

    private function syncUserAvatar(Student $student): void
    {
        if ($student->user_id) {
            $user = User::find($student->user_id);
            if ($user) {
                $userMeta = $user->metadata ?? [];
                if (! empty($student->photo)) {
                    $userMeta['avatar'] = $student->photo;
                } else {
                    unset($userMeta['avatar']);
                }
                $user->metadata = $userMeta;
                $user->save();
            }
        }
    }

    public function generateVaBsi(Request $request): JsonResponse
    {
        $user = $request->user();
        $roles = $user?->roles?->pluck('name')->map(fn($r) => strtolower(preg_replace('/[\s_-]+/', '', $r)))->toArray() ?? [];
        $isAuthorized = in_array('superadmin', $roles) || in_array('admin', $roles) || in_array('operator', $roles) || in_array('tatausaha', $roles) || in_array('tu', $roles) || in_array('yayasan', $roles) || in_array('kepalasekolah', $roles);

        if (!$isAuthorized) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Super Admin, Admin, Operator, dan Tata Usaha (TU) yang dapat mengenerate Nomor VA BSI.',
            ], 403);
        }

        $siteSetting = \App\Models\SiteSetting::current();
        $prefix = $siteSetting->bsi_va_prefix ?: '9023';
        $format = $siteSetting->bsi_va_format ?: '{PREFIX}{NIS}';

        [$canAccessAllUnits, $scopedUnitId] = $this->scopeForUser($user);

        $studentId = $request->input('student_id');
        $unitId = $request->input('unit_id') ?: $scopedUnitId;
        $kelasId = $request->input('kelas_id');
        $forceOverwrite = (bool) $request->input('force_overwrite', false);

        $query = Student::query()->with('educationUnit');

        if ($studentId) {
            $query->whereKey($studentId);
        } else {
            if (!$canAccessAllUnits && $scopedUnitId) {
                $query->where('unit_id', $scopedUnitId);
            } elseif ($unitId && strtolower($unitId) !== 'all' && strtolower($unitId) !== 'semua') {
                $query->where('unit_id', $unitId);
            }

            if ($kelasId && strtolower($kelasId) !== 'all' && strtolower($kelasId) !== 'semua') {
                $query->where('kelas_id', $kelasId);
            }

            if (!$forceOverwrite) {
                // Hanya siswa yang belum memiliki no_va atau nis_pembayaran
                $query->where(function ($q) {
                    $q->whereNull('metadata->no_va')
                      ->orWhereRaw("metadata->>'no_va' = ''")
                      ->orWhereNull('metadata->nis_pembayaran')
                      ->orWhereRaw("metadata->>'nis_pembayaran' = ''");
                });
            }
        }

        $students = $query->get();
        $updatedCount = 0;
        $sampleVa = null;

        foreach ($students as $std) {
            $cleanNis = preg_replace('/\D/', '', (string) $std->nis);
            if (empty($cleanNis)) {
                continue;
            }

            if (str_contains($format, '{UNIT_CODE}')) {
                $unitCode = preg_replace('/\D/', '', (string) ($std->educationUnit?->code ?? '01'));
                $unitCodePad = str_pad($unitCode, 2, '0', STR_PAD_LEFT);
                $va = $prefix . $unitCodePad . $cleanNis;
            } else {
                $va = $prefix . $cleanNis;
            }

            $currentMeta = is_array($std->metadata) ? $std->metadata : [];
            $currentMeta['no_va'] = $va;
            $currentMeta['nis_pembayaran'] = $va;
            $currentMeta['va_bsi_bank'] = 'Bank Syariah Indonesia (BSI)';

            $std->metadata = $currentMeta;
            $std->save();

            $updatedCount++;
            if (!$sampleVa) {
                $sampleVa = [
                    'student_name' => $std->full_name,
                    'nis' => $std->nis,
                    'no_va' => $va,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Berhasil memproses $updatedCount Nomor Virtual Account (VA BSI) siswa.",
            'updated_count' => $updatedCount,
            'biller_code' => $prefix,
            'sample' => $sampleVa,
        ]);
    }

    private function scopedStudentQuery(User $user)
    {
        [$canAccessAllUnits, $unitId] = $this->scopeForUser($user);
        $query = Student::query();

        $this->applyUnitScope($query, $canAccessAllUnits, $unitId);

        return $query;
    }

    private function applyUnitScope($query, bool $canAccessAllUnits, ?string $unitId): void
    {
        if ($canAccessAllUnits) {
            return;
        }

        $query->when(
            $unitId,
            fn ($studentQuery) => $studentQuery->where('unit_id', $unitId),
            fn ($studentQuery) => $studentQuery->whereRaw('1 = 0')
        );
    }

    private function authorizedUnitId(User $user, ?string $requestedUnitId): ?string
    {
        [$canAccessAllUnits, $unitId] = $this->scopeForUser($user);

        if ($canAccessAllUnits) {
            return $requestedUnitId;
        }

        abort_unless($unitId, 403, 'Akun tidak memiliki cakupan unit pendidikan.');
        abort_if($requestedUnitId && $requestedUnitId !== $unitId, 403, 'Unit pendidikan tidak sesuai dengan cakupan akun.');

        return $unitId;
    }

    private function authorizedKelasId(?string $kelasId, ?string $unitId, ?string $currentStudentId = null): ?string
    {
        if (! $kelasId) {
            return null;
        }

        abort_unless($unitId, 422, 'Unit pendidikan wajib ditetapkan sebelum memilih kelas.');

        $kelas = Kelas::query()
            ->whereKey($kelasId)
            ->where('unit_pendidikan_id', $unitId)
            ->withCount(['siswa' => function ($q) {
                $q->where('is_active', true);
            }])
            ->first();

        abort_unless(
            $kelas,
            403,
            'Kelas tidak sesuai dengan unit pendidikan siswa.'
        );

        if ($kelas->kapasitas && (int) $kelas->kapasitas > 0) {
            $isAlreadyInThisClass = false;
            if ($currentStudentId) {
                $isAlreadyInThisClass = Student::query()
                    ->whereKey($currentStudentId)
                    ->where('kelas_id', $kelasId)
                    ->exists();
            }

            if (! $isAlreadyInThisClass && $kelas->siswa_count >= (int) $kelas->kapasitas) {
                abort(
                    422,
                    "Kuota kelas '{$kelas->nama_kelas}' sudah penuh ({$kelas->siswa_count}/{$kelas->kapasitas} siswa). Silakan pilih rombel lain."
                );
            }
        }

        return $kelasId;
    }

    private function scopeForUser(User $user): array
    {
        $accessScope = app(\App\Services\AccessScopeService::class);
        $employee = Employee::query()
            ->with([
                'position:id,name,scope_akses',
                'unit:id,name',
            ])
            ->where('user_id', $user->id)
            ->first();
        $canAccessAllUnits = $accessScope->hasGlobalScope($user)
            || $user->can('foundation.student.view')
            || $user->can('report.cross_unit.view')
            || $user->hasAnyRole([
                'Divisi Pendidikan', 'divisi_pendidikan', 'Kepala Bidang Pendidikan',
                'Divisi Kurikulum', 'Divisi Kesiswaan', 'Divisi Bahasa', 'Divisi Program Khusus',
            ])
            || $employee?->position?->scope_akses === 'semua_unit'
            || str_contains(strtolower((string) $employee?->position?->name), 'yayasan');
        $unitId = $employee?->unit_id
            ?? $accessScope->accessibleEducationUnits($user)->value('id')
            ?? data_get($user->metadata, 'unit_id')
            ?? data_get($user->metadata, 'unit_pendidikan_id');

        return [$canAccessAllUnits, $unitId, $employee];
    }

    public function export(Request $request)
    {
        [$canAccessAllUnits, $unitId] = $this->scopeForUser($request->user());
        $requestedUnitId = $request->query('unit_id') ?? $request->query('unit_pendidikan_id');

        if (! $canAccessAllUnits) {
            abort_unless($unitId, 403, 'Akun tidak memiliki cakupan unit pendidikan.');
            abort_if($requestedUnitId && $requestedUnitId !== $unitId, 403, 'Akses ekspor data lintas unit tidak diizinkan.');
            $effectiveUnitId = $unitId;
        } else {
            $effectiveUnitId = ($requestedUnitId && ! in_array(strtolower((string) $requestedUnitId), ['all', 'semua'], true))
                ? $requestedUnitId
                : null;
        }

        $query = Student::query()
            ->with(['educationUnit', 'kelas.waliKelas', 'schoolClass', 'parent', 'user'])
            ->when($effectiveUnitId, fn ($q) => $q->where('unit_id', $effectiveUnitId));

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%")
                  ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        if ($request->filled('kelas_id')) {
            $kId = $request->query('kelas_id');
            if (Str::isUuid($kId)) {
                $query->where(fn ($q) => $q->where('kelas_id', $kId)->orWhere('class_id', $kId));
            } else {
                $query->whereHas('kelas', fn ($q) => $q->where('nama_kelas', 'ilike', "%{$kId}%"));
            }
        }

        if ($request->filled('status')) {
            $st = strtolower(trim($request->query('status')));
            if ($st === 'aktif') {
                $query->where('is_active', true);
            } elseif ($st === 'mutasi') {
                $query->where(fn ($q) => $q->whereRaw("LOWER(metadata->>'status_siswa') = 'mutasi'")->orWhereNotNull('metadata->mutasi_type'));
            } elseif ($st === 'lulus' || $st === 'alumni') {
                $query->where(fn ($q) => $q->whereRaw("LOWER(metadata->>'status_siswa') in ('lulus', 'alumni')")->orWhere('metadata->is_alumni', true));
            } elseif ($st === 'nonaktif') {
                $query->where('is_active', false);
            }
        }

        $query->orderBy('full_name', 'asc');

        $format = strtolower($request->query('format', 'json'));
        if (in_array($format, ['xlsx', 'xls', 'csv'])) {
            @ini_set('memory_limit', '512M');
            @set_time_limit(180);
            $excelFormat = match ($format) {
                'xlsx' => \Maatwebsite\Excel\Excel::XLSX,
                'xls' => \Maatwebsite\Excel\Excel::XLS,
                'csv' => \Maatwebsite\Excel\Excel::CSV,
            };
            $filename = 'data_siswa_' . date('Ymd_His') . '.' . $format;
            return Excel::download(new StudentExport($query), $filename, $excelFormat);
        }

        $students = $query->get();
        $exporter = new StudentExport($query);
        $headings = $exporter->headings();

        $rows = $students->map(function ($std) use ($exporter) {
            return $exporter->map($std);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Data siswa berhasil diexport.',
            'headers' => $headings,
            'data' => $rows,
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $overwrite = filter_var($request->input('overwrite', false), FILTER_VALIDATE_BOOLEAN);
        $rows = $request->input('data', []);
        if (is_string($rows)) {
            $decoded = json_decode($rows, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $rows = $decoded;
            }
        }

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
            $tmpDir = storage_path('app/imports');
            if (! is_dir($tmpDir)) {
                @mkdir($tmpDir, 0755, true);
            }
            $tmpName = 'import_' . uniqid() . '.' . $ext;
            $file->move($tmpDir, $tmpName);
            $tmpPath = $tmpDir . '/' . $tmpName;

            try {
                if (in_array($ext, ['csv', 'txt'])) {
                    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                } elseif ($ext === 'xls') {
                    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xls();
                } else {
                    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
                }
                $spreadsheet = $reader->load($tmpPath);
                $sheetData = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
                if (count($sheetData) > 1) {
                    $headers = array_map(function ($h) {
                        $norm = strtolower(trim((string)$h));
                        $norm = str_replace([' ', '_', '-', '(', ')', '/', '.'], '', $norm);
                        return $norm;
                    }, $sheetData[0]);

                    $rows = [];
                    for ($i = 1; $i < count($sheetData); $i++) {
                        $rawRow = $sheetData[$i];
                        if (empty(array_filter($rawRow, fn($v) => $v !== null && $v !== ''))) {
                            continue;
                        }
                        $item = [];
                        foreach ($headers as $idx => $normHeader) {
                            $val = $rawRow[$idx] ?? null;
                            if (in_array($normHeader, ['nis', 'nomorinduk', 'nomorinduksiswa', 'nissekolah'])) {
                                $item['nis'] = (string)$val;
                            } elseif (in_array($normHeader, ['nisn', 'nisnnasional'])) {
                                $item['nisn'] = (string)$val;
                            } elseif (in_array($normHeader, ['fullname', 'namalengkap', 'nama'])) {
                                $item['full_name'] = (string)$val;
                            } elseif (in_array($normHeader, ['gender', 'jeniskelamin', 'jk'])) {
                                $item['gender'] = (string)$val;
                            } elseif (in_array($normHeader, ['unitid', 'unit', 'unitpendidikan'])) {
                                $item['unit_id'] = $val;
                            } elseif (in_array($normHeader, ['kelasid', 'kelas', 'keterangankelas', 'rombel'])) {
                                $item['kelas_id'] = $val;
                            } else {
                                $item[$normHeader] = $val;
                            }
                        }
                        $rows[] = $item;
                    }
                }
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Gagal membaca berkas import: ' . $e->getMessage(),
                ], 422);
            } finally {
                @unlink($tmpPath);
            }
        }

        if (! is_array($rows) || empty($rows)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payload data impor siswa tidak boleh kosong.',
            ], 422);
        }

        $allUnits = EducationUnit::all();
        $allClasses = Kelas::all();

        $berhasil = 0;
        $diperbarui = 0;
        $gagal = 0;
        $duplikat = 0;
        $errors = [];
        $duplicates = [];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 1;
            $nama = trim($row['full_name'] ?? $row['namalengkap'] ?? $row['nama'] ?? '');
            $nis = trim($row['nis'] ?? '');
            $nisn = trim($row['nisn'] ?? '');

            if (empty($nama) || empty($nis)) {
                $gagal++;
                $errors[] = "Baris {$rowNum}: Nama lengkap dan NIS siswa wajib diisi.";
                continue;
            }

            $nama = preg_replace('/\s+/', ' ', $nama);
            $nis = preg_replace('/\s+/', ' ', $nis);
            $cleanNisn = trim((string)$nisn);
            $cleanNisn = ($cleanNisn !== '' && $cleanNisn !== '-' && $cleanNisn !== '0') ? $cleanNisn : null;

            // Resolve Unit ID safely to prevent UUID cast errors in PostgreSQL
            $unitVal = $row['unit_id'] ?? $row['unit'] ?? $row['unitpendidikan'] ?? null;
            $resolvedUnitId = null;
            if ($unitVal) {
                $strUnit = trim((string) $unitVal);
                if (Str::isUuid($strUnit)) {
                    $resolvedUnitId = $strUnit;
                } else {
                    $cleanUnit = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $strUnit));
                    $matchedUnit = $allUnits->first(function ($u) use ($cleanUnit) {
                        $uName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $u->name));
                        $uCode = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $u->code ?? ''));
                        return str_contains($cleanUnit, $uName) || str_contains($uName, $cleanUnit) || ($uCode && str_contains($cleanUnit, $uCode));
                    });
                    $resolvedUnitId = $matchedUnit?->id;
                }
            }

            // Resolve Kelas ID safely to prevent UUID cast errors in PostgreSQL
            $classVal = $row['kelas_id'] ?? $row['kelas'] ?? $row['keterangankelas'] ?? $row['rombel'] ?? null;
            $resolvedKelasId = null;
            if ($classVal) {
                $strClass = trim((string) $classVal);
                if (Str::isUuid($strClass)) {
                    $resolvedKelasId = $strClass;
                } else {
                    $cleanClass = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $strClass));
                    $matchedClass = $allClasses->first(function ($c) use ($cleanClass, $resolvedUnitId) {
                        $cName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $c->nama_kelas));
                        $unitMatch = $resolvedUnitId ? ($c->unit_pendidikan_id === $resolvedUnitId) : true;
                        return $unitMatch && ($cleanClass === $cName || str_contains($cleanClass, $cName));
                    });
                    $resolvedKelasId = $matchedClass?->id;
                }
            }

            // Check existing student
            $existing = null;
            if (! empty($nis)) {
                $existing = Student::withTrashed()->where('nis', $nis)->first();
            }
            if (! $existing && $cleanNisn) {
                $existing = Student::withTrashed()->where('nisn', $cleanNisn)->first();
            }

            if ($existing) {
                if ($overwrite) {
                    try {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }
                        $updateData = [
                            'full_name' => $nama,
                            'gender' => in_array(strtolower($row['gender'] ?? $row['jeniskelamin'] ?? ''), ['female', 'p', 'perempuan']) ? 'female' : 'male',
                            'is_active' => true,
                        ];
                        if ($cleanNisn) $updateData['nisn'] = $cleanNisn;
                        if ($resolvedUnitId) $updateData['unit_id'] = $resolvedUnitId;
                        if ($resolvedKelasId) $updateData['kelas_id'] = $resolvedKelasId;
                        if (! empty($row['birth_date'])) $updateData['birth_date'] = $row['birth_date'];
                        if (! empty($row['birth_place'])) $updateData['birth_place'] = $row['birth_place'];
                        if (! empty($row['address']) || ! empty($row['alamatsiswa'])) $updateData['address'] = $row['address'] ?? $row['alamatsiswa'];

                        $existing->update($updateData);
                        $diperbarui++;
                        $duplicates[] = [
                            'baris' => $rowNum,
                            'kode' => $nis,
                            'nama' => $nama,
                            'status' => 'Ditimpa',
                            'keterangan' => 'Data siswa berhasil diperbarui (ditimpa).',
                        ];
                    } catch (\Throwable $e) {
                        $gagal++;
                        $errors[] = "Baris {$rowNum}: Gagal memperbarui siswa '{$nama}': " . $e->getMessage();
                    }
                    continue;
                } else {
                    $duplikat++;
                    $duplicates[] = [
                        'baris' => $rowNum,
                        'kode' => $nis,
                        'nama' => $nama,
                        'status' => 'Dilewati',
                        'keterangan' => "Siswa dengan NIS '{$nis}' atau NISN '{$cleanNisn}' sudah terdaftar (mode timpa tidak aktif).",
                    ];
                    $errors[] = "Baris {$rowNum}: Siswa '{$nama}' dilewati karena NIS '{$nis}' atau NISN sudah terdaftar.";
                    continue;
                }
            }

            $rowMetadata = [];
            foreach ($row as $k => $v) {
                if (! in_array($k, ['nis', 'nisn', 'full_name', 'gender', 'unit_id', 'unit', 'unitpendidikan', 'kelas_id', 'kelas', 'keterangankelas', 'rombel', 'birth_date', 'birth_place', 'address'])) {
                    $rowMetadata[$k] = $v;
                }
            }

            try {
                Student::query()->create([
                    'nis' => $nis,
                    'nisn' => $cleanNisn,
                    'full_name' => $nama,
                    'gender' => in_array(strtolower($row['gender'] ?? $row['jeniskelamin'] ?? ''), ['female', 'p', 'perempuan']) ? 'female' : 'male',
                    'unit_id' => $resolvedUnitId,
                    'kelas_id' => $resolvedKelasId,
                    'birth_date' => ! empty($row['birth_date']) ? $row['birth_date'] : null,
                    'birth_place' => $row['birth_place'] ?? null,
                    'address' => $row['address'] ?? $row['alamatsiswa'] ?? null,
                    'is_active' => true,
                    'metadata' => $rowMetadata,
                ]);
                $berhasil++;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $ue) {
                $duplikat++;
                $duplicates[] = [
                    'baris' => $rowNum,
                    'kode' => $nis,
                    'nama' => $nama,
                    'status' => 'Dilewati',
                    'keterangan' => "Siswa '{$nama}' (NIS: {$nis}) dilewati karena kunci unik sudah ada.",
                ];
                $errors[] = "Baris {$rowNum}: Siswa '{$nama}' (NIS: {$nis}) dilewati karena terdapat kunci unik (NIS/NISN) yang sudah terdaftar.";
                continue;
            } catch (\Throwable $e) {
                $gagal++;
                $errors[] = "Baris {$rowNum}: Siswa '{$nama}' gagal disimpan: ".$e->getMessage();
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => "Proses impor selesai. Berhasil: {$berhasil}, Diperbarui: {$diperbarui}, Duplikat/Skip: {$duplikat}, Gagal: {$gagal}.",
            'data' => [
                'total' => count($rows),
                'berhasil' => $berhasil,
                'diperbarui' => $diperbarui,
                'duplikat' => $duplikat,
                'gagal' => $gagal,
                'overwrite' => $overwrite,
                'duplicates' => $duplicates,
                'errors' => $errors,
            ],
        ]);
    }

    public function template(): JsonResponse
    {
        $exporter = new StudentExport(Student::query());
        return response()->json([
            'headers' => $exporter->headings(),
        ]);
    }

    /**
     * Buka atau tutup kunci akses portal siswa secara manual (tanpa melunasi tagihan SIPDEI).
     * Khusus Super Admin, Operator Sekolah, dan Tata Usaha.
     */
    public function portalGateOverride(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        [$canAccessAllUnits, $unitId] = $this->scopeForUser($user);
        if (! $canAccessAllUnits) {
            abort_unless($unitId && $student->unit_id === $unitId, 403, 'Akses lintas unit tidak diizinkan.');
        }

        $validated = $request->validate([
            'unlocked' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
            'unlocked_until' => ['nullable', 'date'],
            'unlocked_menus' => ['nullable', 'array'],
            'unlocked_menus.*' => ['string'],
        ]);

        $unlocked = (bool) $validated['unlocked'];
        $metadata = is_array($student->metadata) ? $student->metadata : [];
        if ($unlocked && array_key_exists('unlocked_menus', $validated) && is_array($validated['unlocked_menus'])) {
            $metadata['portal_gate_unlocked_menus'] = array_values(array_unique(array_intersect(
                array_map('strval', $validated['unlocked_menus']),
                \App\Services\ChildPortalGateService::STUDENT_MENU_KEYS
            )));
        } else {
            unset($metadata['portal_gate_unlocked_menus']);
        }

        $student->update([
            'portal_gate_unlocked' => $unlocked,
            'portal_gate_unlocked_until' => $unlocked && ! empty($validated['unlocked_until'])
                ? \Carbon\Carbon::parse($validated['unlocked_until'])->endOfDay()
                : null,
            'portal_gate_unlock_reason' => $unlocked
                ? (trim((string) ($validated['reason'] ?? '')) ?: 'Dibuka manual oleh Admin / Operator / Tata Usaha')
                : null,
            'portal_gate_unlocked_by' => $unlocked ? $user->id : null,
            'metadata' => $metadata,
        ]);

        try {
            $parentUserIds = collect();
            if ($student->parent && $student->parent->user_id) {
                $parentUserIds->push($student->parent->user_id);
            }
            $linkedParentUserIds = \App\Models\StudentParent::query()
                ->join('parents', 'parents.id', '=', 'student_parents.parent_id')
                ->where('student_parents.student_id', $student->id)
                ->whereNotNull('parents.user_id')
                ->pluck('parents.user_id');
            $parentUserIds = $parentUserIds->merge($linkedParentUserIds)->unique()->filter();
            foreach ($parentUserIds as $pUid) {
                \Illuminate\Support\Facades\Cache::forget("portal_children_user_{$pUid}");
            }
        } catch (\Throwable $e) {
            // Non-blocking cache invalidation
        }

        return response()->json([
            'status' => 'success',
            'message' => $unlocked
                ? 'Akses portal siswa berhasil dibuka (tanpa pelunasan tagihan).'
                : 'Kunci akses portal siswa dikembalikan ke status tagihan SIPDEI.',
            'data' => [
                'id' => $student->id,
                'portal_gate_unlocked' => (bool) $student->portal_gate_unlocked,
                'portal_gate_unlocked_until' => $student->portal_gate_unlocked_until?->toIso8601String(),
                'portal_gate_unlock_reason' => $student->portal_gate_unlock_reason,
            ],
        ]);
    }
}
