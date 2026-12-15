<?php

namespace Database\Seeders;

use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUnitUserSeeder extends Seeder
{
    /**
     * Membuat akun Admin Unit secara idempotent untuk seluruh Unit Pendidikan aktif.
     * Password default: Password123!
     */
    public function run(): void
    {
        $adminUnitRole = Role::firstOrCreate(
            ['name' => 'Admin Unit', 'guard_name' => 'web'],
            ['description' => 'Admin Unit Pendidikan — akses penuh khusus dalam cakupan unit pendidikannya sendiri.']
        );

        $defaultPassword = 'Password123!';
        $units = EducationUnit::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        foreach ($units as $unit) {
            $rawCode = (string) ($unit->code ?: $unit->id);
            $emailSlug = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/-0+(\d)/', '$1', $rawCode)));
            $niyCode = strtoupper(preg_replace('/[^a-z0-9]/i', '', $rawCode));

            $email = "admin.{$emailSlug}@dareliman.sch.id";
            $displayName = "Admin Unit {$unit->name}";
            $niy = "ADM-{$niyCode}-001";

            $user = User::query()->where('email', $email)->first();
            if (! $user) {
                $user = User::create([
                    'name' => $displayName,
                    'email' => $email,
                    'password' => Hash::make($defaultPassword),
                    'is_active' => true,
                ]);
            } elseif (! $user->is_active) {
                $user->is_active = true;
                $user->save();
            }

            if (! $user->hasRole($adminUnitRole->name)) {
                $user->assignRole($adminUnitRole);
            }

            $employee = Employee::query()
                ->where('user_id', $user->id)
                ->orWhere('email', $email)
                ->orWhere('niy', $niy)
                ->first();

            if (! $employee) {
                Employee::create([
                    'user_id' => $user->id,
                    'unit_id' => $unit->id,
                    'niy' => $niy,
                    'nama_lengkap' => $displayName,
                    'email' => $email,
                    'role_id' => $adminUnitRole->id,
                ]);
            } else {
                $dirty = false;
                if ($employee->user_id !== $user->id) {
                    $employee->user_id = $user->id;
                    $dirty = true;
                }
                if ($employee->unit_id !== $unit->id) {
                    $employee->unit_id = $unit->id;
                    $dirty = true;
                }
                if (! $employee->role_id) {
                    $employee->role_id = $adminUnitRole->id;
                    $dirty = true;
                }
                if ($dirty) {
                    $employee->save();
                }
            }
        }
    }
}
