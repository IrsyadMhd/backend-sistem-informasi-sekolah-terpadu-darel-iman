<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\QrCredential;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeQrCredentialService
{
    private const TOKEN_PREFIX = 'empqr:v1:';

    public function tokenFor(Employee $employee): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw ValidationException::withMessages(['qr_token' => 'Konfigurasi keamanan QR pegawai belum tersedia.']);
        }

        return self::TOKEN_PREFIX.hash_hmac('sha256', (string) $employee->getKey(), $key);
    }

    public function issue(Employee $employee, bool $forceRotate = false): array
    {
        $status = strtolower(trim((string) ($employee->status ?? '')));
        if ($status !== '' && ! in_array($status, ['aktif', 'active'], true)) {
            throw ValidationException::withMessages(['employee_id' => 'ID Card hanya dapat dibuat untuk pegawai aktif.']);
        }

        $token = $this->tokenFor($employee);
        $tokenHash = hash('sha256', $token);

        $credential = DB::transaction(function () use ($employee, $tokenHash, $forceRotate): QrCredential {
            $lockedEmployee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $active = QrCredential::query()
                ->where('employee_id', $lockedEmployee->id)
                ->where('card_type', 'employee_card')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $forceRotate && $active && ! $active->revoked_at && hash_equals((string) $active->token_hash, $tokenHash) && ! $active->expires_at?->isPast()) {
                return $active;
            }

            if ($active) {
                $active->update(['status' => 'revoked', 'revoked_at' => now()]);
            }

            return QrCredential::create([
                'user_id' => $lockedEmployee->user_id,
                'employee_id' => $lockedEmployee->id,
                'card_type' => 'employee_card',
                'token_hash' => $tokenHash,
                'card_version' => 'v1',
                'status' => 'active',
                'issued_at' => now(),
                'metadata' => ['token_scheme' => 'hmac_employee_id_v1'],
            ]);
        });

        return ['credential' => $credential->fresh(), 'raw_token' => $token];
    }
}

