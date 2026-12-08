<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'is_read',
        'read_at',
        'metadata',
        'academic_year_id',
        'semester_id',
        'month',
        'notifiable_id',
        'notifiable_type',
        'body',
        'channel',
    ];


    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'read_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Kolom created_at/updated_at/read_at pada tabel partitioned `notifications`
     * di PostgreSQL bertipe TIMESTAMPTZ. Sertakan offset timezone eksplisit saat
     * menyimpan agar tidak ditafsirkan sebagai UTC (+7 jam ganda di klien).
     */
    public function fromDateTime($value)
    {
        if (empty($value)) {
            return $value;
        }

        if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' && static::usesCanonicalSchema()) {
            return $this->asDateTime($value)->format('Y-m-d H:i:sP');
        }

        return parent::fromDateTime($value);
    }

    protected static bool $canonicalResolved = false;

    protected static bool $canonicalSchema = true;

    /**
     * Deteksi skema `notifications` (kanonik partitioned vs legacy user-scoped)
     * di-cache dalam static agar tidak memanggil Schema::hasColumn berulang
     * per request. Sumber kebenaran utama = skema kanonik (partitioned).
     */
    public static function usesCanonicalSchema(): bool
    {
        if (! static::$canonicalResolved) {
            if (app()->runningUnitTests()) {
                static::$canonicalSchema = ! \Illuminate\Support\Facades\Schema::hasColumn('notifications', 'user_id');
            } else {
                static::$canonicalSchema = (bool) \Illuminate\Support\Facades\Cache::remember(
                    'schema:notifications:canonical',
                    3600,
                    fn () => ! \Illuminate\Support\Facades\Schema::hasColumn('notifications', 'user_id')
                );
            }
            static::$canonicalResolved = true;
        }

        return static::$canonicalSchema;
    }

    // Relationships
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Accessors for Schema Compatibility
    public function getMessageAttribute(): ?string
    {
        return $this->attributes['message'] ?? $this->attributes['body'] ?? null;
    }

    /**
     * Kirim notifikasi ke satu pengguna memakai SKEMA KANONIK (partitioned).
     *
     * Tabel `notifications` di PostgreSQL bersifat partitioned: kolom
     * academic_year_id / semester_id / month adalah bagian dari primary key
     * dan foreign key, sehingga WAJIB terisi. Konteks akademik aktif
     * (tahun ajaran + semester berjalan) di-resolve di sini; bila belum ada
     * konteks akademik aktif, notifikasi dilewati dengan aman (null) karena
     * tidak mungkin memenuhi partition key pada mesin produksi.
     */
    public static function deliver(string $userId, string $title, string $body, string $channel, array $metadata = []): ?self
    {
        $canonical = static::usesCanonicalSchema();

        if ($canonical) {
            $resolver = function () {
                $activeAy = AcademicYear::query()->where('is_active', true)->first();
                $activeSem = $activeAy
                    ? Semester::query()
                        ->where('academic_year_id', $activeAy->id)
                        ->where('is_active', true)
                        ->orderBy('sequence', 'desc')
                        ->first()
                    : null;
                return [
                    'ay_id' => $activeAy?->id,
                    'sem_id' => $activeSem?->id,
                ];
            };

            $context = app()->environment('testing')
                ? $resolver()
                : \Illuminate\Support\Facades\Cache::remember('active_academic_context', 300, $resolver);

            $ayId = $context['ay_id'] ?? AcademicYear::query()->latest()->value('id');
            $semId = $context['sem_id'] ?? Semester::query()->latest()->value('id');

            if ($ayId && $semId) {
                try {
                    $notif = static::create([
                        'id' => (string) \Illuminate\Support\Str::uuid(),
                        'academic_year_id' => $ayId,
                        'semester_id' => $semId,
                        'month' => (int) now()->month,
                        'notifiable_id' => $userId,
                        'notifiable_type' => User::class,
                        'title' => $title,
                        'body' => $body,
                        'channel' => $channel,
                        'metadata' => $metadata,
                        'read_at' => null,
                    ]);

                    \Illuminate\Support\Facades\Cache::forget("notif_unread:{$userId}");
                    \Illuminate\Support\Facades\Cache::forget("notif_unread_v2:{$userId}");
                    static::dispatchRemotePush($userId, $title, $body, $channel, $metadata);
                    \App\Support\RealtimeBroadcaster::dispatch(["user.{$userId}"], 'notification', [
                        'channel' => $channel,
                        'title' => $title,
                    ]);
                    return $notif;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Canonical notification deliver failed: " . $e->getMessage());
                }
            }
        }

        // Legacy schema fallback: has user_id, message, type, is_read
        try {
            $notif = static::create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'user_id' => $userId,
                'title' => $title,
                'message' => $body,
                'type' => $channel,
                'metadata' => $metadata,
                'is_read' => false,
                'read_at' => null,
            ]);

            \Illuminate\Support\Facades\Cache::forget("notif_unread:{$userId}");
            static::dispatchRemotePush($userId, $title, $body, $channel, $metadata);
            \App\Support\RealtimeBroadcaster::dispatch(["user.{$userId}"], 'notification', [
                'channel' => $channel,
                'title' => $title,
            ]);
            return $notif;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Legacy notification deliver failed: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Kirim remote push notification melalui Expo Push API setelah HTTP response selesai,
     * apabila pengguna memiliki Expo Push Token yang terdaftar di metadata.push_tokens.
     */
    protected static function dispatchRemotePush(string $userId, string $title, string $body, string $channel, array $metadata = []): void
    {
        if (app()->environment('testing')) {
            return;
        }

        // Dispatch via self-hosted ntfy server when NTFY_ENABLED=true (works without Firebase)
        \App\Services\NtfyPushService::dispatchAfterResponse($userId, $title, $body, $channel, $metadata);

        try {
            $user = User::query()->select(['id', 'metadata'])->find($userId);
            $meta = is_array($user?->metadata) ? $user->metadata : [];
            $tokenEntries = is_array($meta['push_tokens'] ?? null) ? $meta['push_tokens'] : [];

            $expoTokens = collect($tokenEntries)
                ->pluck('token')
                ->filter(fn ($t) => is_string($t) && (str_starts_with($t, 'ExponentPushToken[') || str_starts_with($t, 'ExpoPushToken[')))
                ->unique()
                ->values()
                ->all();

            if (empty($expoTokens)) {
                return;
            }

            $androidChannelId = match ($channel) {
                'chat', 'chat_employee' => 'chat_messages_v2',
                'schedule_10m', 'schedule_5m' => 'schedule_reminders',
                default => 'student_activities',
            };

            $messages = array_map(fn ($token) => [
                'to' => $token,
                'sound' => 'default',
                'title' => $title,
                'body' => $body,
                'channelId' => $androidChannelId,
                'priority' => 'high',
                'data' => array_merge($metadata, [
                    'channel' => $channel,
                    'title' => $title,
                    'body' => $body,
                ]),
            ], $expoTokens);

            app()->terminating(function () use ($messages) {
                try {
                    \Illuminate\Support\Facades\Http::timeout(4)
                        ->acceptJson()
                        ->post('https://exp.host/--/api/v2/push/send', $messages);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Expo remote push gagal dikirim: ' . $e->getMessage());
                }
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Prepare remote push gagal: ' . $e->getMessage());
        }
    }

    /**
     * Bangun query notifikasi milik satu pengguna dengan filter umum
     * (search / type / is_read). Sumber kebenaran tunggal agar perilaku
     * identik di semua kanal API (dashboard, portal guru, portal wali/siswa).
     */
    public static function userQuery(string $userId, array $filters = []): \Illuminate\Database\Eloquent\Builder
    {
        $query = static::byUser($userId);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $operator = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $canonical = static::usesCanonicalSchema();
            $query->where(function ($q) use ($search, $operator, $canonical) {
                $q->where('title', $operator, "%{$search}%")
                  ->orWhere('body', $operator, "%{$search}%");
                if (! $canonical) {
                    $q->orWhere('message', $operator, "%{$search}%");
                }
            });
        }

        $type = $filters['type'] ?? null;
        if ($type && $type !== 'all') {
            if (static::usesCanonicalSchema()) {
                $query->where('channel', $type);
            } else {
                $query->where('type', $type);
            }
        }

        $isReadParam = $filters['is_read'] ?? null;
        if ($isReadParam !== null && $isReadParam !== '' && $isReadParam !== 'all') {
            $isReadBool = filter_var($isReadParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isReadBool !== null) {
                if ($isReadBool) {
                    $query->whereNotNull('read_at');
                } else {
                    $query->unread();
                }
            }
        }

        return $query;
    }

    // Scopes
    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    public function scopeByUser($query, string $userId)
    {
        // Skema kanonik (partitioned) memakai notifiable_id; kolom user_id
        // hanya ada di skema legacy. Mengambil kolom yang salah di PostgreSQL
        // menghasilkan error "column user_id does not exist".
        if (static::usesCanonicalSchema()) {
            return $query->where('notifiable_id', $userId);
        }

        return $query->where('user_id', $userId);
    }
}

