<?php

namespace App\Repositories\Eloquent;

use App\Models\MutabaahAgendaItem;
use App\Models\MutabaahCategory;
use App\Models\MutabaahSupervisorAssignment;
use App\Models\MutabaahTemplate;
use App\Models\MutabaahTemplateAssignment;
use App\Models\User;
use App\Repositories\Contracts\MutabaahRepositoryInterface;
use App\Services\MutabaahDataScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

class MutabaahRepository implements MutabaahRepositoryInterface
{
    public function __construct(private readonly MutabaahDataScope $dataScope) {}

    private const MODELS = [
        'categories' => MutabaahCategory::class, 'agendas' => MutabaahAgendaItem::class,
        'templates' => MutabaahTemplate::class, 'template-assignments' => MutabaahTemplateAssignment::class,
        'supervisor-assignments' => MutabaahSupervisorAssignment::class,
    ];

    private const RELATIONS = [
        'categories' => ['agendaItems'], 'agendas' => ['category'],
        'templates' => ['educationUnit', 'semester', 'academicYear', 'items.agendaItem'],
        'template-assignments' => ['template', 'educationUnit', 'kelas', 'rombel', 'student', 'academicYear', 'semester'],
        'supervisor-assignments' => ['employee', 'template', 'educationUnit', 'kelas', 'rombel', 'academicYear', 'semester'],
    ];

    private function model(string $resource): string
    {
        abort_unless(isset(self::MODELS[$resource]), 404);

        return self::MODELS[$resource];
    }

    public function paginate(string $resource, array $filters): LengthAwarePaginator
    {
        $model = $this->model($resource);
        $query = $model::query()->with(self::RELATIONS[$resource]);
        if (($filters['_user'] ?? null) instanceof User) {
            $this->dataScope->applyEnterprise($query, $resource, $filters['_user']);
        }
        if (! empty($filters['with_trashed'])) {
            $query->withTrashed();
        }
        if ($search = ($filters['search'] ?? null)) {
            $query->where(function ($q) use ($resource, $search) {
                if (in_array($resource, ['categories', 'agendas', 'templates'])) {
                    $q->where('name', 'ilike', "%{$search}%")->orWhere('code', 'ilike', "%{$search}%");
                } elseif ($resource === 'template-assignments') {
                    $q->where('education_level', 'ilike', "%{$search}%")->orWhereHas('template', fn ($x) => $x->where('name', 'ilike', "%{$search}%"));
                } else {
                    $q->where('mentoring_group', 'ilike', "%{$search}%")->orWhereHas('employee', fn ($x) => $x->where('nama_lengkap', 'ilike', "%{$search}%"));
                }
            });
        }
        if (($filters['status'] ?? '') !== '') {
            if (in_array($resource, ['categories', 'agendas'])) {
                $query->where('is_active', in_array($filters['status'], [1, '1', true, 'active'], true));
            } else {
                $query->where('status', $filters['status']);
            }
        }
        foreach (['education_unit_id', 'education_level', 'academic_year_id', 'semester_id', 'kelas_id', 'rombel_id', 'supervisor_type'] as $field) {
            if (($filters[$field] ?? '') !== '' && in_array($field, $model::query()->getModel()->getFillable(), true)) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($resource === 'agendas' && ! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        $programType = $filters['program_type'] ?? null;
        $unitFilterId = $filters['education_unit_id'] ?? null;
        if ($resource === 'agendas') {
            if (in_array($programType, ['fullday', 'boarding'], true)) {
                $query->whereExists(function ($sub) use ($programType) {
                    $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('mutabaah_input_rules')
                        ->whereColumn('mutabaah_input_rules.agenda_item_id', 'mutabaah_agenda_items.id')
                        ->where('mutabaah_input_rules.is_active', true)
                        ->where('mutabaah_input_rules.program_type', $programType);
                });
            }
            if (! empty($unitFilterId)) {
                $unitProgram = \App\Models\EducationUnit::where('id', $unitFilterId)->value('program_type');
                $query->whereExists(function ($sub) use ($unitFilterId, $unitProgram) {
                    $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('mutabaah_input_rules')
                        ->whereColumn('mutabaah_input_rules.agenda_item_id', 'mutabaah_agenda_items.id')
                        ->where('mutabaah_input_rules.is_active', true);
                    if ($unitProgram) {
                        $sub->where('mutabaah_input_rules.program_type', $unitProgram);
                    }
                    $sub->whereRaw(
                        "(mutabaah_input_rules.metadata IS NULL OR COALESCE(jsonb_array_length((mutabaah_input_rules.metadata::jsonb)->'education_unit_ids'), 0) = 0 OR ((mutabaah_input_rules.metadata::jsonb)->'education_unit_ids') @> ?::jsonb)",
                        [json_encode([$unitFilterId])]
                    );
                });
            }
        } elseif (in_array($programType, ['fullday', 'boarding'], true) && empty($unitFilterId) && in_array($resource, ['templates', 'template-assignments', 'supervisor-assignments'], true)) {
            $query->whereHas('educationUnit', fn ($q) => $q->where('program_type', $programType));
        }
        if ($filters['date_from'] ?? null) {
            $query->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $filters['date_from']));
        }
        if ($filters['date_to'] ?? null) {
            $query->whereDate('start_date', '<=', $filters['date_to']);
        }
        $allowedSort = match ($resource) {
            'categories' => ['name', 'code', 'sort_order', 'is_active', 'created_at'],
            'agendas' => ['name', 'code', 'sort_order', 'input_type', 'weight', 'is_active', 'activity_scope', 'created_at'],
            'templates' => ['name', 'code', 'start_date', 'period', 'status', 'education_unit.name', 'academic_year.name', 'created_at'],
            'template-assignments' => ['start_date', 'period', 'priority', 'status', 'template.name', 'education_unit.name', 'created_at'],
            default => ['start_date', 'period', 'status', 'supervisor_type', 'employee.nama_lengkap', 'education_unit.name', 'template.name', 'created_at'],
        };
        $sort = in_array($filters['sort'] ?? '', $allowedSort, true) ? $filters['sort'] : 'created_at';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $table = $model::query()->getModel()->getTable();
        match ($sort) {
            'period' => $query->orderBy("{$table}.start_date", $direction),
            'activity_scope' => $query->orderBy(
                \Illuminate\Support\Facades\DB::table('mutabaah_input_rules')
                    ->select('location')
                    ->whereColumn('mutabaah_input_rules.agenda_item_id', "{$table}.id")
                    ->where('mutabaah_input_rules.is_active', true)
                    ->limit(1),
                $direction
            ),
            'education_unit.name' => $query->orderBy(
                \Illuminate\Support\Facades\DB::table('education_units')
                    ->select('name')
                    ->whereColumn('education_units.id', "{$table}.education_unit_id")
                    ->limit(1),
                $direction
            ),
            'academic_year.name' => $query->orderBy(
                \Illuminate\Support\Facades\DB::table('academic_years')
                    ->select('name')
                    ->whereColumn('academic_years.id', "{$table}.academic_year_id")
                    ->limit(1),
                $direction
            ),
            'template.name' => $query->orderBy(
                \Illuminate\Support\Facades\DB::table('mutabaah_templates')
                    ->select('name')
                    ->whereColumn('mutabaah_templates.id', "{$table}.template_id")
                    ->limit(1),
                $direction
            ),
            'employee.nama_lengkap' => $query->orderBy(
                \Illuminate\Support\Facades\DB::table('employees')
                    ->select('nama_lengkap')
                    ->whereColumn('employees.id', "{$table}.employee_id")
                    ->limit(1),
                $direction
            ),
            default => $query->orderBy("{$table}.{$sort}", $direction),
        };

        $paginator = $query->paginate(min((int) ($filters['per_page'] ?? 15), 100));

        if ($resource === 'agendas' && $paginator->count() > 0) {
            $this->attachAgendaRuleMetadata($paginator->getCollection());
        }

        return $paginator;
    }

    public function find(string $resource, string $id, bool $withTrashed = false): Model
    {
        $model = $this->model($resource);
        $query = $model::with(self::RELATIONS[$resource]);
        if ($withTrashed) {
            $query->withTrashed();
        }

        $record = $query->findOrFail($id);
        if ($resource === 'agendas') {
            $this->attachAgendaRuleMetadata(collect([$record]));
        }

        return $record;
    }

    private function attachAgendaRuleMetadata(\Illuminate\Support\Collection $rows): void
    {
        $ids = $rows->pluck('id')->all();
        if (empty($ids)) {
            return;
        }

        $rules = \Illuminate\Support\Facades\DB::table('mutabaah_input_rules')
            ->whereIn('agenda_item_id', $ids)
            ->where('is_active', true)
            ->get()
            ->keyBy('agenda_item_id');

        $allUnitIds = [];
        $parsedMeta = [];
        foreach ($rules as $agendaId => $rule) {
            $meta = is_string($rule->metadata) ? json_decode($rule->metadata, true) : (array) ($rule->metadata ?? []);
            $unitIds = array_values(array_unique(array_filter((array) ($meta['education_unit_ids'] ?? []))));
            $parsedMeta[$agendaId] = $unitIds;
            foreach ($unitIds as $uid) {
                $allUnitIds[$uid] = true;
            }
        }

        $unitsMap = ! empty($allUnitIds)
            ? \App\Models\EducationUnit::whereIn('id', array_keys($allUnitIds))
                ->get(['id', 'name', 'code', 'program_type'])
                ->keyBy('id')
            : collect();

        $rows->transform(function ($row) use ($rules, $parsedMeta, $unitsMap) {
            $rule = $rules->get($row->id);
            $scope = 'school';
            if ($rule) {
                if ($rule->program_type === 'boarding' || $rule->location === 'boarding') {
                    $scope = 'boarding';
                } elseif ($rule->location === 'home' || $rule->input_source === 'parent') {
                    $scope = 'home';
                }
            }
            $unitIds = $parsedMeta[$row->id] ?? [];
            $unitObjects = collect($unitIds)
                ->map(fn ($uid) => $unitsMap->get($uid))
                ->filter()
                ->values()
                ->all();

            $row->setAttribute('activity_scope', $scope);
            $row->setAttribute('education_unit_ids', $unitIds);
            $row->setAttribute('education_units', $unitObjects);
            $row->syncOriginalAttribute('activity_scope');
            $row->syncOriginalAttribute('education_unit_ids');
            $row->syncOriginalAttribute('education_units');
            return $row;
        });
    }

    public function create(string $resource, array $data): Model
    {
        $model = $this->model($resource);

        return $model::create($data);
    }

    public function update(string $resource, string $id, array $data): Model
    {
        $modelClass = $this->model($resource);
        $model = $modelClass::query()->findOrFail($id);
        $model->update($data);

        return $model->fresh(self::RELATIONS[$resource]);
    }

    public function delete(string $resource, string $id): void
    {
        $this->find($resource, $id)->delete();
    }

    public function restore(string $resource, string $id): Model
    {
        $model = $this->find($resource, $id, true);
        $model->restore();

        return $model->fresh(self::RELATIONS[$resource]);
    }

    public function forceDelete(string $resource, string $id): void
    {
        $this->find($resource, $id, true)->forceDelete();
    }
}
