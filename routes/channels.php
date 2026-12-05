<?php

use App\Models\Student;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('user.{userId}', function ($user, string $userId) {
    return (string) $user->id === (string) $userId;
});

Broadcast::channel('student.{studentId}', function ($user, string $studentId) {
    if ($user->employee()->exists() || $user->hasAnyRole([
        'superadmin',
        'admin',
        'yayasan',
        'divisi_pendidikan',
        'kepala_sekolah',
        'tata_usaha',
        'guru',
        'musyrif',
    ])) {
        return true;
    }

    $student = Student::query()
        ->with(['parent:id,user_id', 'parents:id,user_id'])
        ->find($studentId);

    if (! $student) {
        return false;
    }

    if ((string) ($student->user_id ?? '') === (string) $user->id) {
        return true;
    }

    if ((string) ($student->parent?->user_id ?? '') === (string) $user->id) {
        return true;
    }

    return $student->parents->contains(fn ($p) => (string) ($p->user_id ?? '') === (string) $user->id);
});

Broadcast::channel('unit.{unitId}', function ($user, string $unitId) {
    if ($user->hasAnyRole(['superadmin', 'admin', 'yayasan', 'divisi_pendidikan'])) {
        return true;
    }

    $employee = $user->employee()->first();
    if ($employee && (string) ($employee->unit_id ?? '') === (string) $unitId) {
        return true;
    }

    $student = $user->student()->first();
    if ($student && (string) ($student->unit_id ?? '') === (string) $unitId) {
        return true;
    }

    $parent = $user->parent()->with('students:id,unit_id')->first();
    if ($parent && $parent->students->contains(fn ($s) => (string) ($s->unit_id ?? '') === (string) $unitId)) {
        return true;
    }

    return false;
});
