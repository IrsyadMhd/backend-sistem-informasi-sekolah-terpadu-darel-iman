<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\StudentWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SipdeiWalletWebhookController extends Controller
{
    public function __construct(
        private readonly StudentWalletService $walletService
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $timestamp = $request->header('X-Sipdei-Timestamp');
        $signature = $request->header('X-Sipdei-Signature');
        $deliveryId = $request->header('X-Sipdei-Delivery');

        if (! $this->walletService->verifyWebhookSignature($rawBody, $timestamp, $signature)) {
            return response()->json([
                'status' => false,
                'message' => 'Signature webhook SIPDEI tidak valid.',
            ], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json([
                'status' => false,
                'message' => 'Body JSON tidak valid.',
            ], 422);
        }

        $result = $this->walletService->handleWebhookPayload($payload, $deliveryId);

        return response()->json([
            'status' => (bool) ($result['ok'] ?? false),
            'message' => $result['message'] ?? 'Processed',
            'idempotent' => $result['idempotent'] ?? false,
        ], $result['http_status'] ?? 200);
    }
}

