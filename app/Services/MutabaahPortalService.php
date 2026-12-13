<?php

namespace App\Services;

use App\Models\MutabaahDailyHeader;
use App\Models\MutabaahParentSignature;
use App\Models\ParentModel;
use App\Models\Student;
use App\Models\TahfizhDailyLog;
use App\Models\User;
use App\Models\WorshipAttendanceDetail;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class MutabaahPortalService
{
    public function children(User $user, array $filters = [])
    {
        $parent = ParentModel::where('user_id', $user->id)->first();
        if ($parent) {
            return $this->parentStudents($parent)->with(['educationUnit:id,name,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name'])
                ->orderBy('full_name')->get()->map(fn (Student $student) => [
                    'id' => $student->id, 'name' => $student->full_name, 'nis' => $student->nis,
                    'photo' => data_get($student->metadata, 'photo'), 'unit' => $student->educationUnit?->name,
                    'class_name' => $student->kelas?->nama_kelas ?? $student->kelas?->name ?? $student->schoolClass?->name,
                    'unit_id' => $student->unit_id,
                    'class_id' => $student->kelas_id ?? $student->class_id,
                ]);
        }

        // Fallback untuk Kepala Sekolah / Admin / Teacher / Musyrif / TU: tampilkan santri aktif berdasar scope unit
        $accessScope = app(\App\Services\AccessScopeService::class);
        $query = Student::with(['educationUnit:id,name,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name'])
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            });

        if (! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->filter()->values();
            if (! empty($filters['unit_id'])) {
                $accessScope->assertEducationUnitAccess($user, (string) $filters['unit_id']);
                $query->where('unit_id', $filters['unit_id']);
            } else {
                $query->whereIn('unit_id', $allowedUnitIds);
            }
        } elseif (! empty($filters['unit_id'])) {
            $unitId = $filters['unit_id'];
            $query->where('unit_id', $unitId);
        }
        if (! empty($filters['class_id'])) {
            $classId = $filters['class_id'];
            $query->where(function ($q) use ($classId) {
                $q->where('kelas_id', $classId)->orWhere('class_id', $classId);
            });
        }
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('full_name')
            ->limit(100)
            ->get()
            ->map(fn (Student $student) => [
                'id' => $student->id, 'name' => $student->full_name, 'nis' => $student->nis,
                'photo' => data_get($student->metadata, 'photo'), 'unit' => $student->educationUnit?->name,
                'class_name' => $student->kelas?->nama_kelas ?? $student->kelas?->name ?? $student->schoolClass?->name,
                'unit_id' => $student->unit_id,
                'class_id' => $student->kelas_id ?? $student->class_id,
            ]);
    }

    public function parentStudent(User $user, string $studentId): Student
    {
        $hasRolesTable = Schema::hasTable('roles');

        // 1. Jika pengguna adalah Siswa: hanya boleh mengakses data dirinya sendiri
        if ($hasRolesTable && $user->hasRole(['Siswa', 'siswa', 'student'])) {
            $student = Student::with(['educationUnit:id,name,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name'])
                ->where('user_id', $user->id)
                ->first();

            if (! $student || (string) $student->id !== (string) $studentId) {
                abort(403, 'Akses ditolak: Siswa hanya berhak mengakses data mutaba’ah miliknya sendiri.');
            }

            return $student;
        }

        // 2. Jika pengguna adalah Orang Tua / Wali Murid: hanya boleh mengakses anak yang terdaftar
        $parent = ParentModel::where('user_id', $user->id)->first();
        if ($parent) {
            return $this->parentStudents($parent)->with(['educationUnit:id,name,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name'])->findOrFail($studentId);
        }

        if ($hasRolesTable && $user->hasRole(['Orang Tua', 'orang_tua', 'orang-tua', 'Orangtua', 'Wali Murid', 'parent'])) {
            abort(403, 'Akses ditolak: Data wali murid tidak terhubung dengan santri ini.');
        }

        // 3. Fallback untuk Pegawai / Guru / Musyrif / TU / Admin: cari santri dan pastikan unit-scoping
        $student = Student::with(['educationUnit:id,name,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name'])->findOrFail($studentId);
        $accessScope = app(\App\Services\AccessScopeService::class);
        if (! $accessScope->hasGlobalScope($user)) {
            $accessScope->assertEducationUnitAccess($user, (string) $student->unit_id);
        }

        return $student;
    }

    public function ownStudent(User $user): Student
    {
        return Student::with(['educationUnit:id,name,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name'])->where('user_id', $user->id)->firstOrFail();
    }

    public function overview(Student $student, array $filters): array
    {
        $date = Carbon::parse($filters['date'] ?? now('Asia/Jakarta'))->toDateString();
        $header = $this->visibleHeaders($student->id)
            ->whereDate('h.activity_date', $date)
            ->orderByRaw("CASE WHEN h.status IN ('parent_signed', 'finalized', 'parent_reviewed', 'follow_up') THEN 0 ELSE 1 END ASC")
            ->orderByRaw('(COALESCE(h.good_count, 0) + COALESCE(h.less_count, 0) + COALESCE(h.not_done_count, 0)) DESC')
            ->orderByDesc('h.updated_at')
            ->first();
        $details = $header ? DB::table('mutabaah_daily_details as d')
            ->join('mutabaah_template_items as ti', 'ti.id', '=', 'd.template_item_id')
            ->join('mutabaah_agenda_items as a', 'a.id', '=', 'd.agenda_item_id')
            ->join('mutabaah_categories as c', 'c.id', '=', 'a.category_id')
            ->where('d.daily_header_id', $header->id)->orderBy('ti.sort_order')
            ->get([
                'd.id', 'd.agenda_item_id', 'd.status_value', 'd.numeric_value', 'd.text_value', 'd.notes',
                'd.input_source', 'd.input_location', 'd.verification_status',
                'a.code as agenda_code', 'a.name', 'a.input_type',
                'c.name as category', 'c.code as category_code', 'c.id as category_id',
                'c.icon as category_icon', 'c.color as category_color',
            ])
            : collect();

        // Jika belum ada header atau details kosong, inisialisasi otomatis dari template aktif tata usaha per unit
        if (! $header || $details->isEmpty()) {
            $template = null;

            // 1. Cek Penugasan Template Spesifik dari Tata Usaha (MutabaahTemplateAssignment)
            if (\Illuminate\Support\Facades\Schema::hasTable('mutabaah_template_assignments')) {
                $matchedAssignment = \App\Models\MutabaahTemplateAssignment::query()
                    ->where('education_unit_id', $student->unit_id)
                    ->where('is_active', true)
                    ->whereDate('start_date', '<=', $date)
                    ->where(function ($q) use ($date) {
                        $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date);
                    })
                    ->where(fn ($q) => $q->whereNull('kelas_id')->orWhere('kelas_id', $student->class_id)->orWhere('kelas_id', $student->kelas_id))
                    ->where(fn ($q) => $q->whereNull('rombel_id')->orWhere('rombel_id', $student->kelas_id))
                    ->orderByDesc('priority')
                    ->first();

                if ($matchedAssignment) {
                    $template = $matchedAssignment->template()->where('is_active', true)->first();
                }
            }

            // 2. Template Spesifik Unit Pendidikan yang diinputkan Tata Usaha (TK/RA, SD, SMP, SMA)
            if (! $template) {
                $template = \App\Models\MutabaahTemplate::where('education_unit_id', $student->unit_id)
                    ->where('is_active', true)
                    ->first();
            }

            // 3. Fallback ke Template Aktif Terakhir di Database
            if (! $template) {
                $template = \App\Models\MutabaahTemplate::where('is_active', true)->orderByDesc('created_at')->first()
                    ?? \App\Models\MutabaahTemplate::first();
            }

            if ($template) {
                $academicYear = \App\Models\AcademicYear::where('is_active', true)->first()
                    ?? \App\Models\AcademicYear::latest('start_date')->first();
                $semester = \App\Models\Semester::where('academic_year_id', $academicYear?->id)->where('is_active', true)->first()
                    ?? \App\Models\Semester::first();
                $supervisor = \App\Models\MutabaahSupervisorAssignment::where('education_unit_id', $student->unit_id)->first()
                    ?? \App\Models\MutabaahSupervisorAssignment::first();

                if (! $header && $supervisor && $academicYear && $semester) {
                    $headerId = (string) \Illuminate\Support\Str::uuid();
                    $templateItems = $template->items()->where('is_active', true)->get();
                    $validUserId = $student->user_id
                        ?? $student->parent?->user_id
                        ?? \App\Models\User::whereHas('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'super_admin']))->value('id')
                        ?? \App\Models\User::value('id');

                    DB::table('mutabaah_daily_headers')->insert([
                        'id' => $headerId,
                        'student_id' => $student->id,
                        'template_id' => $template->id,
                        'supervisor_assignment_id' => $supervisor->id,
                        'education_unit_id' => $student->unit_id ?? $supervisor->education_unit_id,
                        'kelas_id' => $student->class_id,
                        'rombel_id' => $student->kelas_id,
                        'academic_year_id' => $academicYear->id,
                        'semester_id' => $semester->id,
                        'activity_date' => $date,
                        'status' => 'draft',
                        'total_items' => $templateItems->count(),
                        'good_count' => 0,
                        'less_count' => 0,
                        'not_done_count' => 0,
                        'na_count' => 0,
                        'score' => null,
                        'created_by' => $validUserId,
                        'updated_by' => $validUserId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $header = $this->visibleHeaders($student->id)
            ->whereDate('h.activity_date', $date)
            ->orderByRaw("CASE WHEN h.status IN ('parent_signed', 'finalized', 'parent_reviewed', 'follow_up') THEN 0 ELSE 1 END ASC")
            ->orderByRaw('(COALESCE(h.good_count, 0) + COALESCE(h.less_count, 0) + COALESCE(h.not_done_count, 0)) DESC')
            ->orderByDesc('h.updated_at')
            ->first();
                }

                if ($header) {
                    $validUserId = $student->user_id
                        ?? $student->parent?->user_id
                        ?? \App\Models\User::whereHas('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'super_admin']))->value('id')
                        ?? \App\Models\User::value('id');

                    $progSettingInit = DB::table('education_program_settings')
                        ->where('education_unit_id', $student->unit_id)
                        ->where('is_active', true)
                        ->where(function ($q) use ($date) {
                            $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
                        })
                        ->where(function ($q) use ($date) {
                            $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date);
                        })
                        ->where(function ($q) use ($student) {
                            $q->whereNull('class_id')->orWhere('class_id', $student->kelas_id);
                        })
                        ->orderByRaw('CASE WHEN class_id IS NULL THEN 0 ELSE 1 END DESC')
                        ->first();
                    $unitProgramInit = strtolower((string) ($student->educationUnit?->program_type ?? ''));
                    if ($unitProgramInit === '' && in_array(strtoupper((string) ($student->educationUnit?->level ?? '')), ['PONPES', 'MAHAD'], true)) {
                        $unitProgramInit = 'boarding';
                    }
                    $programTypeInit = $progSettingInit?->program_type ?? ($unitProgramInit !== '' ? $unitProgramInit : 'fullday');
                    $isBoardingInit = $programTypeInit === 'boarding';

                    $rulesInit = \Illuminate\Support\Facades\Cache::remember("mutabaah_input_rules_{$programTypeInit}", 3600, function () use ($programTypeInit) {
                        return DB::table('mutabaah_input_rules')
                            ->where('program_type', $programTypeInit)
                            ->where('is_active', true)
                            ->get()
                            ->keyBy('agenda_item_id');
                    });

                    $templateItems = $template->items()->with('agendaItem')->where('is_active', true)->get();
                    $isFullHomeInit = (bool) (app(CalendarOperationalResolverService::class)->resolveForUnitAndDate(
                        $date,
                        $student->educationUnit,
                        $programTypeInit,
                        $student
                    )['is_full_home'] ?? false);
                    $detailRows = $templateItems->map(function ($tItem) use ($header, $validUserId, $rulesInit, $isBoardingInit, $programTypeInit, $isFullHomeInit) {
                        $rule = $rulesInit->get($tItem->agenda_item_id);
                        $isHomeItem = $isFullHomeInit || ($programTypeInit === 'fullday' && ($rule ? in_array($rule->input_source, ['parent', 'either']) : false));

                        return [
                            'id' => (string) \Illuminate\Support\Str::uuid(),
                            'daily_header_id' => $header->id,
                            'template_item_id' => $tItem->id,
                            'agenda_item_id' => $tItem->agenda_item_id,
                            'status_value' => null,
                            'input_source' => 'system',
                            'input_location' => $isHomeItem ? 'home' : ($isBoardingInit ? 'boarding' : 'school'),
                            'verification_status' => 'pending',
                            'input_by' => $validUserId,
                            'input_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    })->all();

                    DB::table('mutabaah_daily_details')->upsert(
                        $detailRows,
                        ['daily_header_id', 'template_item_id'],
                        ['agenda_item_id', 'status_value', 'input_source', 'input_location', 'verification_status', 'input_by', 'input_at', 'updated_at']
                    );

                    $details = DB::table('mutabaah_daily_details as d')
                        ->join('mutabaah_template_items as ti', 'ti.id', '=', 'd.template_item_id')
                        ->join('mutabaah_agenda_items as a', 'a.id', '=', 'd.agenda_item_id')
                        ->join('mutabaah_categories as c', 'c.id', '=', 'a.category_id')
                        ->where('d.daily_header_id', $header->id)->orderBy('ti.sort_order')
                        ->get([
                            'd.id', 'd.agenda_item_id', 'd.status_value', 'd.numeric_value', 'd.text_value', 'd.notes',
                            'd.input_source', 'd.input_location', 'd.verification_status',
                            'a.code as agenda_code', 'a.name', 'a.input_type',
                            'c.name as category', 'c.code as category_code', 'c.id as category_id',
                            'c.icon as category_icon', 'c.color as category_color',
                        ]);
                }
            }
        } elseif ($header && ($header->status === 'draft') && $date >= now('Asia/Jakarta')->toDateString()) {
            $activeTemplate = \App\Models\MutabaahTemplate::where('education_unit_id', $student->unit_id)
                ->where('is_active', true)
                ->first()
                ?? \App\Models\MutabaahTemplate::find($header->template_id);

            if ($activeTemplate) {
                $existingAgendaIds = $details->pluck('agenda_item_id')->all();
                $missingTemplateItems = $activeTemplate->items()
                    ->where('is_active', true)
                    ->whereNotIn('agenda_item_id', $existingAgendaIds)
                    ->get();

                if ($missingTemplateItems->isNotEmpty()) {
                    $validUserId = $student->user_id
                        ?? $student->parent?->user_id
                        ?? \App\Models\User::value('id');
                    $nowTs = now();
                    $appendRows = $missingTemplateItems->map(fn ($tItem) => [
                        'id' => (string) \Illuminate\Support\Str::uuid(),
                        'daily_header_id' => $header->id,
                        'template_item_id' => $tItem->id,
                        'agenda_item_id' => $tItem->agenda_item_id,
                        'status_value' => null,
                        'input_source' => 'system',
                        'input_location' => 'home',
                        'verification_status' => 'pending',
                        'input_by' => $validUserId,
                        'input_at' => $nowTs,
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ])->all();

                    DB::table('mutabaah_daily_details')->upsert(
                        $appendRows,
                        ['daily_header_id', 'template_item_id'],
                        ['agenda_item_id', 'updated_at']
                    );

                    $details = DB::table('mutabaah_daily_details as d')
                        ->join('mutabaah_template_items as ti', 'ti.id', '=', 'd.template_item_id')
                        ->join('mutabaah_agenda_items as a', 'a.id', '=', 'd.agenda_item_id')
                        ->join('mutabaah_categories as c', 'c.id', '=', 'a.category_id')
                        ->where('d.daily_header_id', $header->id)->orderBy('ti.sort_order')
                        ->get([
                            'd.id', 'd.agenda_item_id', 'd.status_value', 'd.numeric_value', 'd.text_value', 'd.notes',
                            'd.input_source', 'd.input_location', 'd.verification_status',
                            'a.code as agenda_code', 'a.name', 'a.input_type',
                            'c.name as category', 'c.code as category_code', 'c.id as category_id',
                            'c.icon as category_icon', 'c.color as category_color',
                        ]);
                }
            }
        }

        // Tentukan Program Sekolah (Fullday vs Boarding) dari database education_program_settings
        $progSetting = DB::table('education_program_settings')
            ->where('education_unit_id', $student->unit_id)
            ->where('is_active', true)
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date);
            })
            ->where(function ($q) use ($student) {
                $q->whereNull('class_id')->orWhere('class_id', $student->kelas_id);
            })
            ->orderByRaw('CASE WHEN class_id IS NULL THEN 0 ELSE 1 END DESC')
            ->first();

        $unitProgram = strtolower((string) ($student->educationUnit?->program_type ?? ''));
        if ($unitProgram === '' && in_array(strtoupper((string) ($student->educationUnit?->level ?? '')), ['PONPES', 'MAHAD'], true)) {
            $unitProgram = 'boarding';
        }
        $programType = $progSetting?->program_type ?? ($unitProgram !== '' ? $unitProgram : 'fullday');
        $isBoarding = $programType === 'boarding';
        $calendarContext = app(CalendarOperationalResolverService::class)->resolveForUnitAndDate(
            $date,
            $student->educationUnit,
            $programType,
            $student
        );
        $isFullHomeDay = (bool) ($calendarContext['is_full_home'] ?? false);

        // Ambil aturan mutabaah_input_rules sesuai program (dicache 1 jam untuk performa instan)
        $rules = \Illuminate\Support\Facades\Cache::remember("mutabaah_input_rules_{$programType}", 3600, function () use ($programType) {
            return DB::table('mutabaah_input_rules')
                ->where('program_type', $programType)
                ->where('is_active', true)
                ->get()
                ->keyBy('agenda_item_id');
        });

        $worshipDetailsByPrayer = collect();
        $tahfizhTodayLog = null;
        try {
            if (Schema::hasTable('worship_attendance_details')) {
                $worshipRows = WorshipAttendanceDetail::query()
                    ->with(['session.template'])
                    ->where('student_id', $student->id)
                    ->whereHas('session', fn ($q) => $q->whereDate('session_date', $date))
                    ->get();

                $prayerMatchTokens = [
                    'subuh' => ['subuh', 'shubuh'],
                    'dhuha' => ['dhuha', 'duha'],
                    'zuhur' => ['zuhur', 'dzuhur', 'dhuhur'],
                    'asar' => ['asar', 'ashar', 'ashr'],
                    'magrib' => ['magrib', 'maghrib'],
                    'isya' => ['isya'],
                    'tahajud' => ['tahajud', 'qiyam', 'lail'],
                ];

                foreach ($worshipRows as $wd) {
                    if (! $wd->attendance_status) {
                        continue;
                    }
                    $rawPrayer = strtolower(trim((string) ($wd->session?->template?->prayer_name ?: $wd->session?->template?->nama ?: '')));
                    foreach ($prayerMatchTokens as $pKey => $tokens) {
                        foreach ($tokens as $tok) {
                            if (str_contains($rawPrayer, $tok) && ! $worshipDetailsByPrayer->has($pKey)) {
                                $worshipDetailsByPrayer->put($pKey, $wd);
                                break;
                            }
                        }
                    }
                }
            }

            if ($isBoarding && Schema::hasTable('tahfizh_daily_logs')) {
                $tahfizhTodayLog = TahfizhDailyLog::query()
                    ->where('student_id', $student->id)
                    ->whereDate('record_date', $date)
                    ->latest('created_at')
                    ->first();
            }
        } catch (\Throwable) {
            $worshipDetailsByPrayer = collect();
            $tahfizhTodayLog = null;
        }

        $prayerKeyTokens = [
            'subuh' => ['subuh', 'shubuh'],
            'dhuha' => ['dhuha', 'duha'],
            'zuhur' => ['zuhur', 'dzuhur', 'dhuhur'],
            'asar' => ['asar', 'ashar', 'ashr'],
            'magrib' => ['magrib', 'maghrib'],
            'isya' => ['isya'],
            'tahajud' => ['tahajud', 'qiyam', 'lail'],
        ];

        $enrichedDetails = $details->map(function ($d) use ($programType, $isBoarding, $rules, $header, $isFullHomeDay, $worshipDetailsByPrayer, $tahfizhTodayLog, $prayerKeyTokens) {
            $rule = $rules->get($d->agenda_item_id);
            $isHome = $isFullHomeDay || ($programType === 'fullday' && (
                ($rule ? in_array($rule->input_source, ['parent', 'either']) : false) ||
                $d->input_location === 'home'
            ));

            // Status riil amalan dari basis data PostgreSQL
            $realStatus = $d->status_value ?: null;
            $inputSource = $d->input_source ?: ($isHome ? 'parent' : ($isBoarding ? 'musyrif' : 'teacher'));
            $verificationStatus = $d->verification_status ?? 'pending';
            $syncedTextValue = $d->text_value;
            $syncedNotes = $d->notes;

            if (empty($realStatus)) {
                $haystack = strtolower((string) ($d->agenda_code ?? '') . ' ' . (string) ($d->name ?? ''));
                $matchedWorship = null;
                foreach ($prayerKeyTokens as $pKey => $tokens) {
                    foreach ($tokens as $tok) {
                        if (str_contains($haystack, $tok)) {
                            $matchedWorship = $worshipDetailsByPrayer->get($pKey);
                            break 2;
                        }
                    }
                }

                if ($matchedWorship) {
                    $rawWorshipStatus = strtolower((string) $matchedWorship->attendance_status);
                    if (in_array($rawWorshipStatus, ['hadir_berjamaah', 'hadir_sendiri', 'hadir', 'selesai'], true)) {
                        $realStatus = 'good';
                        $syncedNotes = $syncedNotes ?: ($rawWorshipStatus === 'hadir_sendiri' ? 'Munfarid (Musyrif)' : 'Sholat Berjamaah (Musyrif)');
                    } elseif ($rawWorshipStatus === 'terlambat') {
                        $realStatus = 'less';
                        $syncedNotes = $syncedNotes ?: 'Terlambat (Musyrif)';
                    } elseif (in_array($rawWorshipStatus, ['izin', 'sakit', 'uzur_syarii', 'haid', 'dispensasi'], true)) {
                        $realStatus = 'na';
                        $syncedNotes = $syncedNotes ?: 'Uzur / Izin (Musyrif)';
                    } else {
                        $realStatus = 'not_done';
                        $syncedNotes = $syncedNotes ?: 'Tidak Hadir (Musyrif)';
                    }
                    $inputSource = 'musyrif';
                    $verificationStatus = 'verified';
                } elseif ($isBoarding && $tahfizhTodayLog && (str_contains($haystack, 'tilawah') || str_contains($haystack, 'tahfizh') || str_contains($haystack, 'hafalan') || str_contains($haystack, 'murajaah'))) {
                    $surahName = $tahfizhTodayLog->hafalan_surah_name ?: ($tahfizhTodayLog->surah ?: ($tahfizhTodayLog->tilawah_text ?: $tahfizhTodayLog->murajaah_text));
                    $ayahRange = ($tahfizhTodayLog->hafalan_ayah_start && $tahfizhTodayLog->hafalan_ayah_end)
                        ? " (Ayat {$tahfizhTodayLog->hafalan_ayah_start}–{$tahfizhTodayLog->hafalan_ayah_end})"
                        : '';
                    $realStatus = 'good';
                    $inputSource = 'musyrif';
                    $verificationStatus = 'verified';
                    $syncedTextValue = $syncedTextValue ?: trim("Setoran Tahfizh: {$surahName}{$ayahRange}");
                    $syncedNotes = $syncedNotes ?: ($tahfizhTodayLog->notes_teacher ?: 'Tercatat di setoran Tahfizh Musyrif');
                }
            }

            $isParentFilled = $inputSource === 'parent' && ! empty($realStatus);
            $isStaffFilled = in_array($inputSource, ['teacher', 'supervisor', 'school', 'admin', 'guru', 'musyrif']) && ! empty($realStatus);

            return (object) array_merge((array) $d, [
                'status_value' => $realStatus,
                'text_value' => $syncedTextValue,
                'notes' => $syncedNotes,
                'input_source' => $inputSource,
                'verification_status' => $verificationStatus,
                'is_parent_filled' => $isParentFilled,
                'is_staff_filled' => $isStaffFilled,
                'scope' => $isFullHomeDay ? 'home' : ($isBoarding ? 'boarding' : ($isHome ? 'home' : 'school')),
                'responsible_role' => $isFullHomeDay ? 'parent' : ($isBoarding ? 'musyrif' : ($isHome ? 'parent' : 'teacher')),
                'requires_verification' => (bool) ($rule?->requires_verification ?? false),
                'can_parent_edit' => $isHome && (! $header || in_array($header->status, ['draft', 'parent_reviewed', 'open'])),
            ]);
        });

        $enrichedDetails = $enrichedDetails->values();

        $signature = $header ? MutabaahParentSignature::where('daily_header_id', $header->id)->latest('signed_at')->first() : null;
        $dateCarbon = Carbon::parse($date);
        $weekly = $this->periodSummary($student->id, $dateCarbon->copy()->startOfWeek(), $dateCarbon->copy()->endOfWeek());
        $monthly = $this->periodSummary($student->id, $dateCarbon->copy()->startOfMonth(), $dateCarbon->copy()->endOfMonth());

        $activeSemester = \App\Models\Semester::with('academicYear')->where('is_active', true)->first()
            ?? \App\Models\Semester::with('academicYear')->orderByDesc('start_date')->first();
        $semFrom = ($activeSemester && $activeSemester->start_date)
            ? Carbon::parse($activeSemester->start_date)
            : Carbon::parse($date)->subMonths(6);
        $semTo = ($activeSemester && $activeSemester->end_date)
            ? Carbon::parse($activeSemester->end_date)
            : Carbon::parse($date);
        $semester = $this->periodSummary($student->id, $semFrom, $semTo);
        $semesterName = $activeSemester ? ($activeSemester->name ? "Semester {$activeSemester->name}" : "Semester {$activeSemester->sequence}") : 'Semester Aktif';
        $semester['semester_name'] = $semesterName;
        $semester['academic_year'] = $activeSemester?->academicYear?->name ?? null;

        $syncedGoodCount = $enrichedDetails->filter(fn ($d) => $d->status_value === 'good')->count();
        $syncedLessCount = $enrichedDetails->filter(fn ($d) => $d->status_value === 'less')->count();
        $syncedNotDoneCount = $enrichedDetails->filter(fn ($d) => $d->status_value === 'not_done')->count();
        $syncedNaCount = $enrichedDetails->filter(fn ($d) => $d->status_value === 'na')->count();

        $todayGoodCount = max((int) ($header->good_count ?? 0), $syncedGoodCount);
        $todayLessCount = max((int) ($header->less_count ?? 0), $syncedLessCount);
        $todayNotDoneCount = max((int) ($header->not_done_count ?? 0), $syncedNotDoneCount);
        $todayNaCount = max((int) ($header->na_count ?? 0), $syncedNaCount);

        $effectiveScore = $header?->score;
        if ($effectiveScore === null && ($todayGoodCount + $todayLessCount) > 0) {
            $applicableItems = max(1, $enrichedDetails->count() - $todayNaCount);
            $effectiveScore = number_format((($todayGoodCount + ($todayLessCount * 0.5)) / $applicableItems) * 100, 2, '.', '');
        }

        return [
            'student' => ['id' => $student->id, 'name' => $student->full_name, 'nis' => $student->nis, 'photo' => data_get($student->metadata, 'photo'), 'unit' => $student->educationUnit?->name, 'class_name' => $student->kelas?->nama_kelas ?? $student->kelas?->name ?? $student->schoolClass?->name],
            'date' => $date,
            'program' => $programType,
            'academic_year' => $activeSemester?->academicYear?->name ?? null,
            'semester_name' => $semesterName,
            'care_location' => $isFullHomeDay ? 'home' : ($isBoarding ? 'boarding' : 'home'),
            'calendar_context' => $calendarContext,
            'today' => $header ? [
                'id' => $header->id, 'status' => $header->status, 'score' => $effectiveScore,
                'total_items' => $header->total_items,
                'program' => $programType,
                'care_location' => $isFullHomeDay ? 'home' : ($isBoarding ? 'boarding' : 'home'),
                'calendar_context' => $calendarContext,
                'good_count' => $todayGoodCount,
                'less_count' => $todayLessCount,
                'not_done_count' => $todayNotDoneCount,
                'na_count' => $todayNaCount,
                'notes' => $header->supervisor_notes,
                'finalized_at' => $header->finalized_at, 'details' => $enrichedDetails, 'signature' => $signature,
            ] : null,
            'weekly' => $weekly, 'monthly' => $monthly, 'semester' => $semester,
        ];
    }

    public function history(Student $student, array $filters): array
    {
        $until = Carbon::parse($filters['until'] ?? now())->endOfDay();
        $from = Carbon::parse($filters['from'] ?? $until->copy()->subDays(30))->startOfDay();
        $rows = $this->visibleHeaders($student->id)->whereBetween('h.activity_date', [$from->toDateString(), $until->toDateString()])
            ->leftJoin('mutabaah_parent_signatures as ps', 'ps.daily_header_id', '=', 'h.id')
            ->selectRaw('h.id, h.activity_date, h.status, h.score, h.good_count, h.less_count, h.not_done_count, h.na_count, h.supervisor_notes, MAX(ps.signed_at) signed_at, MAX(ps.signature_status) signature_status')
            ->groupBy('h.id', 'h.activity_date', 'h.status', 'h.score', 'h.good_count', 'h.less_count', 'h.not_done_count', 'h.na_count', 'h.supervisor_notes')
            ->orderByDesc('h.activity_date')->paginate(min((int) ($filters['per_page'] ?? 20), 60));

        $activeSemester = \App\Models\Semester::with('academicYear')->where('is_active', true)->first()
            ?? \App\Models\Semester::with('academicYear')->orderByDesc('start_date')->first();
        $semFrom = ($activeSemester && $activeSemester->start_date)
            ? Carbon::parse($activeSemester->start_date)
            : Carbon::parse($until)->subMonths(6);
        $semTo = ($activeSemester && $activeSemester->end_date)
            ? Carbon::parse($activeSemester->end_date)
            : Carbon::parse($until);

        $semester = $this->periodSummary($student->id, $semFrom, $semTo);
        $semesterName = $activeSemester ? ($activeSemester->name ? "Semester {$activeSemester->name}" : "Semester {$activeSemester->sequence}") : 'Semester Aktif';
        $semester['semester_name'] = $semesterName;
        $semester['academic_year'] = $activeSemester?->academicYear?->name ?? null;

        return [
            'rows' => $rows,
            'weekly' => $this->periodSummary($student->id, $until->copy()->startOfWeek(), $until->copy()->endOfWeek()),
            'monthly' => $this->periodSummary($student->id, $until->copy()->startOfMonth(), $until->copy()->endOfMonth()),
            'semester' => $semester,
        ];
    }

    public function sign(User $user, string $headerId, array $data, Request $request): MutabaahParentSignature
    {
        return DB::transaction(function () use ($user, $headerId, $data, $request) {
            $header = MutabaahDailyHeader::lockForUpdate()->findOrFail($headerId);
            $this->parentStudent($user, $header->student_id);
            abort_unless(in_array($header->status->value, ['draft', 'finalized', 'parent_reviewed', 'parent_signed', 'follow_up'], true), 409, 'Status lembar mutabaah tidak valid untuk diparaf.');
            $hasFilledItems = ($header->good_count + $header->less_count + $header->not_done_count) > 0
                || $header->details()->whereNotNull('status_value')->exists();
            abort_unless($hasFilledItems, 422, 'Isi minimal satu amalan terlebih dahulu sebelum memberi paraf.');
            $pinHash = data_get($user->metadata, 'pin_hash');
            if ($pinHash) {
                abort_unless(! empty($data['pin']) && Hash::check($data['pin'], $pinHash), 422, 'PIN akun tidak valid.');
            }
            $signature = MutabaahParentSignature::updateOrCreate(
                ['daily_header_id' => $header->id, 'parent_user_id' => $user->id],
                ['signature_status' => $data['signature_status'], 'comment' => $data['comment'] ?? null,
                    'signed_at' => now(), 'ip_address' => $request->ip(),
                    'device_info' => ['user_agent' => $request->userAgent(), 'platform' => $data['device_info']['platform'] ?? null, 'app' => $data['device_info']['app'] ?? 'web']]
            );
            $nextStatus = $data['signature_status'] !== 'approved'
                ? 'follow_up'
                : ($header->finalized_at !== null ? 'parent_signed' : 'parent_reviewed');
            $header->update(['status' => $nextStatus, 'updated_by' => $user->id]);

            return $signature->fresh();
        });
    }

    private function parentStudents(ParentModel $parent): Builder
    {
        return Student::query()->active()->where(function ($query) use ($parent) {
            $query->where('parent_id', $parent->id);
            if (Schema::hasTable('student_parents')) {
                $query->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('student_parents as sp')->whereColumn('sp.student_id', 'students.id')->where('sp.parent_id', $parent->id));
            }
        });
    }

    private function visibleHeaders(string $studentId)
    {
        return DB::table('mutabaah_daily_headers as h')->where('h.student_id', $studentId)->whereNull('h.deleted_at');
    }

    private function periodSummary(string $studentId, Carbon $from, Carbon $to): array
    {
        $totalDays = (int) ($from->diffInDays($to) + 1);
        $row = $this->visibleHeaders($studentId)->whereBetween('h.activity_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('
                ROUND(AVG(CASE WHEN h.score IS NOT NULL AND (COALESCE(h.good_count, 0) + COALESCE(h.less_count, 0) + COALESCE(h.not_done_count, 0) > 0) THEN h.score END), 2) as score,
                COUNT(*) as recorded_days,
                COUNT(CASE WHEN h.score IS NOT NULL AND (COALESCE(h.good_count, 0) + COALESCE(h.less_count, 0) + COALESCE(h.not_done_count, 0) > 0) THEN 1 END) as filled_days,
                SUM(COALESCE(h.good_count, 0)) as good,
                SUM(COALESCE(h.less_count, 0)) as less,
                SUM(COALESCE(h.not_done_count, 0)) as not_done,
                SUM(COALESCE(h.na_count, 0)) as na
            ')->first();

        $filledDays = (int) ($row->filled_days ?? 0);
        $score = ($filledDays > 0 && $row->score !== null) ? (float) $row->score : null;
        $completionRate = $totalDays > 0 ? round(($filledDays / $totalDays) * 100, 1) : 0;

        $statusLabel = 'Belum Ada Evaluasi';
        $statusDesc = 'Belum ada lembar mutaba\'ah yang diisi pada periode ini.';

        if ($filledDays > 0 && $score !== null) {
            // Skala representatif proporsional: Pekan (~3 hari), Bulan (~8 hari), Semester (~25 hari)
            $minRepresentativeDays = max(3, min((int) round($totalDays * 0.25), 30));
            $isRepresentative = $filledDays >= $minRepresentativeDays;

            if (! $isRepresentative) {
                $statusLabel = 'Evaluasi Sedang Berjalan';
                $statusDesc = "Baru {$filledDays} dari {$totalDays} hari terisi ({$completionRate}%). Capaian sementara: " . round($score) . '%.';
            } else {
                if ($score >= 85) {
                    $statusLabel = 'Pencapaian Sangat Baik';
                    $statusDesc = "Ananda konsisten tertib menjalankan amalan ({$filledDays} dari {$totalDays} hari terisi, rata-rata " . round($score) . '%).';
                } elseif ($score >= 70) {
                    $statusLabel = 'Pencapaian Baik';
                    $statusDesc = "Ananda rutin menjalankan amalan ({$filledDays} dari {$totalDays} hari terisi, rata-rata " . round($score) . '%).';
                } else {
                    $statusLabel = 'Perlu Pendampingan';
                    $statusDesc = "Perlu pendampingan berkala ({$filledDays} dari {$totalDays} hari terisi, rata-rata " . round($score) . '%).';
                }
            }
        }

        return [
            'score' => $score !== null ? $score : 0,
            'days' => $filledDays,
            'filled_days' => $filledDays,
            'total_days' => $totalDays,
            'recorded_days' => (int) ($row->recorded_days ?? 0),
            'completion_rate' => $completionRate,
            'status_label' => $statusLabel,
            'status_desc' => $statusDesc,
            'good' => (int) ($row->good ?? 0),
            'less' => (int) ($row->less ?? 0),
            'not_done' => (int) ($row->not_done ?? 0),
            'na' => (int) ($row->na ?? 0),
            'from' => $from->toDateString(),
            'until' => $to->toDateString(),
        ];
    }

    public function buildWeeklyPdfData(
        Student $student,
        ?string $dateStr = null,
        string $range = 'pekanan',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        string $scope = 'all'
    ): array {
        $date = Carbon::parse($dateStr ?? now());
        $range = in_array($range, ['harian', 'pekanan', 'bulanan', 'semester'], true) ? $range : 'pekanan';
        $scope = in_array($scope, ['all', 'school', 'home'], true) ? $scope : 'all';

        $maxRangeDays = match ($range) {
            'harian' => 1,
            'pekanan' => 7,
            'bulanan' => 30,
            'semester' => 183,
        };

        if ($dateFrom && $dateTo) {
            $startOfWeek = Carbon::parse($dateFrom)->startOfDay();
            $endOfWeek = Carbon::parse($dateTo)->endOfDay();
            if ($endOfWeek->lt($startOfWeek)) {
                [$startOfWeek, $endOfWeek] = [$endOfWeek->copy()->startOfDay(), $startOfWeek->copy()->endOfDay()];
            }
            if (($startOfWeek->diffInDays($endOfWeek) + 1) > $maxRangeDays) {
                $endOfWeek = $startOfWeek->copy()->addDays($maxRangeDays - 1)->endOfDay();
            }
        } elseif ($range === 'harian') {
            $startOfWeek = $date->copy()->startOfDay();
            $endOfWeek = $date->copy()->endOfDay();
        } elseif ($range === 'bulanan') {
            $startOfWeek = $date->copy()->startOfMonth()->startOfDay();
            $endOfWeek = $date->copy()->endOfMonth()->endOfDay();
            if (($startOfWeek->diffInDays($endOfWeek) + 1) > $maxRangeDays) {
                $endOfWeek = $startOfWeek->copy()->addDays($maxRangeDays - 1)->endOfDay();
            }
        } elseif ($range === 'semester') {
            $activeSemester = \App\Models\Semester::where('is_active', true)->first()
                ?? \App\Models\Semester::orderByDesc('start_date')->first();
            if ($activeSemester && $activeSemester->start_date && $activeSemester->end_date) {
                $startOfWeek = Carbon::parse($activeSemester->start_date)->startOfDay();
                $endOfWeek = Carbon::parse($activeSemester->end_date)->endOfDay();
                if (($startOfWeek->diffInDays($endOfWeek) + 1) > $maxRangeDays) {
                    $endOfWeek = $startOfWeek->copy()->addDays($maxRangeDays - 1)->endOfDay();
                }
            } else {
                $endOfWeek = $date->copy()->endOfDay();
                $startOfWeek = $date->copy()->subMonths(6)->addDay()->startOfDay();
            }
        } else {
            $startOfWeek = $date->copy()->startOfWeek()->startOfDay();
            $endOfWeek = $date->copy()->endOfWeek()->endOfDay();
        }

        $totalRangeDays = max(1, (int) ($startOfWeek->copy()->startOfDay()->diffInDays($endOfWeek->copy()->startOfDay()) + 1));

        $student->loadMissing([
            'educationUnit',
            'kelas.unitPendidikan',
            'kelas.waliKelas',
            'schoolClass',
            'parent.user',
        ]);

        $unit = $student->educationUnit ?? $student->kelas?->unitPendidikan;
        $unitMeta = is_array($unit?->metadata) ? $unit->metadata : [];
        $siteSetting = \App\Models\SiteSetting::current();

        $identityService = app(\App\Services\DocumentIdentityService::class);
        $resolvedIdentity = $identityService->resolve(auth()->user(), $unit?->id ? (string) $unit->id : null);
        $yayasan = $resolvedIdentity['yayasan'] ?? [];
        $unitInfo = $resolvedIdentity['unit'] ?? [];
        $signatory = $resolvedIdentity['signatory'] ?? null;

        $foundationName = $yayasan['name'] ?? '';
        $unitName = $unitInfo['name'] ?? ($unit?->name ?? '');
        $unitMotto = $unitInfo['motto'] ?? ($yayasan['motto'] ?? '');
        $unitAddress = $unitInfo['address'] ?? ($yayasan['address'] ?? '');
        $unitPhone = $unitInfo['phone'] ?? ($yayasan['phone'] ?? '');
        $unitEmail = $unitInfo['email'] ?? ($yayasan['email'] ?? '');
        $unitNpsn = $unitInfo['npsn'] ?? ($unit?->code ?? '');
        $unitAkreditasi = $unitInfo['accreditation'] ?? '';

        $className = $student->kelas?->nama_kelas ?? $student->kelas?->name ?? $student->schoolClass?->name ?? '-';
        $waliKelasName = $student->kelas?->waliKelas?->full_name ?? $student->kelas?->waliKelas?->name ?? '-';
        $parentName = $student->parent?->full_name ?? data_get($student->metadata, 'nama_ayah') ?? data_get($student->metadata, 'nama_ibu') ?? '-';

        $principalName = $signatory['name'] ?? ($unitMeta['principal_name'] ?? '');
        $principalNip = $signatory['niy'] ?? ($unitMeta['principal_nip'] ?? $unitMeta['niy'] ?? '');

        $summary = $this->periodSummary($student->id, $startOfWeek, $endOfWeek);

        $startStr = $startOfWeek->toDateString();
        $endStr = $endOfWeek->toDateString();

        $attendances = \App\Models\Attendance::query()
            ->where('student_id', $student->id)
            ->whereBetween('attendance_date', [$startStr, $endStr])
            ->get()
            ->keyBy(fn ($a) => Carbon::parse($a->attendance_date)->toDateString());

        $approvedPerms = \App\Models\StudentAttendancePermission::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['approved', 'disetujui'])
            ->whereDate('start_date', '<=', $endStr)
            ->whereDate('end_date', '>=', $startStr)
            ->get();

        $lmsRows = \App\Models\LmsPresensi::query()
            ->with(['jadwalPelajaran.subject', 'session.schedule.subject'])
            ->where('siswa_id', $student->id)
            ->whereBetween('tanggal', [$startStr, $endStr])
            ->get();
        $lmsByDate = $lmsRows->groupBy(fn ($r) => Carbon::parse($r->tanggal)->toDateString());

        $worshipByDate = collect();
        if (Schema::hasTable('worship_attendance_details') && Schema::hasTable('worship_attendance_sessions')) {
            $worshipByDate = DB::table('worship_attendance_details as wad')
                ->join('worship_attendance_sessions as was', 'was.id', '=', 'wad.session_id')
                ->where('wad.student_id', $student->id)
                ->whereBetween('was.session_date', [$startStr, $endStr])
                ->select('was.session_date', 'was.prayer_name', 'wad.attendance_status', 'wad.created_at')
                ->get()
                ->groupBy(fn ($w) => Carbon::parse($w->session_date)->toDateString());
        }

        $tahfizhByDate = \App\Models\TahfizhDailyLog::query()
            ->where('student_id', $student->id)
            ->whereBetween('record_date', [$startStr, $endStr])
            ->get()
            ->groupBy(fn ($t) => Carbon::parse($t->record_date)->toDateString());

        $dormitoryPermitsPeriod = \App\Models\DormitoryPermit::query()
            ->where('student_id', $student->id)
            ->whereNotIn('status', ['ditolak', 'rejected', 'diajukan', 'pending', 'cancelled'])
            ->whereDate('scheduled_departure_at', '<=', $endStr)
            ->where(function ($q) use ($startStr) {
                $q->whereDate('scheduled_return_at', '>=', $startStr)
                    ->orWhereNull('actual_return_at');
            })
            ->get();

        $programType = app(MutabaahAssessmentService::class)->resolveProgramType($student, $startStr) ?? '';
        $isBoardingReport = strtolower((string) $programType) === 'boarding'
            || \Illuminate\Support\Str::contains(strtoupper(($unit?->name ?? '') . ' ' . ($unit?->code ?? '') . ' ' . ($unit?->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN', 'BOARDING']);

        $daysIndo = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Ahad'];
        $weeklyAttendance = [];
        for ($i = 0; $i < $totalRangeDays; $i++) {
            $cur = $startOfWeek->copy()->addDays($i);
            $curStr = $cur->toDateString();
            $att = $attendances->get($curStr);

            $statusLabel = 'Belum Diisi';
            $statusClass = 'status-na';
            $time = null;
            $note = 'Belum ada catatan presensi';

            if ($att) {
                $rawStatus = strtolower(trim((string) ($att->status ?? 'hadir')));
                if (in_array($rawStatus, ['h', 'hadir', 'present'])) {
                    $statusLabel = 'Hadir';
                    $statusClass = 'status-good';
                    $time = $att->check_in_time ? Carbon::parse($att->check_in_time)->format('H:i') . ' WIB' : '-';
                    $note = $att->notes ?: 'Hadir';
                } elseif (in_array($rawStatus, ['t', 'terlambat', 'late'])) {
                    $statusLabel = 'Terlambat';
                    $statusClass = 'status-less';
                    $time = $att->check_in_time ? Carbon::parse($att->check_in_time)->format('H:i') . ' WIB' : '-';
                    $note = $att->notes ?: 'Terlambat Masuk';
                } elseif (in_array($rawStatus, ['s', 'sakit', 'sick'])) {
                    $statusLabel = 'Sakit';
                    $statusClass = 'status-less';
                    $note = $att->notes ?: 'Izin Sakit';
                } elseif (in_array($rawStatus, ['i', 'izin', 'permit'])) {
                    $statusLabel = 'Izin';
                    $statusClass = 'status-less';
                    $note = $att->notes ?: 'Izin';
                } else {
                    $statusLabel = 'Alpa';
                    $statusClass = 'status-not_done';
                    $note = $att->notes ?: 'Tanpa Keterangan';
                }
            } else {
                // Fallback 1: Izin/Sakit Kelas Disetujui
                $matchedPerm = $approvedPerms->first(fn ($p) => $curStr >= Carbon::parse($p->start_date)->toDateString() && $curStr <= Carbon::parse($p->end_date)->toDateString());
                // Fallback 2: Presensi Mapel Kelas (LmsPresensi)
                $dayLms = $lmsByDate->get($curStr) ?? collect();
                // Fallback 3: Aktivitas Boarding (Sholat Berjamaah / Tahfizh / Izin Asrama)
                $dayWorship = $worshipByDate->get($curStr) ?? collect();
                $dayTahfizh = $tahfizhByDate->get($curStr) ?? collect();
                $matchedBoardingPermit = $isBoardingReport
                    ? $dormitoryPermitsPeriod->first(function ($bp) use ($curStr) {
                        $dep = $bp->scheduled_departure_at ? Carbon::parse($bp->scheduled_departure_at)->toDateString() : null;
                        $ret = $bp->actual_return_at
                            ? Carbon::parse($bp->actual_return_at)->toDateString()
                            : ($bp->scheduled_return_at ? Carbon::parse($bp->scheduled_return_at)->toDateString() : $dep);
                        return $dep && $curStr >= $dep && $curStr <= ($ret ?: $dep);
                    })
                    : null;

                if ($matchedPerm) {
                    $isSick = str_contains(strtolower((string) $matchedPerm->type), 'sakit');
                    $statusLabel = $isSick ? 'Sakit' : 'Izin';
                    $statusClass = 'status-less';
                    $note = $matchedPerm->reason ?: ($isSick ? 'Izin Sakit Disetujui' : 'Izin Disetujui');
                } elseif ($dayLms->isNotEmpty()) {
                    $statuses = $dayLms->map(fn ($r) => strtolower(trim((string) ($r->status ?? $r->status_hadir ?? ''))));
                    if ($statuses->contains(fn ($s) => in_array($s, ['h', 'hadir', 'present']))) {
                        $statusLabel = 'Hadir';
                        $statusClass = 'status-good';
                        $firstLms = $dayLms->first();
                        $time = $firstLms?->waktu_presensi ? Carbon::parse($firstLms->waktu_presensi)->format('H:i') . ' WIB' : null;
                        $note = 'Presensi Kelas (' . $dayLms->count() . ' mapel)';
                    } elseif ($statuses->contains(fn ($s) => in_array($s, ['s', 'sakit']))) {
                        $statusLabel = 'Sakit';
                        $statusClass = 'status-less';
                        $note = 'Sakit (Presensi Kelas)';
                    } elseif ($statuses->contains(fn ($s) => in_array($s, ['i', 'izin']))) {
                        $statusLabel = 'Izin';
                        $statusClass = 'status-less';
                        $note = 'Izin (Presensi Kelas)';
                    } else {
                        $statusLabel = 'Alpa';
                        $statusClass = 'status-not_done';
                        $note = 'Tanpa Keterangan';
                    }
                } elseif ($dayWorship->isNotEmpty() || $dayTahfizh->isNotEmpty()) {
                    $statusLabel = 'Hadir';
                    $statusClass = 'status-good';
                    $parts = [];
                    if ($dayWorship->isNotEmpty()) $parts[] = $dayWorship->count() . ' Shalat';
                    if ($dayTahfizh->isNotEmpty()) $parts[] = $dayTahfizh->count() . ' Tahfizh';
                    $note = 'Aktivitas Asrama (' . implode(', ', $parts) . ')';
                } elseif ($matchedBoardingPermit) {
                    $isMed = ($matchedBoardingPermit->permit_type === 'sakit_berobat' || $matchedBoardingPermit->presence_status === 'berobat');
                    $statusLabel = $isMed ? 'Sakit' : 'Izin';
                    $statusClass = 'status-less';
                    $note = $matchedBoardingPermit->destination ?: 'Izin Asrama';
                } else {
                    $dayCtx = app(CalendarOperationalResolverService::class)->resolveForUnitAndDate(
                        $curStr,
                        $student->educationUnit,
                        $programType,
                        $student
                    );
                    if ($dayCtx['is_holiday']) {
                        $statusLabel = 'Libur';
                        $statusClass = 'status-na';
                        $note = $dayCtx['reason'] ?: 'Libur Kalender Akademik';
                    }
                }
            }

            $weeklyAttendance[] = [
                'day_date' => $daysIndo[$cur->dayOfWeekIso - 1] . ', ' . $cur->translatedFormat('d M Y'),
                'status_label' => $statusLabel,
                'status_class' => $statusClass,
                'time' => $time,
                'note' => $note,
            ];
        }

        $headers = MutabaahDailyHeader::query()
            ->with(['details.agendaItem.category'])
            ->where('student_id', $student->id)
            ->whereBetween('activity_date', [$startOfWeek->toDateString(), $endOfWeek->toDateString()])
            ->get()
            ->keyBy(fn ($h) => Carbon::parse($h->activity_date)->toDateString());

        $weeklyWorship = [];
        $supervisorNotes = null;

        for ($i = 0; $i < $totalRangeDays; $i++) {
            $cur = $startOfWeek->copy()->addDays($i);
            $curStr = $cur->toDateString();
            $h = $headers->get($curStr);

            if ($h && !empty($h->supervisor_notes)) {
                $supervisorNotes = $h->supervisor_notes;
            }

            $prayerValues = ['subuh' => null, 'zuhur' => null, 'ashar' => null, 'maghrib' => null, 'isya' => null];
            $sunnahNotes = [];

            if ($h) {
                foreach ($h->details as $d) {
                    $code = strtolower((string) ($d->agendaItem?->code ?? $d->agendaItem?->name ?? ''));
                    $val = $d->status_value instanceof \BackedEnum ? $d->status_value->value : ($d->status_value !== null ? (string) $d->status_value : null);

                    if ($val === null || $val === '') {
                        continue;
                    }

                    if (str_contains($code, 'subuh')) $prayerValues['subuh'] = $val;
                    elseif (str_contains($code, 'zuhur') || str_contains($code, 'dzuhur')) $prayerValues['zuhur'] = $val;
                    elseif (str_contains($code, 'ashar')) $prayerValues['ashar'] = $val;
                    elseif (str_contains($code, 'maghrib')) $prayerValues['maghrib'] = $val;
                    elseif (str_contains($code, 'isya')) $prayerValues['isya'] = $val;
                    elseif (str_contains($code, 'dhuha') && $val === 'good') $sunnahNotes[] = 'Dhuha';
                    elseif (str_contains($code, 'tahajud') && $val === 'good') $sunnahNotes[] = 'Tahajud';
                    elseif (str_contains($code, 'dzikir') && $val === 'good') $sunnahNotes[] = 'Dzikir';
                    elseif ((str_contains($code, 'sedekah') || str_contains($code, 'infaq')) && $val === 'good') $sunnahNotes[] = 'Infaq';
                }
            }

            // Gabungkan data Absensi Shalat Berjamaah dari Musyrif / Guru (worship_attendance_details)
            $dayWorshipRows = $worshipByDate->get($curStr) ?? collect();
            foreach ($dayWorshipRows as $wr) {
                $pName = strtolower(trim((string) ($wr->prayer_name ?? '')));
                $wStat = strtolower(trim((string) ($wr->attendance_status ?? '')));
                $mappedVal = null;
                if (in_array($wStat, ['hadir_berjamaah', 'hadir', 'present', 'selesai', 'h'])) {
                    $mappedVal = 'good';
                } elseif (in_array($wStat, ['hadir_sendiri', 'terlambat', 'late'])) {
                    $mappedVal = 'less';
                } elseif (in_array($wStat, ['tidak_hadir', 'alpa', 'alpha', 'absent'])) {
                    $mappedVal = 'not_done';
                } elseif (in_array($wStat, ['izin', 'sakit', 'uzur_syarii', 'haid', 'dispensasi', 'safar'])) {
                    $mappedVal = 'na';
                }
                if (! $mappedVal) continue;

                if (str_contains($pName, 'subuh')) $prayerValues['subuh'] = $mappedVal;
                elseif (str_contains($pName, 'zuhur') || str_contains($pName, 'dzuhur')) $prayerValues['zuhur'] = $mappedVal;
                elseif (str_contains($pName, 'ashar') || str_contains($pName, 'asar')) $prayerValues['ashar'] = $mappedVal;
                elseif (str_contains($pName, 'maghrib') || str_contains($pName, 'magrib')) $prayerValues['maghrib'] = $mappedVal;
                elseif (str_contains($pName, 'isya')) $prayerValues['isya'] = $mappedVal;
                elseif (str_contains($pName, 'dhuha') && $mappedVal === 'good' && ! in_array('Dhuha', $sunnahNotes, true)) $sunnahNotes[] = 'Dhuha';
                elseif (str_contains($pName, 'tahajud') && $mappedVal === 'good' && ! in_array('Tahajud', $sunnahNotes, true)) $sunnahNotes[] = 'Tahajud';
            }

            $badgeMap = function ($val) {
                if ($val === 'good') return ['label' => 'Berjamaah', 'class' => 'status-good'];
                if ($val === 'less') return ['label' => 'Munfarid', 'class' => 'status-less'];
                if ($val === 'not_done') return ['label' => 'Tidak', 'class' => 'status-not_done'];
                if ($val === 'na') return ['label' => 'Udzur', 'class' => 'status-na'];
                return ['label' => '—', 'class' => 'status-na'];
            };

            $weeklyWorship[] = [
                'day_name' => $daysIndo[$cur->dayOfWeekIso - 1],
                'date_short' => $cur->format('d/m'),
                'subuh_label' => $badgeMap($prayerValues['subuh'])['label'],
                'subuh_class' => $badgeMap($prayerValues['subuh'])['class'],
                'zuhur_label' => $badgeMap($prayerValues['zuhur'])['label'],
                'zuhur_class' => $badgeMap($prayerValues['zuhur'])['class'],
                'ashar_label' => $badgeMap($prayerValues['ashar'])['label'],
                'ashar_class' => $badgeMap($prayerValues['ashar'])['class'],
                'maghrib_label' => $badgeMap($prayerValues['maghrib'])['label'],
                'maghrib_class' => $badgeMap($prayerValues['maghrib'])['class'],
                'isya_label' => $badgeMap($prayerValues['isya'])['label'],
                'isya_class' => $badgeMap($prayerValues['isya'])['class'],
                'sunnah_summary' => !empty($sunnahNotes) ? implode(', ', array_slice($sunnahNotes, 0, 3)) : '—',
            ];
        }

        $tahfizhLog = \App\Models\TahfizhDailyLog::query()
            ->where('student_id', $student->id)
            ->whereDate('record_date', '>=', $startOfWeek->toDateString())
            ->whereDate('record_date', '<=', $endOfWeek->toDateString())
            ->orderBy('record_date', 'desc')
            ->first();

        $tahfizhData = [
            'last_surah' => $tahfizhLog?->hafalan_surah_name ?? $tahfizhLog?->surah ?? 'Belum ada setoran tercatat',
            'last_date' => $tahfizhLog ? Carbon::parse($tahfizhLog->record_date)->translatedFormat('d F Y') : '—',
            'total_lines' => $tahfizhLog?->hafalan_baris ? ($tahfizhLog->hafalan_baris . ' Baris') : '0 Baris',
            'target_lines' => $tahfizhLog?->target_baris ? ($tahfizhLog->target_baris . ' Baris / Pekan') : '—',
            'status' => $tahfizhLog?->keterangan ?? ($tahfizhLog ? 'Tercatat' : 'Belum Ada Data'),
        ];

        $parentSignature = MutabaahParentSignature::query()
            ->whereIn('daily_header_id', $headers->pluck('id'))
            ->latest('signed_at')
            ->first();

        $latestSignableHeader = $headers
            ->sortByDesc('activity_date')
            ->first(fn ($h) => ($h->good_count + $h->less_count + $h->not_done_count) > 0 || $h->details->whereNotNull('status_value')->isNotEmpty());

        $latestSignableSigned = $latestSignableHeader
            ? MutabaahParentSignature::query()
                ->where('daily_header_id', $latestSignableHeader->id)
                ->where('signature_status', 'approved')
                ->exists()
            : false;

        $periodText = $range === 'harian'
            ? $startOfWeek->translatedFormat('l, d F Y')
            : ($range === 'bulanan'
                ? $startOfWeek->translatedFormat('F Y') . ' (' . $startOfWeek->translatedFormat('d M') . ' – ' . $endOfWeek->translatedFormat('d M Y') . ')'
                : $startOfWeek->translatedFormat('d F Y') . ' s.d. ' . $endOfWeek->translatedFormat('d F Y'));
        $docNumber = 'MUT/' . $startOfWeek->format('Y/m') . '/' . substr($student->id, 0, 8);

        // Bangun rincian per butir amalan (100% dinamis dari template aktif & details DB)
        $template = app(MutabaahDailyService::class)->resolveStudentTemplate($student, $endOfWeek->toDateString());
        $unitProgram = strtolower((string) ($unit?->program_type ?? ''));
        $isBoardingUnit = $unitProgram === 'boarding'
            || \Illuminate\Support\Str::contains(strtoupper(($unit?->name ?? '') . ' ' . ($unit?->code ?? '') . ' ' . ($unit?->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']);
        $programType = $isBoardingUnit ? 'boarding' : 'fullday';
        $rules = DB::table('mutabaah_input_rules')
            ->where('program_type', $programType)
            ->where('is_active', true)
            ->get()
            ->keyBy('agenda_item_id');

        $periodCalendarCtx = app(CalendarOperationalResolverService::class)->resolveForUnitAndDate(
            $endOfWeek->toDateString(),
            $unit,
            $programType,
            $student
        );
        $isPeriodFullHome = (bool) ($periodCalendarCtx['is_full_home'] ?? false);

        $itemMap = [];
        if ($template) {
            foreach ($template->items->where('is_active', true)->sortBy('sort_order') as $ti) {
                $rule = $rules->get($ti->agenda_item_id);
                $isHome = $isPeriodFullHome || ($programType === 'fullday' && ($rule?->input_source === 'parent' || $rule?->location === 'home'));
                $itemScope = $isHome ? 'home' : ($isBoardingUnit ? 'boarding' : 'school');

                $itemMap[(string) $ti->agenda_item_id] = [
                    'agenda_item_id' => $ti->agenda_item_id,
                    'name' => $ti->agendaItem?->name ?? '-',
                    'category' => $ti->agendaItem?->category?->name ?? "Mutaba'ah Yaumiyyah",
                    'scope' => $itemScope,
                    'good_count' => 0,
                    'less_count' => 0,
                    'not_done_count' => 0,
                    'na_count' => 0,
                    'total_filled' => 0,
                    'percentage' => 0,
                    'latest_status' => null,
                ];
            }
        }

        foreach ($headers->sortBy('activity_date') as $hdr) {
            foreach ($hdr->details as $det) {
                $agId = (string) $det->agenda_item_id;
                if (! isset($itemMap[$agId])) {
                    $itemScope = $det->input_location === 'home' ? 'home' : ($isBoardingUnit ? 'boarding' : 'school');
                    $itemMap[$agId] = [
                        'agenda_item_id' => $det->agenda_item_id,
                        'name' => $det->agendaItem?->name ?? '-',
                        'category' => $det->agendaItem?->category?->name ?? "Mutaba'ah Yaumiyyah",
                        'scope' => $itemScope,
                        'good_count' => 0,
                        'less_count' => 0,
                        'not_done_count' => 0,
                        'na_count' => 0,
                        'total_filled' => 0,
                        'percentage' => 0,
                        'latest_status' => null,
                    ];
                }
                $val = $det->status_value instanceof \BackedEnum ? $det->status_value->value : ($det->status_value !== null ? (string) $det->status_value : null);
                if ($val === 'good') $itemMap[$agId]['good_count']++;
                elseif ($val === 'less') $itemMap[$agId]['less_count']++;
                elseif ($val === 'not_done') $itemMap[$agId]['not_done_count']++;
                elseif ($val === 'na') $itemMap[$agId]['na_count']++;
                if ($val !== null && $val !== '' && $val !== 'na') {
                    $itemMap[$agId]['total_filled']++;
                    $itemMap[$agId]['latest_status'] = $val;
                }
            }
        }

        $periodTotalDays = max(1, (int) ($startOfWeek->copy()->startOfDay()->diffInDays($endOfWeek->copy()->startOfDay()) + 1));
        $itemBreakdown = collect(array_values($itemMap))
            ->filter(function ($row) use ($scope) {
                if ($scope === 'home') return $row['scope'] === 'home';
                if ($scope === 'school') return $row['scope'] !== 'home';
                return true;
            })
            ->map(function ($row) use ($periodTotalDays) {
                $targetDays = max(1, $periodTotalDays - (int) ($row['na_count'] ?? 0));
                $row['target_days'] = $targetDays;
                $row['percentage'] = $row['total_filled'] > 0
                    ? (int) round(($row['good_count'] / $targetDays) * 100)
                    : 0;
                return $row;
            })
            ->values()
            ->all();

        $docTitleMap = [
            'harian' => "LAPORAN HARIAN MUTABA'AH SANTRI",
            'pekanan' => "LAPORAN PERKEMBANGAN & MUTABA'AH PEKANAN",
            'bulanan' => "LAPORAN BULANAN MUTABA'AH SANTRI",
            'semester' => "LAPORAN SEMESTER MUTABA'AH SANTRI",
        ];

        // Rekap Kehadiran per Mata Pelajaran (LmsPresensi)
        $subjectMap = [];
        foreach ($lmsRows as $lr) {
            $subjName = $lr->jadwalPelajaran?->subject?->name
                ?? $lr->jadwalPelajaran?->subject?->nama
                ?? $lr->session?->schedule?->subject?->name
                ?? $lr->session?->schedule?->subject?->nama
                ?? 'Pelajaran Kelas';
            if (! isset($subjectMap[$subjName])) {
                $subjectMap[$subjName] = [
                    'subject_name' => $subjName,
                    'hadir' => 0,
                    'terlambat' => 0,
                    'izin' => 0,
                    'sakit' => 0,
                    'alpa' => 0,
                    'total' => 0,
                    'percentage' => 0,
                ];
            }
            $st = strtolower(trim((string) ($lr->status ?? $lr->status_hadir ?? '')));
            if (in_array($st, ['h', 'hadir', 'present'])) $subjectMap[$subjName]['hadir']++;
            elseif (in_array($st, ['t', 'terlambat', 'late'])) $subjectMap[$subjName]['terlambat']++;
            elseif (in_array($st, ['i', 'izin'])) $subjectMap[$subjName]['izin']++;
            elseif (in_array($st, ['s', 'sakit'])) $subjectMap[$subjName]['sakit']++;
            else $subjectMap[$subjName]['alpa']++;
            $subjectMap[$subjName]['total']++;
        }
        $subjectAttendance = collect(array_values($subjectMap))->map(function ($row) {
            $row['percentage'] = $row['total'] > 0
                ? (int) round((($row['hadir'] + $row['terlambat']) / $row['total']) * 100)
                : 0;
            return $row;
        })->values()->all();

        // Ringkasan Kedisiplinan (PointTransaction) pada periode laporan
        $disciplineItems = [];
        $positiveCount = 0;
        $violationCount = 0;
        if (Schema::hasTable('point_transactions')) {
            $ptRows = \App\Models\PointTransaction::query()
                ->where('student_id', $student->id)
                ->whereBetween('transaction_date', [$startStr, $endStr])
                ->orderByDesc('transaction_date')
                ->limit(10)
                ->get();
            foreach ($ptRows as $pt) {
                $isPos = (int) ($pt->points ?? 0) >= 0;
                if ($isPos) $positiveCount++;
                else $violationCount++;
                $disciplineItems[] = [
                    'date' => $pt->transaction_date ? Carbon::parse($pt->transaction_date)->translatedFormat('d M Y') : '-',
                    'type' => $isPos ? 'baik' : 'pembinaan',
                    'description' => $pt->description ?: ($isPos ? 'Catatan Kedisiplinan Baik' : 'Catatan Pembinaan'),
                ];
            }
        }
        $disciplineSummary = [
            'total' => count($disciplineItems),
            'positive_count' => $positiveCount,
            'violation_count' => $violationCount,
            'items' => $disciplineItems,
        ];

        return [
            'doc_title' => $docTitleMap[$range] ?? "LAPORAN PERKEMBANGAN & MUTABA'AH PEKANAN",
            'range' => $range,
            'date_from' => $startOfWeek->toDateString(),
            'date_to' => $endOfWeek->toDateString(),
            'scope' => $scope,
            'item_breakdown' => $itemBreakdown,
            'subject_attendance' => $subjectAttendance,
            'discipline_summary' => $disciplineSummary,
            'foundation_name' => $foundationName,
            'unit_name' => $unitName,
            'unit_motto' => $unitMotto,
            'unit_address' => $unitAddress,
            'unit_phone' => $unitPhone,
            'unit_email' => $unitEmail,
            'unit_npsn' => $unitNpsn,
            'unit_akreditasi' => $unitAkreditasi,
            'period_text' => $periodText,
            'printed_at' => now()->translatedFormat('d F Y H:i') . ' WIB',
            'printed_date' => now()->translatedFormat('d F Y'),
            'doc_number' => $docNumber,
            'student' => $student,
            'class_name' => $className,
            'wali_kelas_name' => $waliKelasName,
            'parent_name' => $parentName,
            'principal_name' => $principalName,
            'principal_nip' => $principalNip,
            'program_type' => $student->educationUnit?->program_type ?? 'Terpadu',
            'summary' => $summary,
            'weekly_attendance' => $weeklyAttendance,
            'weekly_worship' => $weeklyWorship,
            'tahfizh_data' => $tahfizhData,
            'supervisor_notes' => $supervisorNotes,
            'parent_signature' => $parentSignature,
            'latest_signable_header_id' => $latestSignableHeader?->id,
            'latest_signable_header_signed' => $latestSignableSigned,
        ];
    }
}

