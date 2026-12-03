<?php

namespace App\Policies;

use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use App\Models\User;
use App\Services\AccessScopeService;
use Illuminate\Database\Eloquent\Model;

class CentralCalendarPolicy
{
    public function __construct(
        protected AccessScopeService $scope
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->hasAnyPermission($user, [
            'academic.calendar.view',
            'academic.calendar.manage',
            'academic.calendar.approve',
            'academic.view',
            'academic.manage',
            'pembelajaran.kalender_pendidikan',
            'sistem.master_data',
            'foundation.dashboard.view',
            'portal.view',
        ]);
    }

    public function view(User $user, Model $model): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($this->scope->hasGlobalScope($user)) {
            return true;
        }

        if ($model instanceof AcademicCalendarEvent && $this->isParentOrStudent($user)) {
            if ($model->approval_status !== 'approved' || ! $this->isPublicStudentParentAudience($model->audience)) {
                return false;
            }
        }

        if ($model->scope === 'foundation') {
            return $model->approval_status === 'approved';
        }

        return in_array((string) $model->education_unit_id, $this->scope->getAccessibleUnitIds($user), true);
    }

    public function isParentOrStudent(User $user): bool
    {
        if ($this->scope->hasGlobalScope($user)) {
            return false;
        }

        // Jika memiliki permission staf/internal kalender, bukan parent/student murni
        if ($this->hasAnyPermission($user, [
            'academic.calendar.view',
            'academic.calendar.manage',
            'academic.calendar.approve',
            'academic.view',
            'academic.manage',
            'pembelajaran.kalender_pendidikan',
            'sistem.master_data',
            'foundation.dashboard.view',
        ])) {
            return false;
        }

        return true;
    }

    public function isPublicStudentParentAudience(?string $audience): bool
    {
        if ($audience === null || trim($audience) === '') {
            return true;
        }

        return in_array(trim($audience), ['Semua Civitas', 'Siswa & Orang Tua'], true);
    }

    public function createPeriod(User $user, string $scope, ?string $educationUnitId): bool
    {
        // Hanya user dengan permission manajemen kalender/akademik/master (bukan Guru/TU biasa)
        if (! $this->hasAnyPermission($user, ['academic.calendar.manage', 'academic.manage', 'sistem.master_data'])) {
            return false;
        }

        if ($scope === 'foundation') {
            return $this->scope->hasGlobalScope($user);
        }

        if ($this->scope->hasGlobalScope($user)) {
            return true;
        }

        return $educationUnitId !== null
            && in_array($educationUnitId, $this->scope->getAccessibleUnitIds($user), true)
            && $this->canProposeUnitOverride($user);
    }

    public function createEvent(User $user, string $scope, ?string $educationUnitId, bool $isRuleChange): bool
    {
        $allowedPermissions = $isRuleChange
            ? ['academic.calendar.manage', 'academic.manage', 'sistem.master_data']
            : ['academic.calendar.manage', 'academic.manage', 'sistem.master_data', 'pembelajaran.kalender_pendidikan'];

        if (! $this->hasAnyPermission($user, $allowedPermissions)) {
            return false;
        }

        if ($scope === 'foundation') {
            return $this->scope->hasGlobalScope($user);
        }

        if ($this->scope->hasGlobalScope($user)) {
            return true;
        }

        if ($educationUnitId === null || ! in_array($educationUnitId, $this->scope->getAccessibleUnitIds($user), true)) {
            return false;
        }

        return $isRuleChange ? $this->canProposeUnitOverride($user, $educationUnitId) : true;
    }

    public function update(User $user, Model $model): bool
    {
        if ($model instanceof AcademicCalendarPeriod) {
            return $this->createPeriod($user, (string) $model->scope, $model->education_unit_id ? (string) $model->education_unit_id : null);
        }

        if ($model instanceof AcademicCalendarEvent) {
            $isRule = $this->eventModifiesOperationalRules($model);

            return $this->createEvent($user, (string) $model->scope, $model->education_unit_id ? (string) $model->education_unit_id : null, $isRule);
        }

        return false;
    }

    public function submit(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    /**
     * Dual Guard + Anti-Self-Approval:
     * 1. Wajib memiliki permission `academic.calendar.approve`
     * 2. Wajib memiliki kewenangan scope global (`hasGlobalScope`)
     * 3. Pengaju tidak boleh menyetujui pengajuannya sendiri
     */
    public function approve(User $user, Model $model): bool
    {
        if (! $this->hasAnyPermission($user, ['academic.calendar.approve'])) {
            return false;
        }

        if (! $this->scope->hasGlobalScope($user)) {
            return false;
        }

        if ((string) $model->created_by === (string) $user->id) {
            return false;
        }

        $submittedBy = data_get($model->metadata, 'submitted_by');
        if ($submittedBy && (string) $submittedBy === (string) $user->id) {
            return false;
        }

        return true;
    }

    public function archive(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    public function viewAuditLogs(User $user): bool
    {
        return $this->hasAnyPermission($user, [
            'academic.calendar.view',
            'academic.calendar.manage',
            'academic.calendar.approve',
            'academic.manage',
            'sistem.master_data',
            'audit.view',
        ]);
    }

    private function canProposeUnitOverride(User $user, ?string $educationUnitId = null): bool
    {
        if ($this->scope->isAboveTu($user) || $this->hasAnyPermission($user, ['academic.calendar.manage'])) {
            return true;
        }

        // Khusus unit Boarding: Musyrif / TU Ponpes boleh mengusulkan perpulangan/libur unit Ponpesnya sendiri
        if ($educationUnitId !== null) {
            $isBoardingUnit = \App\Models\EducationUnit::query()
                ->whereKey($educationUnitId)
                ->where('program_type', 'boarding')
                ->exists();
            if ($isBoardingUnit && $this->scope->hasAnyRole($user, [
                'Musyrif', 'musyrif', 'Musyrifah', 'musyrifah', 'Musyrif / Musyrifah',
                'Tata Usaha', 'TU', 'tu', 'tata_usaha',
            ])) {
                return true;
            }
        }

        return false;
    }

    private function eventModifiesOperationalRules(AcademicCalendarEvent $event): bool
    {
        return $event->parent_event_id !== null
            || in_array($event->event_kind, ['national_holiday', 'semester_holiday'], true)
            || $event->is_instructional_day !== null
            || $event->is_school_operational_day !== null
            || $event->is_boarding_operational_day !== null
            || $event->is_effective_day !== null;
    }

    private function hasAnyPermission(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            try {
                if ($user->checkPermissionTo($permission)) {
                    return true;
                }
            } catch (\Throwable) {
                // Abaikan jika permission belum di-seed
            }
        }

        return false;
    }
}

