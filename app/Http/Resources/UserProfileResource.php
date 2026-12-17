<?php

namespace App\Http\Resources;

use App\Services\Auth\PortalResolver;
use App\Services\NavigationService;
use App\Support\RolePolicyDefaults;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $employee = \App\Models\Employee::with('unit')->where('user_id', $this->id)->first();
        $student = \App\Models\Student::with('educationUnit')->where('user_id', $this->id)->first();
        $parent = \App\Models\ParentModel::where('user_id', $this->id)->first();
        $unit = $employee?->unit ?? $student?->educationUnit;
        $unitId = $unit?->id ?? $employee?->unit_id ?? $student?->unit_id ?? data_get($this->metadata, 'education_unit_id') ?? data_get($this->metadata, 'unit_id');
        if (! $unit && $unitId) {
            $unit = \App\Models\EducationUnit::find($unitId);
        }
        $portal = app(PortalResolver::class)->resolve($this->resource);
        $accessPolicy = RolePolicyDefaults::resolveUserPolicy($this->resource);
        $accessiblePaths = app(NavigationService::class)->getAccessiblePathsForUser($this->resource, 'web');

        $metaAvatar = data_get($this->metadata, 'avatar');
        $metaAvatarUrl = $metaAvatar
            ? (str_starts_with((string) $metaAvatar, 'http') || str_starts_with((string) $metaAvatar, 'data:')
                ? (string) $metaAvatar
                : asset('storage/' . ltrim((string) $metaAvatar, '/')))
            : null;
        $photoUrl = $this->photo_url ?? $employee?->photo_url ?? $student?->photo_url ?? $parent?->photo_url ?? $metaAvatarUrl;
        $avatarUrl = $this->avatar_url ?? $photoUrl;

        $resolvedGender = $employee?->jenis_kelamin
            ?? $student?->gender
            ?? data_get($this->metadata, 'jenis_kelamin')
            ?? data_get($this->metadata, 'gender');

        $employeePayload = $employee ? [
            'id' => $employee->id,
            'nama_lengkap' => $employee->nama_lengkap,
            'jenis_kelamin' => $employee->jenis_kelamin,
            'foto' => $employee->foto,
            'photo_url' => $employee->photo_url,
            'avatar_url' => $employee->avatar_url,
        ] : null;

        $studentPayload = $student ? [
            'id' => $student->id,
            'gender' => $student->gender,
        ] : null;

        $userData = [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'jenis_kelamin' => $resolvedGender,
            'gender' => $resolvedGender,
            'photo_url' => $photoUrl,
            'avatar_url' => $avatarUrl,
            'is_active' => $this->is_active,
            'unit_name' => $unit?->name,
            'unit_code' => $unit?->code,
            'employee' => $employeePayload,
            'student' => $studentPayload,
            'metadata' => $this->metadata,
        ];

        $roles = $this->getRoleNames();
        if ($roles->isEmpty()) {
            if ($this->is_superadmin || str_starts_with($this->email, 'superadmin@')) {
                $roles = collect(['Super Admin', 'Admin']);
            } elseif (! empty($this->role)) {
                $roles = collect([$this->role]);
            }
        }

        $permissions = $this->getAllPermissions()->pluck('name')->values();
        if ($permissions->isEmpty() && ($this->is_superadmin || $roles->contains('Super Admin'))) {
            $permissions = collect(['*']);
        }

        $unitPayload = null;
        if ($unit) {
            $unitMeta = is_array($unit->metadata) ? $unit->metadata : [];
            $cleanStr = static function (mixed $val): ?string {
                if ($val === null) {
                    return null;
                }
                $trimmed = trim((string) $val);

                return $trimmed === '' ? null : $trimmed;
            };
            $resolvedLogoUrl = $unit->logo_url
                ?? $cleanStr($unitMeta['logo_url'] ?? $unitMeta['logo'] ?? null)
                ?? (! empty($unitMeta['logo_path']) ? '/storage/' . ltrim((string) $unitMeta['logo_path'], '/') : null);

            $unitPayload = [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'level' => $unit->level,
                'logo_url' => $resolvedLogoUrl,
                'latitude' => $unit->latitude !== null ? (float) $unit->latitude : null,
                'longitude' => $unit->longitude !== null ? (float) $unit->longitude : null,
                'radius_meter' => $unit->radius_meter !== null ? (int) $unit->radius_meter : 30,
                'address' => $cleanStr($unitMeta['address'] ?? null),
                'phone' => $cleanStr($unitMeta['phone'] ?? null),
                'npsn' => $cleanStr($unitMeta['npsn'] ?? null),
                'sk_pendirian' => $cleanStr($unitMeta['sk_pendirian'] ?? null),
                'motto' => $cleanStr($unitMeta['motto'] ?? $unitMeta['slogan'] ?? null),
                'program_type' => $cleanStr($unit->program_type ?? null),
            ];
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'jenis_kelamin' => $resolvedGender,
            'gender' => $resolvedGender,
            'photo_url' => $photoUrl,
            'avatar_url' => $avatarUrl,
            'employee' => $employeePayload,
            'student' => $studentPayload,
            'metadata' => $this->metadata,
            'is_active' => $this->is_active,
            'unit' => $unitPayload,
            'unit_name' => $unit?->name,
            'unit_code' => $unit?->code,
            'user' => $userData,
            'roles' => $roles,
            'role_level' => $accessPolicy['role_level'] ?? ($this->roles->min('level') !== null ? (int) $this->roles->min('level') : 99),
            'role_levels' => $this->roles->pluck('level')->filter()->values(),
            'permissions' => $permissions,
            'access_policy' => $accessPolicy,
            'accessible_paths' => $accessiblePaths,
            'default_portal' => $portal['default_portal'],
            'default_redirect' => $portal['default_redirect'],
            'available_workspaces' => $portal['available_workspaces'],
            'scope' => [
                'unit_id' => $unitId,
                'employee_id' => $employee?->id,
                'student_id' => $student?->id,
                'parent_id' => $parent?->id,
            ],
            'metadata' => $this->metadata,
        ];
    }
}
