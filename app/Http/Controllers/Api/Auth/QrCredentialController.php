<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\QrCredential;
use App\Models\Student;
use App\Services\EmployeeQrCredentialService;
use App\Services\StudentQrCredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QrCredentialController extends Controller
{
    public function __construct(
        private StudentQrCredentialService $studentQr,
        private EmployeeQrCredentialService $employeeQr
    ) {
    }

    public function generateEmployeeQr(Request $request, string $employeeId): JsonResponse
    {
        $employee = Employee::findOrFail($employeeId);
        $issued = $this->employeeQr->issue($employee, $request->boolean('rotate'));
        $qr = $issued['credential'];
        $rawToken = $issued['raw_token'];

        return response()->json([
            'status' => 'success',
            'message' => 'QR Code ID Card Pegawai berhasil dibuat.',
            'data' => [
                'id' => $qr->id,
                'employee_id' => $employee->id,
                'raw_token' => $rawToken,
                'token_hash' => $qr->token_hash,
                'status' => $qr->status,
                'issued_at' => $qr->issued_at,
            ],
        ]);
    }

    public function generateStudentQr(Request $request, string $studentId): JsonResponse
    {
        $student = Student::findOrFail($studentId);
        $issued = $this->studentQr->issue($student);
        $qr = $issued['credential'];
        $rawToken = $issued['raw_token'];

        return response()->json([
            'status' => 'success',
            'message' => 'QR Code Kartu Siswa berhasil dibuat.',
            'data' => [
                'id' => $qr->id,
                'student_id' => $student->id,
                'raw_token' => $rawToken,
                'status' => $qr->status,
                'issued_at' => $qr->issued_at,
            ],
        ]);
    }

    public function revokeQr(Request $request, string $id): JsonResponse
    {
        $qr = QrCredential::findOrFail($id);
        $qr->update([
            'status' => 'revoked',
            'revoked_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'QR Code berhasil dicabut.',
        ]);
    }
}
