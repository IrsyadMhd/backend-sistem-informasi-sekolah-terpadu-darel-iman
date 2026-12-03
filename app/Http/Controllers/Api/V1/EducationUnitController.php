<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\EducationUnitExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\IndexRequest;
use App\Http\Requests\V1\StoreEducationUnitRequest;
use App\Http\Requests\V1\UpdateEducationUnitRequest;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\JenisUnitPendidikan;
use App\Models\Student;
use App\Services\AccessScopeService;
use App\Services\CodeGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class EducationUnitController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $accessScope,
    ) {}

    public function index(IndexRequest $request): JsonResponse
    {
        $search = (string) $request->validated('search', '');
        $perPage = (int) $request->validated('per_page', 10);
        $level = $request->query('level');
        $city = $request->query('city');
        $province = $request->query('province');
        $status = $request->query('status');
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $scopedUnits = $this->accessScope->accessibleEducationUnits($request->user());
        $unitIds = (clone $scopedUnits)->pluck('education_units.id');

        $data = (clone $scopedUnits)
            ->withCount([
                'students as total_siswa',
                'students as total_siswa_laki' => fn ($query) => $query->whereIn(DB::raw('LOWER(gender)'), ['l', 'laki-laki', 'male']),
                'students as total_siswa_perempuan' => fn ($query) => $query->whereIn(DB::raw('LOWER(gender)'), ['p', 'perempuan', 'female']),
                'employees as total_guru' => fn ($query) => $this->teacherQuery($query),
            ])
            ->when($search !== '', function ($query) use ($search, $likeOp) {
                $query->where(function ($subQuery) use ($search, $likeOp) {
                    $subQuery
                        ->where('code', $likeOp, "%{$search}%")
                        ->orWhere('name', $likeOp, "%{$search}%")
                        ->orWhere('level', $likeOp, "%{$search}%")
                        ->orWhere('description', $likeOp, "%{$search}%")
                        ->orWhere('metadata->city', $likeOp, "%{$search}%")
                        ->orWhere('metadata->province', $likeOp, "%{$search}%")
                        ->orWhere('metadata->principal_name', $likeOp, "%{$search}%");
                });
            })
            ->when($level, function ($query) use ($level) {
                $query->where('level', $level);
            })
            ->when($city, function ($query) use ($city) {
                $query->where('metadata->city', $city);
            })
            ->when($province, function ($query) use ($province) {
                $query->where('metadata->province', $province);
            })
            ->when($status !== null && $status !== '', function ($query) use ($status) {
                if ($status === 'aktif' || $status === '1' || $status === 'true') {
                    $query->where('is_active', true);
                } elseif ($status === 'nonaktif' || $status === '0' || $status === 'false') {
                    $query->where('is_active', false);
                }
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('name')
            ->paginate($perPage);

        $extraData = \Illuminate\Support\Facades\Cache::remember('edu_units_meta_' . md5($unitIds->sort()->join(',')), 60, function () use ($unitIds, $scopedUnits) {
            $employees = Employee::query()->whereIn('unit_id', $unitIds);
            $this->teacherQuery($employees);

            $metadataOptions = (clone $scopedUnits)
                ->get(['level', 'metadata'])
                ->reduce(function (array $options, EducationUnit $unit) {
                    if ($unit->level) {
                        $options['levels'][] = $unit->level;
                    }
                    if ($unit->metadata['city'] ?? null) {
                        $options['cities'][] = $unit->metadata['city'];
                    }
                    if ($unit->metadata['province'] ?? null) {
                        $options['provinces'][] = $unit->metadata['province'];
                    }

                    return $options;
                }, [
                    'levels' => JenisUnitPendidikan::query()
                        ->where('status', true)
                        ->pluck('singkatan')
                        ->filter()
                        ->values()
                        ->all(),
                    'cities' => [],
                    'provinces' => [],
                ]);

            foreach ($metadataOptions as $key => $values) {
                $metadataOptions[$key] = collect($values)->unique()->sort()->values()->all();
            }

            return [
                'statistics' => [
                    'total_unit' => $unitIds->count(),
                    'total_siswa' => Student::query()->whereIn('unit_id', $unitIds)->count(),
                    'total_tenaga_pendidik' => $employees->count(),
                    'total_unit_aktif' => (clone $scopedUnits)->where('is_active', true)->count(),
                ],
                'filter_options' => $metadataOptions,
            ];
        });

        return response()->json(array_merge($data->toArray(), $extraData));
    }

    public function store(StoreEducationUnitRequest $request): JsonResponse
    {
        $educationUnit = EducationUnit::query()->create($this->mappedPayload($request->validated()));

        return response()->json([
            'message' => 'Data unit pendidikan berhasil disimpan.',
            'data' => $educationUnit,
        ], 201);
    }

    public function show(Request $request, EducationUnit|string $education_unit): JsonResponse
    {
        $model = $this->scopedUnit($request->user(), $education_unit);
        $model->loadCount([
            'students as total_siswa',
            'students as total_siswa_laki' => fn ($query) => $query->whereIn(DB::raw('LOWER(gender)'), ['l', 'laki-laki', 'male']),
            'students as total_siswa_perempuan' => fn ($query) => $query->whereIn(DB::raw('LOWER(gender)'), ['p', 'perempuan', 'female']),
            'employees as total_guru' => fn ($query) => $this->teacherQuery($query),
        ]);

        return response()->json($model);
    }

    public function update(UpdateEducationUnitRequest $request, EducationUnit|string $education_unit): JsonResponse
    {
        $model = $this->scopedUnit($request->user(), $education_unit);
        $model->update($this->mappedPayload($request->validated(), $model->code));

        return response()->json([
            'message' => 'Data unit pendidikan berhasil diperbarui.',
            'data' => $model->fresh(),
        ]);
    }

    public function destroy(Request $request, EducationUnit|string $education_unit): JsonResponse
    {
        $model = $this->scopedUnit($request->user(), $education_unit);
        $model->delete();

        return response()->json([
            'message' => 'Data unit pendidikan berhasil dihapus.',
        ]);
    }

    /**
     * Ekspor data master unit pendidikan berdasarkan filter aktif.
     */
    public function export(Request $request)
    {
        $search = (string) $request->query('search', '');
        $level = $request->query('level');
        $city = $request->query('city');
        $province = $request->query('province');
        $status = $request->query('status');
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $scopedUnits = $this->accessScope->accessibleEducationUnits($request->user());

        $query = (clone $scopedUnits)
            ->withCount([
                'students as total_siswa',
                'students as total_siswa_laki' => fn ($query) => $query->whereIn(DB::raw('LOWER(gender)'), ['l', 'laki-laki', 'male']),
                'students as total_siswa_perempuan' => fn ($query) => $query->whereIn(DB::raw('LOWER(gender)'), ['p', 'perempuan', 'female']),
                'employees as total_guru' => fn ($query) => $this->teacherQuery($query),
            ])
            ->when($search !== '', function ($query) use ($search, $likeOp) {
                $query->where(function ($subQuery) use ($search, $likeOp) {
                    $subQuery
                        ->where('code', $likeOp, "%{$search}%")
                        ->orWhere('name', $likeOp, "%{$search}%")
                        ->orWhere('level', $likeOp, "%{$search}%")
                        ->orWhere('description', $likeOp, "%{$search}%")
                        ->orWhere('metadata->city', $likeOp, "%{$search}%")
                        ->orWhere('metadata->province', $likeOp, "%{$search}%")
                        ->orWhere('metadata->principal_name', $likeOp, "%{$search}%");
                });
            })
            ->when($level, fn ($q) => $q->where('level', $level))
            ->when($city, fn ($q) => $q->where('metadata->city', $city))
            ->when($province, fn ($q) => $q->where('metadata->province', $province))
            ->when($status !== null && $status !== '', function ($query) use ($status) {
                if ($status === 'aktif' || $status === '1' || $status === 'true') {
                    $query->where('is_active', true);
                } elseif ($status === 'nonaktif' || $status === '0' || $status === 'false') {
                    $query->where('is_active', false);
                }
            });

        $format = strtolower($request->query('format', 'json'));
        if (in_array($format, ['xlsx', 'xls', 'csv'])) {
            $excelFormat = match ($format) {
                'xlsx' => \Maatwebsite\Excel\Excel::XLSX,
                'xls' => \Maatwebsite\Excel\Excel::XLS,
                'csv' => \Maatwebsite\Excel\Excel::CSV,
            };
            $filename = 'data_unit_pendidikan_' . date('Ymd_His') . '.' . $format;
            return Excel::download(new EducationUnitExport($query->orderBy('name', 'asc')), $filename, $excelFormat);
        }

        $units = $query->orderBy('name', 'asc')->get();

        $data = $units->map(function ($unit, $index) {
            $meta = $unit->metadata ?? [];
            return [
                'no' => $index + 1,
                'code' => $unit->code,
                'name' => $unit->name,
                'level' => $unit->level ?? '-',
                'npsn' => $meta['npsn'] ?? '-',
                'address' => $meta['address'] ?? '-',
                'city' => $meta['city'] ?? '-',
                'province' => $meta['province'] ?? '-',
                'principal_name' => $meta['principal_name'] ?? $meta['kepala_unit'] ?? '-',
                'total_guru' => $unit->total_guru ?? 0,
                'total_siswa' => $unit->total_siswa ?? 0,
                'total_siswa_laki' => $unit->total_siswa_laki ?? 0,
                'total_siswa_perempuan' => $unit->total_siswa_perempuan ?? 0,
                'status' => $unit->is_active ? 'Aktif' : 'Nonaktif',
                'created_at' => $unit->created_at ? $unit->created_at->format('Y-m-d H:i:s') : '-',
            ];
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Data ekspor unit pendidikan berhasil dibuat.',
            'data' => $data,
        ]);
    }

    /**
     * Impor batch data unit pendidikan dari array rows.
     */
    public function import(Request $request): JsonResponse
    {
        $rows = $request->input('data', []);

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
            $tmpDir = storage_path('app/imports');
            if (! is_dir($tmpDir)) {
                @mkdir($tmpDir, 0755, true);
            }
            $tmpName = 'import_unit_' . uniqid() . '.' . $ext;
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
                        return str_replace([' ', '_', '-', '.', ':', '/'], '', $norm);
                    }, $sheetData[0]);

                    $rows = [];
                    for ($i = 1; $i < count($sheetData); $i++) {
                        $rawRow = $sheetData[$i];
                        if (empty(array_filter($rawRow, fn($v) => $v !== null && $v !== ''))) {
                            continue;
                        }
                        $item = [];
                        foreach ($headers as $idx => $normHeader) {
                            $val = isset($rawRow[$idx]) ? trim((string)$rawRow[$idx]) : '';
                            if (in_array($normHeader, ['kode', 'kodeunit', 'code', 'unitcode'])) {
                                $item['kode'] = $val;
                            } elseif (in_array($normHeader, ['nama', 'namaunit', 'namaunitpendidikan', 'name', 'unitname'])) {
                                $item['nama'] = $val;
                            } elseif (in_array($normHeader, ['jenjang', 'tingkat', 'level', 'jenjangpendidikan'])) {
                                $item['tingkat'] = $val;
                            } elseif (in_array($normHeader, ['npsn'])) {
                                $item['npsn'] = $val;
                            } elseif (in_array($normHeader, ['alamat', 'address', 'alamatunit'])) {
                                $item['alamat'] = $val;
                            } elseif (in_array($normHeader, ['kota', 'city', 'kabupaten', 'kabupatenkota'])) {
                                $item['city'] = $val;
                            } elseif (in_array($normHeader, ['provinsi', 'province'])) {
                                $item['province'] = $val;
                            } elseif (in_array($normHeader, ['namapimpinan', 'pimpinan', 'kepalasekolah', 'kepalaunit', 'principalname'])) {
                                $item['principal_name'] = $val;
                            } elseif (in_array($normHeader, ['email', 'emailunit'])) {
                                $item['email'] = $val;
                            } elseif (in_array($normHeader, ['telepon', 'notelepon', 'notelp', 'phone', 'nohp'])) {
                                $item['phone'] = $val;
                            } elseif (in_array($normHeader, ['status', 'isactive', 'statusaktif'])) {
                                $item['is_active'] = !in_array(strtolower($val), ['nonaktif', '0', 'false', 'inactive']);
                            }
                        }
                        if (!empty($item['nama']) || !empty($item['kode'])) {
                            $rows[] = $item;
                        }
                    }
                }
                @unlink($tmpPath);
            } catch (\Exception $e) {
                @unlink($tmpPath);
                return response()->json([
                    'status' => 'error',
                    'message' => 'Gagal membaca berkas: ' . $e->getMessage(),
                ], 422);
            }
        }

        if (! is_array($rows) || empty($rows)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payload data impor tidak boleh kosong atau tidak ada baris data yang valid.',
            ], 422);
        }

        $overwrite = filter_var($request->input('overwrite', false), FILTER_VALIDATE_BOOLEAN);

        $berhasil = 0;
        $diperbarui = 0;
        $duplikat = 0;
        $gagal = 0;
        $duplicates = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 1;
            $name = trim($row['nama'] ?? $row['name'] ?? '');
            $code = trim($row['kode'] ?? $row['code'] ?? '');
            $level = trim($row['tingkat'] ?? $row['level'] ?? '');

            if (empty($name)) {
                $gagal++;
                $errors[] = "Baris {$rowNum}: Nama unit pendidikan wajib diisi.";
                continue;
            }

            // Normalisasi multiple space
            $name = preg_replace('/\s+/', ' ', $name);
            if (! empty($code)) {
                $code = preg_replace('/\s+/', ' ', $code);
            }

            // Check duplicate by code or name
            $existing = null;
            if (! empty($code)) {
                $existing = EducationUnit::withTrashed()->where('code', $code)->first();
            }
            if (! $existing) {
                $existing = EducationUnit::withTrashed()->where('name', $name)->first();
            }

            try {
                $payload = $this->mappedPayload([
                    'code' => $code ?: null,
                    'name' => $name,
                    'level' => $level ?: null,
                    'description' => $row['description'] ?? null,
                    'is_active' => isset($row['is_active']) ? filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN) : true,
                    'metadata' => [
                        'npsn' => $row['npsn'] ?? null,
                        'email' => $row['email'] ?? null,
                        'phone' => $row['phone'] ?? $row['telepon'] ?? null,
                        'address' => $row['address'] ?? $row['alamat'] ?? null,
                        'city' => $row['city'] ?? $row['kabupaten_kota'] ?? 'Padang',
                        'province' => $row['province'] ?? $row['provinsi'] ?? 'Sumatera Barat',
                        'principal_name' => $row['principal_name'] ?? $row['pimpinan'] ?? null,
                    ],
                ]);

                if ($existing) {
                    if ($overwrite) {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }
                        $existing->update($payload);
                        $diperbarui++;
                        $duplicates[] = [
                            'baris' => $rowNum,
                            'kode' => $existing->code ?: $code ?: '-',
                            'nama' => $name,
                            'status' => 'Ditimpa',
                            'keterangan' => "Unit pendidikan '{$name}' sudah ada dan berhasil ditimpa.",
                        ];
                    } else {
                        $duplikat++;
                        $duplicates[] = [
                            'baris' => $rowNum,
                            'kode' => $existing->code ?: $code ?: '-',
                            'nama' => $name,
                            'status' => 'Duplikat (Dilewati)',
                            'keterangan' => "Unit pendidikan '{$name}' sudah terdaftar dan dilewati karena opsi timpa tidak aktif.",
                        ];
                    }
                    continue;
                }

                EducationUnit::query()->create($payload);
                $berhasil++;
            } catch (\Exception $e) {
                $gagal++;
                $errors[] = "Baris {$rowNum}: ".$e->getMessage();
            }
        }

        $msgParts = [];
        if ($berhasil > 0) $msgParts[] = "{$berhasil} baru ditambahkan";
        if ($diperbarui > 0) $msgParts[] = "{$diperbarui} berhasil ditimpa";
        if ($duplikat > 0) $msgParts[] = "{$duplikat} duplikat dilewati";
        if ($gagal > 0) $msgParts[] = "{$gagal} gagal";
        $summary = $msgParts ? implode(', ', $msgParts) : 'Tidak ada baris data yang diproses';

        return response()->json([
            'status' => 'success',
            'message' => "Proses impor selesai: {$summary}.",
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

    /**
     * Dapatkan struktur template impor unit pendidikan.
     */
    public function template(): JsonResponse
    {
        return response()->json([
            'headers' => ['kode', 'nama', 'tingkat', 'npsn', 'email', 'telepon', 'pimpinan'],
            'sample' => [
                'kode' => 'UNIT-001',
                'nama' => 'SDIT 1 Dar el-Iman',
                'tingkat' => 'SDIT',
                'npsn' => '10304567',
                'email' => 'sdit1@dareliman.sch.id',
                'telepon' => '0751-123456',
                'pimpinan' => 'Ustadz Ahmad',
            ],
        ]);
    }

    private function scopedUnit($user, EducationUnit|string $educationUnit): EducationUnit
    {
        $id = $educationUnit instanceof EducationUnit ? $educationUnit->getKey() : $educationUnit;

        return $this->accessScope
            ->accessibleEducationUnits($user)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function mappedPayload(array $validated, ?string $existingCode = null): array
    {
        $code = $validated['code'] ?? null;
        $level = $validated['level'] ?? null;

        if (empty($code)) {
            if (! empty($existingCode)) {
                $code = $existingCode;
            } else {
                $rawPrefix = preg_replace('/[^A-Za-z0-9]/', '', $level ?? 'UP');
                $prefix = strtoupper(substr($rawPrefix ?: 'UP', 0, 10));
                $code = CodeGeneratorService::generate('unit_code', null, null, ['extra' => $prefix]);
            }
        }

        $jenisUnitId = $validated['jenis_unit_id'] ?? null;
        if (empty($jenisUnitId) && ! empty($level)) {
            $jenisUnitId = JenisUnitPendidikan::query()
                ->where('singkatan', $level)
                ->orWhere('kode_jenis', $level)
                ->orWhere('nama_jenis', $level)
                ->value('uuid');
        }
        if (empty($jenisUnitId)) {
            $jenisUnitId = JenisUnitPendidikan::query()->value('uuid');
        }

        $metadata = $validated['metadata'] ?? [];
        if (isset($validated['program_type'])) {
            $metadata['program_type'] = $validated['program_type'];
        }
        if (isset($validated['jam_masuk'])) {
            $metadata['jam_masuk'] = $validated['jam_masuk'];
        }
        if (isset($validated['jam_pulang'])) {
            $metadata['jam_pulang'] = $validated['jam_pulang'];
        }
        if (isset($validated['jam_kegiatan'])) {
            $metadata['jam_kegiatan'] = $validated['jam_kegiatan'];
        }
        if (isset($validated['latitude'])) {
            $metadata['latitude'] = $validated['latitude'];
        }
        if (isset($validated['longitude'])) {
            $metadata['longitude'] = $validated['longitude'];
        }
        if (isset($validated['radius_meter'])) {
            $metadata['radius_meter'] = $validated['radius_meter'];
        }
        if (array_key_exists('cbt_enabled', $validated) && $validated['cbt_enabled'] !== null) {
            $metadata['cbt_enabled'] = (bool) $validated['cbt_enabled'];
        }

        $payload = [
            'code' => $code,
            'name' => $validated['name'],
            'level' => $level,
            'program_type' => $validated['program_type'] ?? 'fullday',
            'jam_masuk' => $validated['jam_masuk'] ?? null,
            'jam_pulang' => $validated['jam_pulang'] ?? null,
            'jam_kegiatan' => $validated['jam_kegiatan'] ?? null,
            'latitude' => isset($validated['latitude']) && $validated['latitude'] !== '' && $validated['latitude'] !== null ? (float) $validated['latitude'] : null,
            'longitude' => isset($validated['longitude']) && $validated['longitude'] !== '' && $validated['longitude'] !== null ? (float) $validated['longitude'] : null,
            'radius_meter' => isset($validated['radius_meter']) && $validated['radius_meter'] !== '' && $validated['radius_meter'] !== null ? (int) $validated['radius_meter'] : 100,
            'description' => $validated['description'] ?? null,
            'is_active' => Arr::get($validated, 'is_active', true),
            'metadata' => $metadata,
        ];

        if (! empty($jenisUnitId)) {
            $payload['jenis_unit_id'] = $jenisUnitId;
        }

        return $payload;
    }

    /**
     * Identifikasi guru kanonis: bridge Teacher, penugasan mengajar, atau jabatan
     * pendidik yang sudah direkonsiliasi. Tidak memakai status_pegawai sebagai tebakan.
     */
    private function teacherQuery($query)
    {
        return $query->where(function ($teacher) {
            $teacher
                ->whereHas('teacherBridge')
                ->orWhereHas('teachings', fn ($teaching) => $teaching->where('aktif', true))
                ->orWhereHas('position', function ($position) {
                    $position
                        ->whereIn('level_jabatan', [8, 9])
                        ->orWhere(function ($name) {
                            $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                            $name->where('name', $likeOp, '%guru%')
                                ->orWhere('name', $likeOp, '%pendidik%');
                        });
                });
        });
    }
}
