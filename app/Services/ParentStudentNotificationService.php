<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ParentStudentNotificationService
{
    public function notifyForStudent(
        string $studentId,
        string $title,
        string $body,
        string $channel,
        array $metadata = [],
        bool $includeStudent = true
    ): void {
        $this->notifyForStudents([$studentId], $title, $body, $channel, array_merge($metadata, [
            'student_id' => $studentId,
        ]), $includeStudent);
    }

    public function notifyForClass(
        string $kelasId,
        string $title,
        string $body,
        string $channel,
        array $metadata = [],
        bool $includeStudent = true
    ): void {
        if (! $kelasId) {
            return;
        }
        $studentIds = Student::active()
            ->where(fn ($q) => $q->where('kelas_id', $kelasId)->orWhere('class_id', $kelasId))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->notifyForStudents($studentIds, $title, $body, $channel, array_merge($metadata, [
            'class_id' => $kelasId,
        ]), $includeStudent);
    }

    public function notifyForUnit(
        ?string $unitId,
        string $title,
        string $body,
        string $channel,
        array $metadata = [],
        bool $includeStudent = true
    ): void {
        $studentQuery = Student::active();
        if ($unitId) {
            $studentQuery->where(function ($q) use ($unitId) {
                $q->where('unit_id', $unitId)
                    ->orWhereHas('kelas', fn ($kq) => $kq->where('unit_pendidikan_id', $unitId));
            });
        }
        $studentIds = $studentQuery->limit(1500)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->notifyForStudents($studentIds, $title, $body, $channel, array_merge($metadata, [
            'unit_id' => $unitId,
        ]), $includeStudent);
    }

    public function notifyForStudents(
        array $studentIds,
        string $title,
        string $body,
        string $channel,
        array $metadata = [],
        bool $includeStudent = true
    ): void {
        try {
            $ids = array_values(array_unique(array_filter(array_map('strval', $studentIds))));
            if (empty($ids)) {
                return;
            }

            $students = Student::query()
                ->whereIn('id', $ids)
                ->get(['id', 'user_id', 'parent_id']);

            if ($students->isEmpty()) {
                return;
            }

            $directParentIds = $students->pluck('parent_id')->filter()->unique()->all();
            $directParentUserIds = ! empty($directParentIds)
                ? DB::table('parents')
                    ->whereIn('id', $directParentIds)
                    ->whereNotNull('user_id')
                    ->pluck('user_id')
                : collect();

            $pivotParentUserIds = Schema::hasTable('student_parents')
                ? DB::table('student_parents')
                    ->join('parents', 'student_parents.parent_id', '=', 'parents.id')
                    ->whereIn('student_parents.student_id', $ids)
                    ->whereNotNull('parents.user_id')
                    ->pluck('parents.user_id')
                : collect();

            $recipientIds = $directParentUserIds->concat($pivotParentUserIds);
            if ($includeStudent) {
                $recipientIds = $recipientIds->concat($students->pluck('user_id')->filter());
            }

            $uniqueRecipients = $recipientIds
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->filter();

            foreach ($uniqueRecipients as $recipientUserId) {
                Notification::deliver(
                    userId: $recipientUserId,
                    title: $title,
                    body: $body,
                    channel: $channel,
                    metadata: $metadata
                );
            }
        } catch (\Throwable) {
            // Jangan gagalkan transaksi utama jika pengiriman notifikasi gagal
        }
    }
}

