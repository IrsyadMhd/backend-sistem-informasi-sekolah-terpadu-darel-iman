<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Semester;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centralized Database-Driven Document & Letterhead Identity Service.
 *
 * Single authoritative source for all print previews, PDFs, receipts, reports,
 * and letterheads across Backend & Web Dashboard.
 *
 * STRICT ZERO-HARDCODE POLICY:
 * - Never injects static foundation names, unit names, addresses, phones, emails,
 *   websites, logos, or signatory names.
 * - Reports missing database fields explicitly in `completeness.missing_fields`.
 */
class DocumentIdentityService
{
    /**
     * Authoritative role policy for displaying the Unit Logo on the right side
     * of official documents.
     *
     * Allowed ONLY for:
     * - Kepala Sekolah
     * - Guru (including Guru Mapel, Guru Tahfizh, Guru BK, Wali Kelas)
     * - Tata Usaha
     * - Musyrif / Musyrifah
     *
     * Denied for ALL other roles (Super Admin, Ketua Yayasan, Pengurus Yayasan,
     * Divisi Pendidikan, Kabid Pendidikan, Operator, Waka, Orang Tua, Siswa, Alumni, etc.).
     */
    public function canDisplayUnitLogo(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->is_superadmin) {
            return false;
        }

        $roleNames = $user->roles()
            ->pluck('name')
            ->map(fn ($name) => strtolower(trim((string) $name)))
            ->filter()
            ->values();

        if ($roleNames->isEmpty()) {
            return false;
        }

        // Deny-first for foundation/global/operator/waka/portal roles
        foreach ($roleNames as $role) {
            if (
                str_contains($role, 'super admin') ||
                str_contains($role, 'super_admin') ||
                str_contains($role, 'superadmin') ||
                str_contains($role, 'yayasan') ||
                str_contains($role, 'divisi') ||
                str_contains($role, 'kabid') ||
                str_contains($role, 'operator') ||
                str_contains($role, 'waka') ||
                str_contains($role, 'wakil') ||
                str_contains($role, 'orang tua') ||
                str_contains($role, 'orang_tua') ||
                str_contains($role, 'parent') ||
                str_contains($role, 'siswa') ||
                str_contains($role, 'student') ||
                str_contains($role, 'santri') ||
                str_contains($role, 'alumni')
            ) {
                return false;
            }
        }

        foreach ($roleNames as $role) {
            if (
                str_contains($role, 'kepala sekolah') ||
                str_contains($role, 'kepala_sekolah') ||
                str_contains($role, 'kepsek') ||
                str_contains($role, 'mudir') ||
                str_contains($role, 'tata usaha') ||
                str_contains($role, 'tata_usaha') ||
                $role === 'tu' ||
                str_contains($role, 'musyrif') ||
                str_contains($role, 'guru') ||
                str_contains($role, 'wali kelas') ||
                str_contains($role, 'wali_kelas')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether user is allowed to switch/view arbitrary units.
     */
    public function canAccessAllUnits(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->is_superadmin) {
            return true;
        }

        $roles = $user->roles()->get(['name', 'scope_type', 'can_switch_unit', 'can_manage_global_access']);
        foreach ($roles as $role) {
            $name = strtolower(trim((string) $role->name));
            if (
                $role->can_switch_unit ||
                $role->can_manage_global_access ||
                in_array(strtolower((string) $role->scope_type), ['global', 'yayasan', 'foundation', 'division', 'divisi'], true) ||
                str_contains($name, 'super admin') ||
                str_contains($name, 'yayasan') ||
                str_contains($name, 'divisi') ||
                str_contains($name, 'kabid')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the authoritative document identity payload from PostgreSQL.
     *
     * @throws AuthorizationException if a unit-scoped user requests a unit they do not belong to.
     */
    public function resolve(?User $user = null, ?string $requestedUnitId = null): array
    {
        // Always read fresh from database (never stale cache)
        $site = SiteSetting::query()->first();

        $yayasanLogoUrl = ($site && ! empty($site->logo_path))
            ? '/storage/' . ltrim((string) $site->logo_path, '/')
            : null;

        $yayasan = [
            'name' => $this->cleanString($site?->school_name),
            'application_name' => $this->cleanString($site?->application_name),
            'logo_text' => $this->cleanString($site?->logo_text),
            'logo_path' => $this->cleanString($site?->logo_path),
            'logo_url' => $yayasanLogoUrl,
            'address' => $this->cleanString($site?->address),
            'phone' => $this->cleanString($site?->phone),
            'email' => $this->cleanString($site?->email),
            'website' => $this->sanitizeWebsite($site?->website),
            'sk_pendirian' => $this->cleanString($site?->sk_pendirian),
            'motto' => $this->cleanString($site?->motto),
            'footer_text' => $this->cleanString($site?->footer_text),
        ];

        // Resolve academic year & semester strictly from school_settings -> academic_years/semesters
        $academic = $this->resolveAcademicPeriod();

        // Resolve active unit with strict unit-scope authorization
        $unitModel = $this->resolveAuthorizedUnit($user, $requestedUnitId);
        $unit = null;
        $signatory = null;

        if ($unitModel) {
            $meta = is_array($unitModel->metadata) ? $unitModel->metadata : [];
            $unitLogoRaw = $meta['logo_url'] ?? $meta['logo'] ?? (! empty($meta['logo_path']) ? '/storage/' . ltrim((string) $meta['logo_path'], '/') : null);

            $unit = [
                'id' => $unitModel->id,
                'code' => $this->cleanString($unitModel->code),
                'name' => $this->cleanString($unitModel->name),
                'level' => $this->cleanString($unitModel->level),
                'program_type' => $this->cleanString($unitModel->program_type),
                'short_name' => $this->cleanString($meta['singkatan'] ?? $meta['unit_type'] ?? null),
                'logo_url' => $this->cleanString($unitLogoRaw),
                'address' => $this->cleanString($meta['address'] ?? null),
                'city' => $this->cleanString($meta['city'] ?? null),
                'province' => $this->cleanString($meta['province'] ?? null),
                'phone' => $this->cleanString($meta['phone'] ?? null),
                'email' => $this->cleanString($meta['email'] ?? null),
                'npsn' => $this->cleanString($meta['npsn'] ?? null),
                'accreditation' => $this->cleanString($meta['accreditation'] ?? null),
                'sk_pendirian' => $this->cleanString($meta['sk_pendirian'] ?? null),
                'izin_operasional' => $this->cleanString($meta['izin_operasional'] ?? $meta['sk_pendirian'] ?? null),
                'motto' => $this->cleanString($meta['motto'] ?? $meta['slogan'] ?? null),
            ];

            $signatory = $this->resolveUnitPrincipal($unitModel, $meta);
        }

        $showUnitLogo = $unit !== null && $this->canDisplayUnitLogo($user);

        // Build explicit completeness diagnostics (NO silent hardcoded fallback!)
        $missingFields = [];
        if (empty($yayasan['name'])) {
            $missingFields[] = 'site_settings.school_name';
        }
        if (empty($yayasan['logo_url'])) {
            $missingFields[] = 'site_settings.logo_path';
        }
        if (empty($yayasan['address']) && empty($unit['address'])) {
            $missingFields[] = $unit ? 'education_units.metadata.address' : 'site_settings.address';
        }
        if ($unit) {
            if (empty($unit['name'])) {
                $missingFields[] = 'education_units.name';
            }
            if ($showUnitLogo && empty($unit['logo_url'])) {
                $missingFields[] = 'education_units.metadata.logo_url';
            }
        }

        return [
            'yayasan' => $yayasan,
            'unit' => $unit,
            'signatory' => $signatory,
            'academic' => $academic,
            'policy' => [
                'show_unit_logo' => $showUnitLogo,
                'scope' => $unit ? 'unit' : 'yayasan',
                'user_roles' => $user ? $user->roles()->pluck('name')->values()->all() : [],
            ],
            'completeness' => [
                'is_complete' => count($missingFields) === 0,
                'missing_fields' => $missingFields,
                'warning_message' => count($missingFields) > 0
                    ? 'Konfigurasi identitas dokumen di database belum lengkap: ' . implode(', ', $missingFields)
                    : null,
            ],
        ];
    }

    protected function resolveAuthorizedUnit(?User $user, ?string $requestedUnitId): ?EducationUnit
    {
        $userUnitId = $this->resolveUserAssignedUnitId($user);

        if ($requestedUnitId !== null && trim($requestedUnitId) !== '' && strtolower(trim($requestedUnitId)) !== 'all') {
            $requestedUnitId = trim($requestedUnitId);

            if ($user && ! $this->canAccessAllUnits($user) && $userUnitId && $userUnitId !== $requestedUnitId) {
                throw new AuthorizationException('Anda tidak memiliki izin untuk mengakses identitas unit pendidikan lain.');
            }

            return EducationUnit::query()->find($requestedUnitId);
        }

        if ($userUnitId) {
            return EducationUnit::query()->find($userUnitId);
        }

        return null;
    }

    protected function resolveUserAssignedUnitId(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if (! empty($user->unit_id)) {
            return (string) $user->unit_id;
        }

        if (Schema::hasTable('employees')) {
            $empUnitId = Employee::query()
                ->where('user_id', $user->id)
                ->value('unit_id');
            if (! empty($empUnitId)) {
                return (string) $empUnitId;
            }
        }

        return null;
    }

    protected function resolveUnitPrincipal(EducationUnit $unit, array $meta): ?array
    {
        if (Schema::hasTable('employees') && Schema::hasTable('positions')) {
            $principal = Employee::query()
                ->select(['employees.id', 'employees.nama_lengkap', 'employees.gelar_depan', 'employees.gelar_belakang', 'employees.niy', 'positions.name as position_name'])
                ->join('positions', 'positions.id', '=', 'employees.jabatan_id')
                ->where('employees.unit_id', $unit->id)
                ->where('employees.status', 'aktif')
                ->where(function ($q) {
                    $q->whereRaw('LOWER(positions.name) LIKE ?', ['%kepala sekolah%'])
                        ->orWhereRaw('LOWER(positions.name) LIKE ?', ['%mudir%']);
                })
                ->first();

            if ($principal) {
                $fullName = trim(implode(' ', array_filter([
                    $principal->gelar_depan,
                    $principal->nama_lengkap,
                    $principal->gelar_belakang,
                ])));

                return [
                    'name' => $fullName !== '' ? $fullName : $principal->nama_lengkap,
                    'position' => $principal->position_name,
                    'niy' => $principal->niy,
                    'source' => 'employees',
                ];
            }
        }

        $metaPrincipal = $this->cleanString($meta['principal_name'] ?? null);
        if ($metaPrincipal) {
            return [
                'name' => $metaPrincipal,
                'position' => 'Kepala Unit Pendidikan',
                'niy' => null,
                'source' => 'education_units.metadata',
            ];
        }

        return null;
    }

    protected function resolveAcademicPeriod(): array
    {
        $opPolicy = null;
        if (Schema::hasTable('school_settings')) {
            $row = DB::table('school_settings')->where('setting_key', 'operational_policy')->first();
            if ($row) {
                $decoded = is_array($row->setting_value)
                    ? $row->setting_value
                    : json_decode((string) $row->setting_value, true);
                if (is_array($decoded)) {
                    $opPolicy = $decoded;
                }
            }
        }

        $activeYear = $this->cleanString($opPolicy['tahun_ajaran_aktif'] ?? null);
        $activeSemester = $this->cleanString($opPolicy['semester_aktif'] ?? null);

        if (! $activeYear && Schema::hasTable('academic_years')) {
            $activeYear = $this->cleanString(
                AcademicYear::query()->where('is_active', true)->value('name')
            );
        }

        if (! $activeSemester && Schema::hasTable('semesters')) {
            $activeSemester = $this->cleanString(
                Semester::query()->where('is_active', true)->value('name')
            );
        }

        return [
            'tahun_ajaran_aktif' => $activeYear,
            'semester_aktif' => $activeSemester,
        ];
    }

    protected function cleanString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected function sanitizeWebsite(mixed $value): ?string
    {
        $clean = $this->cleanString($value);
        if (! $clean) {
            return null;
        }
        // Reject accidental email autofill stored in website column
        if (str_contains($clean, '@') && ! str_starts_with($clean, 'http')) {
            return null;
        }

        return $clean;
    }
}
