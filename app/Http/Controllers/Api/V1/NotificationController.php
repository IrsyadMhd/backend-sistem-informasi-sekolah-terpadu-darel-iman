<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class NotificationController extends Controller
{
    /**
     * Ambil daftar notifikasi pengguna yang sedang login.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $query = Notification::userQuery($userId, [
            'search' => $request->query('search'),
            'type' => $request->query('type'),
            'is_read' => $request->query('is_read'),
        ]);

        $notifications = $query->latest()
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return response()->json($notifications);
    }

    /**
     * Ambil jumlah notifikasi yang belum dibaca.
     * Cache 30 detik per user — aman karena diinvalidasi saat mark-read.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $userId   = $request->user()->id;
        $cacheKey = "notif_unread_v2:{$userId}";

        $counts = Cache::remember($cacheKey, 10, function () use ($userId) {
            $notifCount = Notification::byUser($userId)
                ->unread()
                ->count();

            $chatCount = 0;
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('portal_messages')) {
                    $chatCount = \App\Models\PortalMessage::query()
                        ->where('recipient_user_id', $userId)
                        ->whereNull('read_at')
                        ->count();
                }
            } catch (\Throwable $e) {}

            return [
                'notif_count' => (int) $notifCount,
                'chat_count'  => (int) $chatCount,
            ];
        });

        $notifCount = is_array($counts) ? (int) ($counts['notif_count'] ?? 0) : (int) $counts;
        $chatCount  = is_array($counts) ? (int) ($counts['chat_count'] ?? 0) : 0;

        return response()->json([
            'status'             => 'success',
            'unread_count'       => $notifCount,
            'unread_chat_count'  => $chatCount,
            'total_unread_count' => $notifCount + $chatCount,
        ]);
    }

    /**
     * Tandai satu notifikasi sebagai sudah dibaca.
     */
    public function markAsRead(Request $request, $id): JsonResponse
    {
        $notification = Notification::byUser($request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        $notification->update(['read_at' => now()]);

        // Invalidate unread count cache for this user
        Cache::forget("notif_unread:{$request->user()->id}");
        Cache::forget("notif_unread_v2:{$request->user()->id}");

        return response()->json([
            'status'  => 'success',
            'message' => 'Notifikasi ditandai telah dibaca.',
            'data'    => $notification,
        ]);
    }

    /**
     * Tandai semua notifikasi pengguna sebagai sudah dibaca.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        Notification::byUser($request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        // Invalidate unread count cache
        Cache::forget("notif_unread:{$request->user()->id}");
        Cache::forget("notif_unread_v2:{$request->user()->id}");

        return response()->json([
            'status'  => 'success',
            'message' => 'Semua notifikasi ditandai telah dibaca.',
        ]);
    }

    /**
     * Daftarkan atau perbarui Expo Push Token perangkat untuk user yang sedang login.
     */
    public function registerPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token'    => 'required|string|max:255',
            'platform' => 'nullable|string|max:32',
        ]);

        $user = $request->user();
        $meta = is_array($user->metadata) ? $user->metadata : [];
        $tokens = collect(is_array($meta['push_tokens'] ?? null) ? $meta['push_tokens'] : [])
            ->filter(fn ($item) => is_array($item) && ! empty($item['token']) && $item['token'] !== $validated['token'])
            ->values();

        $tokens->push([
            'token'      => $validated['token'],
            'platform'   => $validated['platform'] ?? 'android',
            'updated_at' => now()->toIso8601String(),
        ]);

        // Simpan maksimal 5 perangkat terbaru per user
        $meta['push_tokens'] = $tokens->slice(-5)->values()->all();
        $user->update(['metadata' => $meta]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Push token perangkat berhasil didaftarkan.',
        ]);
    }

    /**
     * Hapus Expo Push Token saat user logout atau menonaktifkan notifikasi perangkat.
     */
    public function unregisterPushToken(Request $request): JsonResponse
    {
        $token = trim((string) $request->input('token', ''));
        $user = $request->user();
        $meta = is_array($user->metadata) ? $user->metadata : [];
        $existing = is_array($meta['push_tokens'] ?? null) ? $meta['push_tokens'] : [];

        if ($token !== '') {
            $meta['push_tokens'] = collect($existing)
                ->filter(fn ($item) => is_array($item) && ($item['token'] ?? '') !== $token)
                ->values()
                ->all();
            $user->update(['metadata' => $meta]);
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Push token perangkat dihapus.',
        ]);
    }

    /**
     * Kembalikan konfigurasi langganan self-hosted ntfy untuk user login (tanpa Firebase).
     */
    public function ntfySubscription(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'data' => [
                'enabled' => \App\Services\NtfyPushService::isEnabled(),
                'base_url' => \App\Services\NtfyPushService::baseUrl(),
                'topic' => \App\Services\NtfyPushService::topicForUser((string) $user->id),
                'token' => \App\Services\NtfyPushService::authToken() !== '' ? \App\Services\NtfyPushService::authToken() : null,
            ],
        ]);
    }

}
