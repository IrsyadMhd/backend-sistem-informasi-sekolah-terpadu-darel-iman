<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NtfyPushService
{
    public static function isEnabled(): bool
    {
        return filter_var(env('NTFY_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function baseUrl(): string
    {
        return rtrim((string) env('NTFY_BASE_URL', 'http://127.0.0.1:8085'), '/');
    }

    public static function topicForUser(string $userId): string
    {
        $prefix = (string) env('NTFY_TOPIC_PREFIX', 'dareliman_user_');
        $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) ?: 'unknown';
        return $prefix . $cleanId;
    }

    public static function authToken(): string
    {
        return trim((string) env('NTFY_TOKEN', ''));
    }

    public static function dispatchAfterResponse(
        string $userId,
        string $title,
        string $body,
        string $channel = 'general',
        array $metadata = []
    ): void {
        if (! static::isEnabled() || app()->environment('testing')) {
            return;
        }

        app()->terminating(function () use ($userId, $title, $body, $channel, $metadata) {
            static::publishToUser($userId, $title, $body, $channel, $metadata);
        });
    }

    public static function publishToUser(
        string $userId,
        string $title,
        string $body,
        string $channel = 'general',
        array $metadata = []
    ): void {
        if (! static::isEnabled()) {
            return;
        }

        try {
            $topic = static::topicForUser($userId);
            $url = static::baseUrl() . '/' . $topic;
            $tag = str_starts_with($channel, 'chat') ? 'speech_balloon' : 'bell';

            $headers = [
                'Title' => $title,
                'Priority' => str_starts_with($channel, 'chat') ? '4' : '3',
                'Tags' => $tag,
                'X-Channel' => $channel,
            ];

            if (! empty($metadata['student_id'])) {
                $headers['X-Student-Id'] = (string) $metadata['student_id'];
            }

            $token = static::authToken();
            if ($token !== '') {
                $headers['Authorization'] = 'Bearer ' . $token;
            }

            Http::timeout(2)
                ->withHeaders($headers)
                ->withBody($body !== '' ? $body : 'Notifikasi baru', 'text/plain; charset=utf-8')
                ->post($url);
        } catch (\Throwable $e) {
            Log::warning('Self-hosted ntfy push gagal dikirim: ' . $e->getMessage());
        }
    }
}

