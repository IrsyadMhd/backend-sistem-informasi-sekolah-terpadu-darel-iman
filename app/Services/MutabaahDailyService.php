<?php

namespace App\Services;

use App\Enums\Mutabaah\RecordStatus;
use App\Enums\Mutabaah\SupervisorType;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MutabaahActivityLog;
use App\Models\MutabaahDailyDetail;
use App\Models\MutabaahDailyHeader;
use App\Models\MutabaahSupervisorAssignment;
use App\Models\MutabaahTemplate;
use App\Models\MutabaahTemplateAssignment;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MutabaahDailyService
{
    public function __construct(
        private readonly MutabaahAssessmentService $assessment,
        private readonly AccessScopeService $accessScope
    ) {}

    public function assignments(User $user, string $date): Collection
    {
        $employee = Employee::query()->where('user_id', $user->id)->first();
        $employeeId = $employee?->id;
        $unitId = $user->education_unit_id ?: $employee?->unit_id ?: $employee?->education_unit_id;

        $isSupervisor = $this->accessScope->isSupervisor($user)
            || $user->can('mutabaah.report.view')
            || $user->can('mutabaah.recap.view');

        abort_unless($employeeId || $isSupervisor, 403, 'Akun tidak terhubung dengan data pembimbing.');

        $assignments = MutabaahSupervisorAssignment::query()
            ->with(['employee:id,nama_lengkap', 'educationUnit:id,name', 'kelas:id,name,level', 'rombel:id,nama_kelas', 'template.items.agendaItem.category'])
            ->active()->byDate($date)
            ->when(! $this->accessScope->hasGlobalScope($user) && ! $isSupervisor, fn (Builder $q) => $q->where('employee_id', $employeeId))
            ->when($isSupervisor && ! $this->accessScope->hasGlobalScope($user) && $unitId, fn (Builder $q) => $q->where('education_unit_id', $unitId))
            ->orderByDesc('is_primary')->get();

        // Auto-provision default bimbingan untuk Guru Mapel jika belum ada assignment manual
        if ($assignments->isEmpty() && $employeeId) {
            $classSchedules = ClassSchedule::query()
                ->where('employee_id', $employeeId)
                ->where(fn ($q) => $q->whereNotNull('kelas_id')->orWhereNotNull('class_id'))
                ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'))
                ->get();

            $activeYearId = AcademicYear::where('is_active', true)->value('id');
            $activeSemId = Semester::where('is_active', true)->value('id');

            foreach ($classSchedules->unique(fn ($sched) => $sched->kelas_id ?: $sched->class_id) as $sched) {
                $rombelId = $sched->kelas_id ?: $sched->class_id;
                $cls = $rombelId ? Kelas::find($rombelId) : null;
                if (! $cls) {
                    continue;
                }
                $unit = $cls->unit_pendidikan_id ?: $unitId;
                if (! $unit || ! $activeYearId || ! $activeSemId) {
                    continue;
                }

                $tplId = MutabaahTemplateAssignment::query()
                    ->active()
                    ->byDate($date)
                    ->where('education_unit_id', $unit)
                    ->where('academic_year_id', $activeYearId)
                    ->where('semester_id', $activeSemId)
                    ->where(fn ($q) => $q->whereNull('kelas_id')->orWhere('kelas_id', $cls->parent_id ?? $cls->id))
                    ->where(fn ($q) => $q->whereNull('rombel_id')->orWhere('rombel_id', $cls->id))
                    ->orderByDesc('priority')
                    ->value('template_id');

                MutabaahSupervisorAssignment::firstOrCreate(
                    [
                        'employee_id' => $employeeId,
                        'rombel_id' => $cls->id,
                        'academic_year_id' => $activeYearId,
                        'semester_id' => $activeSemId,
                    ],
                    [
                        'supervisor_type' => 'pembimbing',
                        'education_unit_id' => $unit,
                        'template_id' => $tplId,
                        'start_date' => now()->startOfYear()->toDateString(),
                        'end_date' => now()->endOfYear()->toDateString(),
                        'is_primary' => false,
                        'can_input' => true,
                        'can_edit' => true,
                        'can_finalize' => true,
                        'can_view_report' => true,
                        'status' => 'active',
                    ]
                );
            }

            $assignments = MutabaahSupervisorAssignment::query()
                ->with(['employee:id,nama_lengkap', 'educationUnit:id,name', 'kelas:id,name,level', 'rombel:id,nama_kelas', 'template.items.agendaItem.category'])
                ->active()->byDate($date)
                ->when(! $this->accessScope->hasGlobalScope($user) && ! $isSupervisor, fn (Builder $q) => $q->where('employee_id', $employeeId))
                ->when($isSupervisor && ! $this->accessScope->hasGlobalScope($user) && $unitId, fn (Builder $q) => $q->where('education_unit_id', $unitId))
                ->orderByDesc('is_primary')->get();
        }

        return $assignments;
    }

    public function context(User $user, array $filters): array
    {
        $date = Carbon::parse($filters['date'] ?? now())->toDateString();
        $assignments = $this->assignments($user, $date);
        if ($id = $filters['supervisor_assignment_id'] ?? null) {
            $assignments = $assignments->where('id', $id)->values();
        }
        $assignment = $assignments->first();
        $template = $assignment ? $this->resolveTemplate($assignment, $date) : null;
        $calendarContext = app(CalendarOperationalResolverService::class)->resolveForUnitAndDate(
            $date,
            $assignment?->educationUnit
        );

        return [
            'date' => $date,
            'assignments' => $assignments->map(fn ($item) => $this->assignmentData($item, $user)),
            'selected_assignment_id' => $assignment?->id,
            'template' => $template ? $this->templateData($template, $assignment) : null,
            'calendar_context' => $calendarContext,
            'can_reopen' => ($user->hasRole('Super Admin') || $user->can('mutabaah.daily.reopen')) && ! $user->hasRole('Kepala Sekolah'),
        ];
    }

    public function students(User $user, array $filters): array
    {
        $assignment = $this->ownedAssignment($user, $filters['supervisor_assignment_id'], $filters['date']);
        $template = $this->resolveTemplate($assignment, $filters['date']);
        abort_unless($template, 422, 'Template aktif tidak ditemukan untuk assignment dan tanggal ini.');

        $query = $this->studentScope($assignment)->with(['educationUnit:id,name', 'kelas:id,nama_kelas', 'schoolClass:id,name,level', 'parent:id,full_name,phone']);
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => $q->where('full_name', 'ilike', "%{$search}%")->orWhere('nis', 'ilike', "%{$search}%"));
        }
        $students = $query->orderBy('full_name')->get();
        $headers = MutabaahDailyHeader::query()->withCount('details')->whereIn('student_id', $students->pluck('id'))
            ->where('template_id', $template->id)->byDate($filters['date'])->get()->keyBy('student_id');

        return [
            'template' => $this->templateData($template, $assignment),
            'students' => $students->map(function (Student $student) use ($headers) {
                $header = $headers->get($student->id);
                $meta = $student->metadata ?? [];
                $parentName = data_get($meta, 'nama_ayah')
                    ?: data_get($meta, 'ayah.nama')
                    ?: data_get($meta, 'orang_tua.nama_ayah')
                    ?: data_get($meta, 'nama_ibu')
                    ?: data_get($meta, 'ibu.nama')
                    ?: data_get($meta, 'orang_tua.nama_ibu')
                    ?: data_get($meta, 'nama_wali')
                    ?: data_get($meta, 'wali.nama')
                    ?: (is_string(data_get($meta, 'orang_tua')) ? data_get($meta, 'orang_tua') : null)
                    ?: data_get($meta, 'orang_tua.nama')
                    ?: data_get($meta, 'nama_ortu')
                    ?: data_get($meta, 'parent_name')
                    ?: $student->parent?->full_name
                    ?: null;

                return [
                    'id' => $student->id, 'nis' => $student->nis, 'name' => $student->full_name,
                    'photo' => data_get($student->metadata, 'photo'),
                    'class_name' => $student->kelas?->nama_kelas ?? $student->schoolClass?->name,
                    'rombel_name' => $student->kelas?->nama_kelas ?? data_get($student->metadata, 'rombel_name'),
                    'parent_name' => $parentName,
                    'metadata' => $student->metadata,
                    'header_id' => $header?->id, 'status' => $header?->status?->value ?? 'draft',
                    'progress' => $header && $header->total_items ? round(($header->details_count / $header->total_items) * 100) : 0,
                    'score' => $header?->score, 'notes' => $header?->supervisor_notes,
                ];
            })->values(),
        ];
    }

    public function detail(User $user, string $studentId, array $filters): array
    {
        $assignment = $this->ownedAssignment($user, $filters['supervisor_assignment_id'], $filters['date']);
        $student = $this->studentScope($assignment)->with(['schoolClass', 'parent:id,full_name,phone'])->findOrFail($studentId);
        $template = $this->resolveTemplate($assignment, $filters['date']);
        abort_unless($template, 422, 'Template aktif tidak ditemukan.');
        $header = MutabaahDailyHeader::with('details')->where([
            'student_id' => $studentId, 'template_id' => $template->id,
        ])->byDate($filters['date'])->first();
        $history = MutabaahDailyHeader::query()->where('student_id', $studentId)
            ->whereDate('activity_date', '<=', $filters['date'])->latest('activity_date')->limit(7)
            ->get(['activity_date', 'score', 'status', 'good_count', 'less_count', 'not_done_count', 'na_count']);

        $meta = $student->metadata ?? [];
        $parentName = data_get($meta, 'nama_ayah')
            ?: data_get($meta, 'ayah.nama')
            ?: data_get($meta, 'orang_tua.nama_ayah')
            ?: data_get($meta, 'nama_ibu')
            ?: data_get($meta, 'ibu.nama')
            ?: data_get($meta, 'orang_tua.nama_ibu')
            ?: data_get($meta, 'nama_wali')
            ?: data_get($meta, 'wali.nama')
            ?: (is_string(data_get($meta, 'orang_tua')) ? data_get($meta, 'orang_tua') : null)
            ?: data_get($meta, 'orang_tua.nama')
            ?: data_get($meta, 'nama_ortu')
            ?: data_get($meta, 'parent_name')
            ?: $student->parent?->full_name
            ?: null;

        return [
            'student' => [
                'id' => $student->id, 'name' => $student->full_name, 'nis' => $student->nis,
                'photo' => data_get($student->metadata, 'photo'),
                'class_name' => $student->schoolClass?->name,
                'parent_name' => $parentName,
                'metadata' => $student->metadata,
            ],
            'header' => $header,
            'values' => $header?->details->keyBy('template_item_id') ?? collect(),
            'history' => $history,
        ];
    }

    public function saveCell(User $user, array $data, Request $request): MutabaahDailyHeader
    {
        abort_if($user->hasRole('Kepala Sekolah'), 403, 'Akses Kepala Sekolah hanya untuk monitoring dan rekapitulasi data.');

        return DB::transaction(function () use ($user, $data) {
            $assignment = $this->ownedAssignment($user, $data['supervisor_assignment_id'], $data['activity_date']);
            abort_unless($assignment->can_input || $assignment->can_edit, 403, 'Assignment tidak memiliki hak input.');
            $student = $this->studentScope($assignment)->findOrFail($data['student_id']);
            $template = $this->resolveTemplate($assignment, $data['activity_date']);
            $item = $template?->items()->whereKey($data['template_item_id'])->where('is_active', true)->first();
            abort_unless($template && $item, 422, 'Item tidak termasuk template aktif.');
            $header = $this->header($student, $assignment, $template, $data['activity_date'], $user->id);
            abort_if($header->status->value !== 'draft', 409, 'Data sudah difinalisasi dan harus dibuka kembali sebelum diubah.');
            $detail = MutabaahDailyDetail::updateOrCreate(
                ['daily_header_id' => $header->id, 'template_item_id' => $item->id],
                ['agenda_item_id' => $item->agenda_item_id, 'status_value' => $data['status_value'] ?? null,
                    'numeric_value' => $data['numeric_value'] ?? null, 'text_value' => $data['text_value'] ?? null,
                    'notes' => $data['notes'] ?? null, 'input_by' => $user->id, 'input_at' => now(),
                    'input_source' => 'teacher', 'verification_status' => 'verified', 'verified_by' => $user->id, 'verified_at' => now()]
            );
            $this->assessment->recalculate($header);
            $header->touch();
            $freshHeader = $header->fresh();
            DB::afterCommit(fn () => $this->broadcastMutabaahActivity($freshHeader, $user));

            return $header->fresh('details');
        });
    }

    public function bulkSave(User $user, array $data, Request $request): int
    {
        return DB::transaction(function () use ($user, $data, $request) {
            foreach (array_unique($data['student_ids']) as $studentId) {
                $this->saveCell($user, [
                    'student_id' => $studentId, 'activity_date' => $data['activity_date'],
                    'supervisor_assignment_id' => $data['supervisor_assignment_id'],
                    'template_item_id' => $data['template_item_id'],
                    'status_value' => $data['value']['status_value'] ?? null,
                    'numeric_value' => $data['value']['numeric_value'] ?? null,
                    'text_value' => $data['value']['text_value'] ?? null,
                ], $request);
            }

            return count(array_unique($data['student_ids']));
        });
    }

    public function copyPrevious(User $user, array $data, Request $request): int
    {
        $previous = Carbon::parse($data['activity_date'])->subDay()->toDateString();

        return DB::transaction(function () use ($user, $data, $request, $previous) {
            $count = 0;
            foreach ($data['student_ids'] as $studentId) {
                $source = MutabaahDailyHeader::with('details')->where('student_id', $studentId)->byDate($previous)->first();
                if (! $source) {
                    continue;
                }
                foreach ($source->details as $detail) {
                    $this->saveCell($user, [
                        'student_id' => $studentId, 'activity_date' => $data['activity_date'],
                        'supervisor_assignment_id' => $data['supervisor_assignment_id'],
                        'template_item_id' => $detail->template_item_id, 'status_value' => $detail->status_value?->value,
                        'numeric_value' => $detail->numeric_value, 'text_value' => $detail->text_value, 'notes' => $detail->notes,
                    ], $request);
                }
                $count++;
            }

            return $count;
        });
    }

    public function finalize(User $user, array $data): int
    {
        abort_if($user->hasRole('Kepala Sekolah'), 403, 'Akses Kepala Sekolah hanya untuk monitoring dan rekapitulasi data.');

        return DB::transaction(function () use ($user, $data) {
            $assignment = $this->ownedAssignment($user, $data['supervisor_assignment_id'], $data['activity_date']);
            abort_unless($assignment->can_finalize, 403, 'Assignment tidak memiliki hak finalisasi.');
            $template = $this->resolveTemplate($assignment, $data['activity_date']);
            $headers = MutabaahDailyHeader::whereIn('student_id', $data['student_ids'])
                ->where('template_id', $template->id)->byDate($data['activity_date'])->lockForUpdate()->get();
            abort_if($headers->count() !== count(array_unique($data['student_ids'])), 422, 'Sebagian siswa belum memiliki data draft.');
            foreach ($headers as $header) {
                $this->studentScope($assignment)->findOrFail($header->student_id);
                abort_if($header->status->value !== 'draft', 409, 'Sebagian data sudah difinalisasi.');
                $alreadyParentSigned = $header->parentSignatures()->where('signature_status', 'approved')->exists();
                $header->update(['status' => $alreadyParentSigned ? 'parent_signed' : 'finalized', 'finalized_by' => $user->id, 'finalized_at' => now(), 'updated_by' => $user->id]);
            }

            return $headers->count();
        });
    }

    public function reopen(User $user, array $data, Request $request): MutabaahDailyHeader
    {
        abort_unless($user->hasRole('Super Admin') || $user->can('mutabaah.daily.reopen'), 403, 'Tidak memiliki permission membuka finalisasi.');

        return DB::transaction(function () use ($user, $data, $request) {
            $assignment = $this->ownedAssignment($user, $data['supervisor_assignment_id'], $data['activity_date']);
            $template = $this->resolveTemplate($assignment, $data['activity_date']);
            $header = MutabaahDailyHeader::where('student_id', $data['student_id'])->where('template_id', $template->id)->byDate($data['activity_date'])->lockForUpdate()->firstOrFail();
            $old = $header->only(['status', 'finalized_by', 'finalized_at']);
            $header->update(['status' => 'draft', 'finalized_by' => null, 'finalized_at' => null, 'updated_by' => $user->id]);
            MutabaahActivityLog::create(['user_id' => $user->id, 'subject_type' => MutabaahDailyHeader::class, 'subject_id' => $header->id,
                'event' => 'reopened', 'old_values' => $old, 'new_values' => ['status' => 'draft', 'reason' => $data['reason'] ?? null],
                'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'created_at' => now()]);

            return $header->fresh();
        });
    }

    private function ownedAssignment(User $user, string $id, string $date): MutabaahSupervisorAssignment
    {
        $assignment = $this->assignments($user, $date)->firstWhere('id', $id);
        abort_unless($assignment, 403, 'Assignment tidak aktif atau berada di luar scope pengguna.');

        return $assignment;
    }

    private function studentScope(MutabaahSupervisorAssignment $assignment): Builder
    {
        $classId = $assignment->rombel_id ?: $assignment->kelas_id;

        return Student::query()->active()
            ->when($assignment->education_unit_id, fn ($q, $uId) => $q->where('unit_id', $uId))
            ->when($classId, fn ($q, $id) => $q->where(fn ($sq) => $sq->where('kelas_id', $id)->orWhere('class_id', $id)))
            ->when($assignment->mentoring_group, fn ($q, $group) => $q->where('metadata->mentoring_group', $group))
            ->when($assignment->dormitory_id, fn ($q, $id) => $q->where('metadata->dormitory_id', $id))
            ->when($assignment->room_id, fn ($q, $id) => $q->where('metadata->room_id', $id));
    }

    private function resolveTemplate(MutabaahSupervisorAssignment $assignment, string $date): ?MutabaahTemplate
    {
        if ($assignment->template_id) {
            $explicit = MutabaahTemplate::with('items.agendaItem.category')->active()->byDate($date)->find($assignment->template_id);
            if ($explicit) {
                return $explicit;
            }
        }

        $matched = MutabaahTemplateAssignment::query()->active()->byDate($date)
            ->where('education_unit_id', $assignment->education_unit_id)
            ->when($assignment->academic_year_id, fn ($q, $ay) => $q->where('academic_year_id', $ay))
            ->when($assignment->semester_id, fn ($q, $sem) => $q->where('semester_id', $sem))
            ->where(fn ($q) => $q->whereNull('kelas_id')->orWhere('kelas_id', $assignment->kelas_id))
            ->where(fn ($q) => $q->whereNull('rombel_id')->orWhere('rombel_id', $assignment->rombel_id))
            ->orderByDesc('priority')->first();

        if ($matched) {
            $tpl = $matched->template()->with('items.agendaItem.category')->where('is_active', true)->first();
            if ($tpl) {
                return $tpl;
            }
        }

        if ($assignment->education_unit_id) {
            $unitTpl = MutabaahTemplate::with('items.agendaItem.category')
                ->where('education_unit_id', $assignment->education_unit_id)
                ->where('is_active', true)
                ->first();
            if ($unitTpl) {
                return $unitTpl;
            }
        }

        return MutabaahTemplate::with('items.agendaItem.category')->where('is_active', true)->first();
    }

    public function resolveStudentTemplate(Student $student, string $date): ?MutabaahTemplate
    {
        $matched = MutabaahTemplateAssignment::query()
            ->active()
            ->byDate($date)
            ->where('education_unit_id', $student->unit_id)
            ->where(fn ($q) => $q->whereNull('kelas_id')->orWhere('kelas_id', $student->class_id)->orWhere('kelas_id', $student->kelas_id))
            ->where(fn ($q) => $q->whereNull('rombel_id')->orWhere('rombel_id', $student->kelas_id))
            ->orderByDesc('priority')
            ->first();

        if ($matched) {
            $tpl = $matched->template()->with('items.agendaItem.category')->where('is_active', true)->first();
            if ($tpl) {
                return $tpl;
            }
        }

        if ($student->unit_id) {
            $unitTpl = MutabaahTemplate::with('items.agendaItem.category')
                ->where('education_unit_id', $student->unit_id)
                ->where('is_active', true)
                ->first();
            if ($unitTpl) {
                return $unitTpl;
            }
        }

        return MutabaahTemplate::with('items.agendaItem.category')->where('is_active', true)->orderByDesc('created_at')->first()
            ?? MutabaahTemplate::with('items.agendaItem.category')->first();
    }

    public function studentSheet(User $user, string $studentId, string $dateFrom, string $dateTo): array
    {
        $student = Student::with(['educationUnit:id,name,code,level,program_type', 'kelas:id,nama_kelas,tingkat,jenjang', 'schoolClass:id,name,level'])->findOrFail($studentId);
        if (! $this->accessScope->hasGlobalScope($user)) {
            $this->accessScope->assertEducationUnitAccess($user, (string) $student->unit_id);
        }

        $template = $this->resolveStudentTemplate($student, $dateTo);
        $unit = $student->educationUnit;
        $isBoarding = $unit
            ? (strtolower((string) ($unit->program_type ?? '')) === 'boarding' || Str::contains(strtoupper($unit->name . ' ' . $unit->code . ' ' . ($unit->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']))
            : false;
        $programType = $isBoarding ? 'boarding' : 'fullday';

        $rules = DB::table('mutabaah_input_rules')
            ->where('program_type', $programType)
            ->where('is_active', true)
            ->get()
            ->keyBy('agenda_item_id');

        $resolver = app(CalendarOperationalResolverService::class);
        $resolveDate = Carbon::now('Asia/Jakarta')->min(Carbon::parse($dateTo))->toDateString();
        $calendarContext = $resolver->resolveForUnitAndDate(
            $resolveDate,
            $unit,
            $programType,
            $student
        );
        $calendarDays = [];
        $cursor = Carbon::parse($dateFrom)->startOfDay();
        $endCursor = Carbon::parse($dateTo)->startOfDay();
        while ($cursor->lte($endCursor)) {
            $dKey = $cursor->toDateString();
            $calendarDays[$dKey] = $resolver->resolveForUnitAndDate($dKey, $unit, $programType, $student);
            $cursor->addDay();
        }
        $isFullHomeDay = (bool) ($calendarContext['is_full_home'] ?? false);

        $items = $template
            ? $template->items->where('is_active', true)->sortBy('sort_order')->values()->map(function ($item, $idx) use ($rules, $programType, $isBoarding, $isFullHomeDay) {
                $rule = $rules->get($item->agenda_item_id);
                $isHome = $isFullHomeDay || ($programType === 'fullday' && ($rule?->input_source === 'parent' || $rule?->location === 'home'));

                return [
                    'no' => $item->sort_order ?: ($idx + 1),
                    'template_item_id' => $item->id,
                    'agenda_item_id' => $item->agenda_item_id,
                    'code' => $item->agendaItem?->code ?? "AGENDA-{$idx}",
                    'name' => $item->agendaItem?->name ?? '-',
                    'displayName' => $item->agendaItem?->name ?? '-',
                    'category' => $item->agendaItem?->category?->name ?? "Mutaba'ah Yaumiyyah",
                    'scope' => $isFullHomeDay ? 'home' : ($isBoarding ? 'dorm' : ($isHome ? 'home' : 'school')),
                    'role' => $isFullHomeDay ? 'Ortu' : ($isBoarding ? 'Musyrif' : ($isHome ? 'Ortu' : 'Ustadz')),
                ];
            })
            : collect();

        $headers = MutabaahDailyHeader::query()
            ->with(['details', 'parentSignatures'])
            ->where('student_id', $student->id)
            ->whereDate('activity_date', '>=', $dateFrom)
            ->whereDate('activity_date', '<=', $dateTo)
            ->get();

        $cells = [];
        $dailySignatures = [];
        foreach ($headers as $h) {
            $dStr = Carbon::parse($h->activity_date)->toDateString();
            $hStatus = $h->status?->value ?? (string) $h->status;
            $leftSigned = $hStatus === 'finalized' || ! empty($h->finalized_at);
            $rightSigned = $hStatus === 'parent_signed' || $h->parentSignatures->contains(fn ($sig) => ($sig->signature_status?->value ?? $sig->signature_status) === 'approved');
            $dailySignatures[$dStr] = [
                'left' => ($dailySignatures[$dStr]['left'] ?? false) || $leftSigned,
                'right' => ($dailySignatures[$dStr]['right'] ?? false) || $rightSigned,
            ];
            foreach ($h->details as $det) {
                $statusVal = $det->status_value?->value ?? $det->status_value;
                if ($statusVal !== null) {
                    $cells["{$det->template_item_id}:{$dStr}"] = $statusVal;
                    $cells["{$det->agenda_item_id}:{$dStr}"] = $statusVal;
                }
            }
        }

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->full_name,
                'nis' => $student->nis,
                'unit_id' => $student->unit_id,
                'unit_name' => $unit?->name,
                'class_name' => $student->kelas?->nama_kelas ?? $student->schoolClass?->name,
                'is_boarding' => $isBoarding,
                'program_type' => $programType,
            ],
            'template' => $template ? [
                'id' => $template->id,
                'name' => $template->name,
                'program_type' => $programType,
                'items' => $items,
            ] : null,
            'cells' => $cells,
            'daily_signatures' => $dailySignatures,
            'calendar_context' => $calendarContext,
            'calendar_days' => $calendarDays,
        ];
    }

    public function saveStudentSheet(User $user, array $data): array
    {
        abort_if($user->hasRole('Kepala Sekolah'), 403, 'Akses Kepala Sekolah hanya untuk monitoring dan rekapitulasi data.');

        $student = Student::with('educationUnit:id,name,code,level,program_type')->findOrFail($data['student_id']);
        if (! $this->accessScope->hasGlobalScope($user)) {
            $this->accessScope->assertEducationUnitAccess($user, (string) $student->unit_id);
        }

        $unit = $student->educationUnit;
        $isBoarding = $unit
            ? (strtolower((string) ($unit->program_type ?? '')) === 'boarding' || Str::contains(strtoupper($unit->name . ' ' . $unit->code . ' ' . ($unit->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']))
            : false;
        $programType = $isBoarding ? 'boarding' : 'fullday';
        $resolver = app(CalendarOperationalResolverService::class);

        return DB::transaction(function () use ($user, $student, $data, $unit, $isBoarding, $programType, $resolver) {
            $academicYearId = AcademicYear::where('is_active', true)->value('id') ?? AcademicYear::latest('start_date')->value('id');
            $semesterId = Semester::where('academic_year_id', $academicYearId)->where('is_active', true)->value('id') ?? Semester::value('id');
            $supervisorId = MutabaahSupervisorAssignment::query()
                ->where('education_unit_id', $student->unit_id)
                ->value('id') ?? MutabaahSupervisorAssignment::value('id');

            $grouped = collect($data['cells'])->groupBy('activity_date');
            $updatedHeaders = 0;

            foreach ($grouped as $dateStr => $rows) {
                $dayCtx = $resolver->resolveForUnitAndDate($dateStr, $unit, $programType, $student);
                abort_if(
                    (bool) ($dayCtx['is_full_home'] ?? false),
                    422,
                    "Tanggal {$dateStr} adalah {$dayCtx['reason']} (hari libur / di rumah). Pengisian oleh guru/musyrif tidak diperkenankan."
                );
                $template = $this->resolveStudentTemplate($student, $dateStr);
                abort_unless($template, 422, 'Template aktif tidak ditemukan untuk unit/santri ini.');

                $header = MutabaahDailyHeader::firstOrCreate(
                    ['student_id' => $student->id, 'activity_date' => Carbon::parse($dateStr)->startOfDay(), 'template_id' => $template->id],
                    [
                        'supervisor_assignment_id' => $supervisorId,
                        'education_unit_id' => $student->unit_id,
                        'kelas_id' => $student->class_id,
                        'rombel_id' => $student->kelas_id,
                        'academic_year_id' => $academicYearId,
                        'semester_id' => $semesterId,
                        'status' => 'draft',
                        'total_items' => $template->items->where('is_active', true)->count(),
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]
                );

                $validItems = $template->items()->where('is_active', true)->get()->keyBy('id');
                foreach ($rows as $cell) {
                    $item = $validItems->get($cell['template_item_id']);
                    if (! $item) {
                        continue;
                    }
                    MutabaahDailyDetail::updateOrCreate(
                        ['daily_header_id' => $header->id, 'template_item_id' => $item->id],
                        [
                            'agenda_item_id' => $item->agenda_item_id,
                            'status_value' => $cell['status_value'],
                            'input_by' => $user->id,
                            'input_at' => now(),
                            'input_source' => 'teacher',
                            'verification_status' => 'verified',
                            'verified_by' => $user->id,
                            'verified_at' => now(),
                        ]
                    );
                }

                $this->assessment->recalculate($header);
                $header->touch();
                $freshHeader = $header->fresh();
                DB::afterCommit(fn () => $this->broadcastMutabaahActivity($freshHeader, $user));
                $updatedHeaders++;
            }

            return ['updated_headers' => $updatedHeaders];
        });
    }

    public function classSheet(User $user, string $unitId, string $kelasId, string $date): array
    {
        if (! $this->accessScope->hasGlobalScope($user)) {
            $this->accessScope->assertEducationUnitAccess($user, $unitId);
        }

        $unit = \App\Models\EducationUnit::findOrFail($unitId);
        $isBoarding = strtolower((string) ($unit->program_type ?? '')) === 'boarding'
            || Str::contains(strtoupper($unit->name . ' ' . $unit->code . ' ' . ($unit->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']);
        $programType = $isBoarding ? 'boarding' : 'fullday';

        $calendarContext = app(CalendarOperationalResolverService::class)->resolveForUnitAndDate(
            $date,
            $unit,
            $programType
        );
        $isFullHomeDay = (bool) ($calendarContext['is_full_home'] ?? false);

        $students = Student::query()
            ->where('is_active', true)
            ->where('unit_id', $unitId)
            ->byClass($kelasId)
            ->orderBy('full_name')
            ->limit(100)
            ->get(['id', 'full_name', 'nis', 'unit_id', 'kelas_id', 'class_id']);

        $anchorStudent = $students->first() ?? new Student(['unit_id' => $unitId, 'kelas_id' => $kelasId]);
        $template = $this->resolveStudentTemplate($anchorStudent, $date);

        $rules = DB::table('mutabaah_input_rules')
            ->where('program_type', $programType)
            ->where('is_active', true)
            ->get()
            ->keyBy('agenda_item_id');

        $items = $template
            ? $template->items->where('is_active', true)->sortBy('sort_order')->values()->map(function ($item, $idx) use ($rules, $programType, $isBoarding, $isFullHomeDay) {
                $rule = $rules->get($item->agenda_item_id);
                $isHome = $isFullHomeDay || ($programType === 'fullday' && ($rule?->input_source === 'parent' || $rule?->location === 'home'));

                return [
                    'no' => $item->sort_order ?: ($idx + 1),
                    'template_item_id' => $item->id,
                    'agenda_item_id' => $item->agenda_item_id,
                    'code' => $item->agendaItem?->code ?? "AGENDA-{$idx}",
                    'name' => $item->agendaItem?->name ?? '-',
                    'category' => $item->agendaItem?->category?->name ?? "Mutaba'ah Yaumiyyah",
                    'scope' => $isFullHomeDay ? 'home' : ($isBoarding ? 'dorm' : ($isHome ? 'home' : 'school')),
                ];
            })
            : collect();

        $cells = [];
        if ($students->isNotEmpty()) {
            $headers = MutabaahDailyHeader::query()
                ->with('details')
                ->whereIn('student_id', $students->pluck('id'))
                ->whereDate('activity_date', $date)
                ->get();

            foreach ($headers as $h) {
                foreach ($h->details as $det) {
                    $statusVal = $det->status_value?->value ?? $det->status_value;
                    if ($statusVal !== null) {
                        $cells["{$h->student_id}:{$det->template_item_id}"] = $statusVal;
                    }
                }
            }
        }

        return [
            'unit' => [
                'id' => $unit->id,
                'name' => $unit->name,
                'is_boarding' => $isBoarding,
                'program_type' => $programType,
            ],
            'activity_date' => $date,
            'calendar_context' => $calendarContext,
            'template' => $template ? [
                'id' => $template->id,
                'name' => $template->name,
                'items' => $items,
            ] : null,
            'students' => $students->map(fn ($s) => [
                'id' => $s->id,
                'full_name' => $s->full_name,
                'nis' => $s->nis ?: '-',
            ])->values(),
            'cells' => $cells,
        ];
    }

    public function saveClassSheet(User $user, array $data): array
    {
        abort_if($user->hasRole('Kepala Sekolah'), 403, 'Akses Kepala Sekolah hanya untuk monitoring dan rekapitulasi data.');

        $unitId = $data['education_unit_id'];
        if (! $this->accessScope->hasGlobalScope($user)) {
            $this->accessScope->assertEducationUnitAccess($user, $unitId);
        }

        $unit = \App\Models\EducationUnit::findOrFail($unitId);
        $isBoarding = strtolower((string) ($unit->program_type ?? '')) === 'boarding'
            || Str::contains(strtoupper($unit->name . ' ' . $unit->code . ' ' . ($unit->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']);
        $programType = $isBoarding ? 'boarding' : 'fullday';
        $dateStr = Carbon::parse($data['activity_date'])->toDateString();

        $dayCtx = app(CalendarOperationalResolverService::class)->resolveForUnitAndDate($dateStr, $unit, $programType);
        abort_if(
            (bool) ($dayCtx['is_full_home'] ?? false),
            422,
            "Tanggal {$dateStr} adalah {$dayCtx['reason']} (hari libur / di rumah). Pengisian oleh guru/musyrif tidak diperkenankan."
        );

        return DB::transaction(function () use ($user, $data, $unitId, $dateStr) {
            $academicYearId = AcademicYear::where('is_active', true)->value('id') ?? AcademicYear::latest('start_date')->value('id');
            $semesterId = Semester::where('academic_year_id', $academicYearId)->where('is_active', true)->value('id') ?? Semester::value('id');
            $supervisorId = MutabaahSupervisorAssignment::query()
                ->where('education_unit_id', $unitId)
                ->value('id') ?? MutabaahSupervisorAssignment::value('id');

            $grouped = collect($data['entries'])->groupBy('student_id');
            $studentIds = $grouped->keys()->all();
            $studentsMap = Student::whereIn('id', $studentIds)->get()->keyBy('id');
            $updatedHeaders = 0;

            foreach ($grouped as $studentId => $rows) {
                $student = $studentsMap->get($studentId);
                if (! $student) {
                    continue;
                }
                $template = $this->resolveStudentTemplate($student, $dateStr);
                abort_unless($template, 422, 'Template aktif tidak ditemukan untuk unit/santri ini.');

                $header = MutabaahDailyHeader::firstOrCreate(
                    ['student_id' => $student->id, 'activity_date' => Carbon::parse($dateStr)->startOfDay(), 'template_id' => $template->id],
                    [
                        'supervisor_assignment_id' => $supervisorId,
                        'education_unit_id' => $student->unit_id,
                        'kelas_id' => $student->class_id,
                        'rombel_id' => $student->kelas_id,
                        'academic_year_id' => $academicYearId,
                        'semester_id' => $semesterId,
                        'status' => 'draft',
                        'total_items' => $template->items->where('is_active', true)->count(),
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]
                );

                $validItems = $template->items()->where('is_active', true)->get()->keyBy('id');
                foreach ($rows as $cell) {
                    $item = $validItems->get($cell['template_item_id']);
                    if (! $item) {
                        continue;
                    }
                    MutabaahDailyDetail::updateOrCreate(
                        ['daily_header_id' => $header->id, 'template_item_id' => $item->id],
                        [
                            'agenda_item_id' => $item->agenda_item_id,
                            'status_value' => $cell['status_value'],
                            'input_by' => $user->id,
                            'input_at' => now(),
                            'input_source' => 'teacher',
                            'verification_status' => 'verified',
                            'verified_by' => $user->id,
                            'verified_at' => now(),
                        ]
                    );
                }

                $this->assessment->recalculate($header);
                $header->touch();
                $freshHeader = $header->fresh();
                DB::afterCommit(fn () => $this->broadcastMutabaahActivity($freshHeader, $user));
                $updatedHeaders++;
            }

            return ['updated_headers' => $updatedHeaders];
        });
    }

    public function quickAddAgenda(User $user, array $data): array
    {
        abort_if($user->hasRole('Kepala Sekolah'), 403, 'Akses Kepala Sekolah hanya untuk monitoring.');

        $unitId = $data['unit_id'] ?? null;
        $student = ! empty($data['student_id']) ? Student::with('educationUnit')->find($data['student_id']) : null;
        if (! $unitId && $student) {
            $unitId = $student->unit_id;
        }
        $unit = $unitId ? \App\Models\EducationUnit::find($unitId) : $student?->educationUnit;

        $isBoarding = false;
        if ($unit) {
            $prog = strtolower((string) ($unit->program_type ?? ''));
            $isBoarding = $prog === 'boarding'
                || Str::contains(strtoupper(($unit->name ?? '') . ' ' . ($unit->code ?? '') . ' ' . ($unit->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']);
        }

        $programType = $isBoarding ? 'boarding' : 'fullday';
        $scope = $isBoarding ? 'boarding' : (($data['scope'] ?? 'school') === 'home' ? 'home' : 'school');

        return DB::transaction(function () use ($user, $data, $student, $unit, $isBoarding, $programType, $scope) {
            $baseCode = Str::upper(Str::slug($data['name'], '-'));
            $code = ! empty($data['code']) ? Str::upper(trim($data['code'])) : ($baseCode ?: 'AGENDA-' . Str::upper(Str::random(5)));
            if (\App\Models\MutabaahAgendaItem::where('code', $code)->exists()) {
                $code .= '-' . rand(10, 99);
            }

            $maxOrder = (int) \App\Models\MutabaahAgendaItem::max('sort_order');
            $agenda = \App\Models\MutabaahAgendaItem::create([
                'category_id' => $data['category_id'],
                'code' => $code,
                'name' => trim($data['name']),
                'input_type' => 'status',
                'weight' => 5,
                'sort_order' => $maxOrder + 1,
                'is_active' => true,
            ]);

            DB::table('mutabaah_input_rules')->updateOrInsert(
                ['program_type' => $programType, 'agenda_item_id' => $agenda->id],
                [
                    'id' => (string) Str::uuid(),
                    'input_source' => $isBoarding ? 'musyrif' : ($scope === 'home' ? 'parent' : 'teacher'),
                    'location' => $isBoarding ? 'boarding' : $scope,
                    'requires_verification' => $scope === 'home',
                    'is_active' => true,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $template = $student
                ? $this->resolveStudentTemplate($student, now()->toDateString())
                : ($unit ? MutabaahTemplate::where('education_unit_id', $unit->id)->where('is_active', true)->first() : null);

            $templateItem = null;
            if ($template) {
                $maxTplOrder = (int) $template->items()->max('sort_order');
                $templateItem = \App\Models\MutabaahTemplateItem::firstOrCreate(
                    ['template_id' => $template->id, 'agenda_item_id' => $agenda->id],
                    [
                        'weight' => 5,
                        'sort_order' => $maxTplOrder + 1,
                        'is_required' => true,
                        'is_active' => true,
                    ]
                );
            }

            \Illuminate\Support\Facades\Cache::forget('mutabaah_options_all');
            if ($unit) {
                \Illuminate\Support\Facades\Cache::forget('mutabaah_options_' . $unit->id);
            }
            \Illuminate\Support\Facades\Cache::forget("mutabaah_input_rules_{$programType}");

            return [
                'agenda' => $agenda->load('category:id,code,name'),
                'template_item_id' => $templateItem?->id,
                'program_type' => $programType,
                'scope' => $scope,
            ];
        });
    }

    private function header(Student $student, MutabaahSupervisorAssignment $assignment, MutabaahTemplate $template, string $date, string $userId): MutabaahDailyHeader
    {
        return MutabaahDailyHeader::firstOrCreate(
            ['student_id' => $student->id, 'activity_date' => Carbon::parse($date)->startOfDay(), 'template_id' => $template->id],
            ['supervisor_assignment_id' => $assignment->id, 'education_unit_id' => $assignment->education_unit_id,
                'kelas_id' => $assignment->kelas_id, 'rombel_id' => $assignment->rombel_id,
                'academic_year_id' => $assignment->academic_year_id, 'semester_id' => $assignment->semester_id,
                'status' => 'draft', 'total_items' => $template->items->where('is_active', true)->count(),
                'created_by' => $userId, 'updated_by' => $userId]
        );
    }

    private function assignmentData($item, ?User $user = null): array
    {
        $isPrincipal = $user && $user->hasRole('Kepala Sekolah');

        return ['id' => $item->id, 'type' => $item->supervisor_type->value, 'unit_id' => $item->education_unit_id,
            'unit_name' => $item->educationUnit?->name, 'kelas_id' => $item->kelas_id, 'kelas_name' => $item->kelas?->name,
            'rombel_id' => $item->rombel_id, 'rombel_name' => $item->rombel?->nama_kelas,
            'dormitory_id' => $item->dormitory_id, 'room_id' => $item->room_id, 'mentoring_group' => $item->mentoring_group,
            'can_input' => $isPrincipal ? false : (bool) $item->can_input,
            'can_finalize' => $isPrincipal ? false : (bool) $item->can_finalize];
    }

    public function verifyHomeItems(User $user, array $data): int
    {
        abort_if($user->hasRole('Kepala Sekolah'), 403, 'Akses Kepala Sekolah hanya untuk monitoring dan rekapitulasi data.');

        return DB::transaction(function () use ($user, $data) {
            $assignment = $this->ownedAssignment($user, $data['supervisor_assignment_id'], $data['activity_date']);
            $headers = MutabaahDailyHeader::query()
                ->where(function ($q) use ($assignment) {
                    $q->where('supervisor_assignment_id', $assignment->id)
                      ->orWhere('education_unit_id', $assignment->education_unit_id);
                })
                ->whereDate('activity_date', $data['activity_date'])
                ->when(! empty($data['student_ids']), fn ($q) => $q->whereIn('student_id', $data['student_ids']))
                ->pluck('id');

            return MutabaahDailyDetail::query()
                ->whereIn('daily_header_id', $headers)
                ->where('input_source', 'parent')
                ->where('verification_status', 'pending')
                ->update([
                    'verification_status' => 'verified',
                    'verified_by' => $user->id,
                    'verified_at' => now(),
                ]);
        });
    }

    private function templateData(MutabaahTemplate $template, ?MutabaahSupervisorAssignment $assignment = null): array
    {
        $unit = $assignment?->educationUnit;
        $isBoarding = false;
        if ($unit) {
            $isBoarding = Str::contains(strtoupper($unit->name . ' ' . $unit->code . ' ' . ($unit->level ?? '')), ['PONPES', 'MAHAD', 'PESANTREN']);
        }
        $programType = $isBoarding ? 'boarding' : 'fullday';

        $rules = DB::table('mutabaah_input_rules')
            ->where('program_type', $programType)
            ->where('is_active', true)
            ->get()
            ->keyBy('agenda_item_id');

        return [
            'id' => $template->id,
            'name' => $template->name,
            'program_type' => $programType,
            'items' => $template->items->where('is_active', true)->values()->map(function ($item) use ($rules, $programType, $isBoarding) {
                $rule = $rules->get($item->agenda_item_id);
                $isHome = $programType === 'fullday' && ($rule?->input_source === 'parent' || $rule?->location === 'home');

                return [
                    'id' => $item->id,
                    'agenda_item_id' => $item->agenda_item_id,
                    'name' => $item->agendaItem?->name,
                    'category' => $item->agendaItem?->category?->name ?? 'Mutabaah Yaumiyyah',
                    'category_code' => $item->agendaItem?->category?->code ?? null,
                    'category_id' => $item->agendaItem?->category?->id ?? null,
                    'input_type' => $item->agendaItem?->input_type?->value,
                    'weight' => $item->weight,
                    'required' => $item->is_required,
                    'scope' => $isBoarding ? 'boarding' : ($isHome ? 'home' : 'school'),
                    'responsible_role' => $isBoarding ? 'musyrif' : ($isHome ? 'parent' : 'teacher'),
                    'requires_verification' => (bool) ($rule?->requires_verification ?? false),
                    'is_parent_item' => $isHome,
                ];
            }),
        ];
    }

    /**
     * Broadcast realtime Mutabaah Harian activity to the parent portal timeline.
     */
    private function broadcastMutabaahActivity(?MutabaahDailyHeader $header, ?User $actor = null): void
    {
        if (! $header || ! $header->student_id) {
            return;
        }

        try {
            $nowWib = Carbon::now('Asia/Jakarta');
            $activityDate = $header->activity_date
                ? Carbon::parse($header->activity_date)->toDateString()
                : null;
            if ($activityDate !== $nowWib->toDateString()) {
                return;
            }

            $hasFilled = (int) $header->good_count > 0
                || (int) $header->less_count > 0
                || (int) $header->not_done_count > 0
                || (int) $header->na_count > 0
                || $header->score !== null;

            if (! $hasFilled) {
                return;
            }

            $mutabaahItems = DB::table('mutabaah_daily_details as d')
                ->join('mutabaah_agenda_items as a', 'a.id', '=', 'd.agenda_item_id')
                ->leftJoin('mutabaah_categories as c', 'c.id', '=', 'a.category_id')
                ->where('d.daily_header_id', $header->id)
                ->select(
                    'a.name',
                    'a.code',
                    'c.name as category_name',
                    'd.status_value',
                    'd.numeric_value',
                    'd.text_value',
                    'd.notes'
                )
                ->orderBy('c.id')
                ->orderBy('a.id')
                ->get()
                ->map(fn ($it) => [
                    'name' => $it->name,
                    'code' => $it->code,
                    'category_name' => $it->category_name,
                    'status_value' => $it->status_value,
                    'numeric_value' => $it->numeric_value,
                    'text_value' => $it->text_value,
                    'notes' => $it->notes,
                ])
                ->values()
                ->all();

            $doneNames = collect($mutabaahItems)
                ->filter(fn ($it) => strtolower((string) ($it['status_value'] ?? '')) === 'good')
                ->pluck('name')
                ->filter()
                ->values();

            if ($doneNames->isNotEmpty()) {
                $previewNames = $doneNames->take(3)->implode(', ');
                $extraCount = $doneNames->count() - 3;
                $subtitle = $extraCount > 0
                    ? "{$previewNames} (+{$extraCount} agenda lainnya)"
                    : $previewNames;
            } else {
                $subtitle = (int) $header->good_count . ' kegiatan terlaksana';
            }

            app(RealtimeBroadcastService::class)->broadcastStudentActivity((string) $header->student_id, [
                'id' => 'mutabaah-' . $header->id,
                'student_id' => (string) $header->student_id,
                'raw_time' => $nowWib->format('Y-m-d H:i:s'),
                'type' => 'mutabaah',
                'title' => 'Mengisi mutabaah harian',
                'subtitle' => $subtitle,
                'items' => $mutabaahItems,
                'date_label' => 'Hari ini',
                'time_label' => $nowWib->format('H:i'),
                'is_past' => false,
                'badge_label' => 'Selesai',
                'badge_type' => 'green',
                'icon' => 'calendar-check',
                'icon_bg' => '#EFF6FF',
                'icon_color' => '#3B82F6',
                'screen' => 'Mutabaah',
                'verifier_role' => 'Guru / Musyrif',
                'verifier_name' => $actor?->name,
            ]);
        } catch (\Throwable $e) {
            // Never fail Mutabaah persistence when realtime broadcast is unavailable
        }
    }
}
