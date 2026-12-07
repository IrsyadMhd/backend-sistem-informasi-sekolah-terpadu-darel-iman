<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemMonitorController extends Controller
{
    /**
     * GET /api/v1/system-monitor/overview
     * Live health checks, upcoming scheduled tasks, queue status, SIPDEI config, and deployment/migration info.
     */
    public function overview(Request $request): JsonResponse
    {
        $database = $this->checkDatabase();
        $cache = $this->checkCache();
        $queue = $this->checkQueue();
        $websocket = $this->checkWebsocket();
        $sipdei = $this->checkSipdei();
        $scheduler = $this->inspectScheduler();
        $system = $this->inspectSystemAndDeploy();
        $logsSummary = $this->inspectLogFilesSummary();

        $services = [
            $database,
            $cache,
            $queue,
            $websocket,
            $sipdei,
            [
                'key' => 'scheduler',
                'name' => 'Penjadwal Otomatis (Cron)',
                'status' => count($scheduler['tasks']) > 0 ? 'healthy' : 'warning',
                'latency_ms' => null,
                'summary' => count($scheduler['tasks']) . ' tugas terjadwal aktif',
                'details' => [
                    'total_tasks' => count($scheduler['tasks']),
                    'next_task' => $scheduler['tasks'][0]['command'] ?? null,
                    'next_run_at' => $scheduler['tasks'][0]['next_run_at'] ?? null,
                ],
            ],
        ];

        $healthyCount = collect($services)->where('status', 'healthy')->count();
        $warningCount = collect($services)->where('status', 'warning')->count();
        $errorCount = collect($services)->where('status', 'error')->count();

        $overallStatus = $errorCount > 0 ? 'degraded' : ($warningCount > 0 ? 'warning' : 'healthy');

        return response()->json([
            'success' => true,
            'message' => 'Data monitoring sistem berhasil dimuat.',
            'data' => [
                'overall_status' => $overallStatus,
                'checked_at' => now()->toIso8601String(),
                'kpi' => [
                    'services_healthy' => $healthyCount,
                    'services_total' => count($services),
                    'services_warning' => $warningCount,
                    'services_error' => $errorCount,
                    'queue_pending' => $queue['details']['pending_jobs'] ?? 0,
                    'queue_failed' => $queue['details']['failed_jobs'] ?? 0,
                    'scheduled_tasks' => count($scheduler['tasks']),
                    'pending_migrations' => $system['migrations']['pending_count'] ?? 0,
                    'log_size_mb' => $logsSummary['primary_size_mb'],
                ],
                'services' => $services,
                'queue' => $queue['details'],
                'scheduler' => $scheduler,
                'system' => $system,
                'logs_summary' => $logsSummary,
            ],
        ]);
    }

    /**
     * GET /api/v1/system-monitor/logs
     * Safe tail reader for storage/logs/*.log with level filtering, search, and pagination.
     */
    public function logs(Request $request): JsonResponse
    {
        $logDir = storage_path('logs');
        $availableFiles = $this->listLogFiles($logDir);

        $requestedFile = basename((string) $request->query('file', 'laravel.log'));
        if ($requestedFile === '' || ! str_ends_with($requestedFile, '.log')) {
            $requestedFile = 'laravel.log';
        }

        $filePath = $logDir . DIRECTORY_SEPARATOR . $requestedFile;
        $levelFilter = strtoupper(trim((string) $request->query('level', 'ALL')));
        $search = trim((string) $request->query('search', ''));
        $perPage = max(10, min(100, (int) $request->query('per_page', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $tailKb = max(64, min(2048, (int) $request->query('tail_kb', 512)));

        if (! File::exists($filePath) || ! is_readable($filePath)) {
            return response()->json([
                'success' => true,
                'message' => 'File log belum tersedia atau kosong.',
                'data' => [
                    'file' => $requestedFile,
                    'file_size_bytes' => 0,
                    'tail_kb' => $tailKb,
                    'available_files' => $availableFiles,
                    'level_counts' => [
                        'ALL' => 0,
                        'ERROR' => 0,
                        'WARNING' => 0,
                        'INFO' => 0,
                        'DEBUG' => 0,
                    ],
                    'items' => [],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => $perPage,
                        'total' => 0,
                        'last_page' => 1,
                        'from' => 0,
                        'to' => 0,
                    ],
                ],
            ]);
        }

        $fileSize = (int) File::size($filePath);
        $rawTail = $this->readFileTail($filePath, $tailKb * 1024);
        $entries = $this->parseLaravelLog($rawTail);

        // Newest first
        $entries = array_reverse($entries);

        $levelCounts = [
            'ALL' => count($entries),
            'ERROR' => 0,
            'WARNING' => 0,
            'INFO' => 0,
            'DEBUG' => 0,
        ];

        foreach ($entries as $entry) {
            $lvl = $entry['level_group'];
            if (isset($levelCounts[$lvl])) {
                $levelCounts[$lvl]++;
            }
        }

        $filtered = array_values(array_filter($entries, function (array $entry) use ($levelFilter, $search) {
            if ($levelFilter !== '' && $levelFilter !== 'ALL') {
                if ($entry['level_group'] !== $levelFilter && $entry['level'] !== $levelFilter) {
                    return false;
                }
            }
            if ($search !== '') {
                $haystack = strtolower($entry['message'] . ' ' . $entry['context'] . ' ' . $entry['timestamp'] . ' ' . $entry['level']);
                if (! str_contains($haystack, strtolower($search))) {
                    return false;
                }
            }
            return true;
        }));

        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $offset = ($page - 1) * $perPage;
        $pagedItems = array_slice($filtered, $offset, $perPage);

        return response()->json([
            'success' => true,
            'message' => 'Log aplikasi berhasil dimuat.',
            'data' => [
                'file' => $requestedFile,
                'file_size_bytes' => $fileSize,
                'file_size_mb' => round($fileSize / (1024 * 1024), 2),
                'tail_kb' => $tailKb,
                'available_files' => $availableFiles,
                'level_counts' => $levelCounts,
                'items' => $pagedItems,
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => $lastPage,
                    'from' => $total > 0 ? $offset + 1 : 0,
                    'to' => min($offset + $perPage, $total),
                ],
            ],
        ]);
    }

    /**
     * GET /api/v1/system-monitor/audit-trail
     * Paginated login & user access audit trail from login_events.
     */
    public function auditTrail(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = strtolower(trim((string) $request->query('status', 'all')));
        $portalType = trim((string) $request->query('portal_type', ''));
        $perPage = max(10, min(100, (int) $request->query('per_page', 10)));

        $query = LoginEvent::query()
            ->with([
                'user:id,name,email',
                'educationUnit:id,name',
            ])
            ->orderByDesc('created_at');

        if ($status === 'success' || $status === 'failed') {
            $query->where('status', $status);
        }

        if ($portalType !== '' && $portalType !== 'all') {
            $query->where('portal_type', $portalType);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('identifier_used', 'ilike', $like)
                    ->orWhere('ip_address', 'ilike', $like)
                    ->orWhere('failure_reason', 'ilike', $like)
                    ->orWhere('portal_type', 'ilike', $like)
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->where('name', 'ilike', $like)
                            ->orWhere('email', 'ilike', $like);
                    });
            });
        }

        $paginated = $query->paginate($perPage);

        $since24h = now()->subHours(24);
        $summary = [
            'total_24h' => LoginEvent::where('created_at', '>=', $since24h)->count(),
            'success_24h' => LoginEvent::where('created_at', '>=', $since24h)->where('status', 'success')->count(),
            'failed_24h' => LoginEvent::where('created_at', '>=', $since24h)->where('status', 'failed')->count(),
            'unique_users_24h' => LoginEvent::where('created_at', '>=', $since24h)
                ->where('status', 'success')
                ->whereNotNull('user_id')
                ->distinct('user_id')
                ->count('user_id'),
        ];

        $portalTypes = LoginEvent::query()
            ->select('portal_type')
            ->whereNotNull('portal_type')
            ->distinct()
            ->orderBy('portal_type')
            ->pluck('portal_type')
            ->values();

        $items = collect($paginated->items())->map(function (LoginEvent $event) {
            return [
                'id' => $event->id,
                'user_id' => $event->user_id,
                'user_name' => $event->user?->name ?? 'Anonim / Tidak Dikenal',
                'user_email' => $event->user?->email ?? $event->identifier_used,
                'unit_name' => $event->educationUnit?->name ?? 'Lintas Unit / Pusat',
                'portal_type' => $event->portal_type ?? 'web',
                'identifier_used' => $event->identifier_used,
                'login_method' => $event->login_method ?? 'password',
                'status' => $event->status,
                'failure_reason' => $event->failure_reason,
                'ip_address' => $event->ip_address,
                'user_agent' => $event->user_agent,
                'created_at' => $event->created_at?->toIso8601String(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Riwayat audit aktivitas pengguna berhasil dimuat.',
            'data' => [
                'summary' => $summary,
                'portal_types' => $portalTypes,
                'items' => $items,
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                    'last_page' => $paginated->lastPage(),
                    'from' => $paginated->firstItem() ?? 0,
                    'to' => $paginated->lastItem() ?? 0,
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/system-monitor/actions/clear-cache
     * Safely clear application & config cache.
     */
    public function clearCache(Request $request): JsonResponse
    {
        try {
            Artisan::call('cache:clear');
            $cacheOutput = trim(Artisan::output());
            Artisan::call('view:clear');
            $viewOutput = trim(Artisan::output());

            Log::info('SystemMonitor: Cache aplikasi dibersihkan oleh Super Admin.', [
                'actor_id' => $request->user()?->id,
                'actor_email' => $request->user()?->email,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Cache aplikasi dan tampilan berhasil dibersihkan.',
                'data' => [
                    'cache_output' => $cacheOutput,
                    'view_output' => $viewOutput,
                    'executed_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('SystemMonitor: Gagal membersihkan cache.', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membersihkan cache: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/system-monitor/actions/retry-failed-jobs
     * Safely retry a specific failed job UUID or all failed jobs.
     */
    public function retryFailedJobs(Request $request): JsonResponse
    {
        $jobId = trim((string) $request->input('job_id', 'all'));
        if ($jobId === '') {
            $jobId = 'all';
        }

        try {
            $beforeCount = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

            if ($beforeCount === 0) {
                return response()->json([
                    'success' => true,
                    'message' => 'Tidak ada antrean gagal (failed_jobs) untuk dijalankan ulang.',
                    'data' => [
                        'before_count' => 0,
                        'after_count' => 0,
                    ],
                ]);
            }

            Artisan::call('queue:retry', ['id' => [$jobId]]);
            $output = trim(Artisan::output());
            $afterCount = DB::table('failed_jobs')->count();

            Log::info('SystemMonitor: Retry failed_jobs dijalankan oleh Super Admin.', [
                'actor_id' => $request->user()?->id,
                'job_id' => $jobId,
                'before_count' => $beforeCount,
                'after_count' => $afterCount,
            ]);

            return response()->json([
                'success' => true,
                'message' => $jobId === 'all'
                    ? 'Seluruh antrean gagal berhasil dimasukkan kembali ke queue.'
                    : 'Job gagal berhasil dimasukkan kembali ke queue.',
                'data' => [
                    'job_id' => $jobId,
                    'before_count' => $beforeCount,
                    'after_count' => $afterCount,
                    'output' => $output,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('SystemMonitor: Gagal retry failed_jobs.', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menjalankan ulang job: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function checkDatabase(): array
    {
        $start = microtime(true);
        try {
            DB::select('SELECT 1');
            $latency = round((microtime(true) - $start) * 1000, 1);
            $connection = config('database.default');
            $driver = config("database.connections.{$connection}.driver", $connection);
            $databaseName = config("database.connections.{$connection}.database");

            $activeConnections = null;
            if ($driver === 'pgsql') {
                try {
                    $row = DB::selectOne('SELECT count(*)::int AS total FROM pg_stat_activity WHERE datname = current_database()');
                    $activeConnections = $row?->total;
                } catch (Throwable) {
                    $activeConnections = null;
                }
            }

            return [
                'key' => 'database',
                'name' => 'Database Utama',
                'status' => $latency > 500 ? 'warning' : 'healthy',
                'latency_ms' => $latency,
                'summary' => strtoupper((string) $driver) . " • {$latency} ms",
                'details' => [
                    'connection' => $connection,
                    'driver' => $driver,
                    'database' => $databaseName,
                    'active_connections' => $activeConnections,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'key' => 'database',
                'name' => 'Database Utama',
                'status' => 'error',
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
                'summary' => 'Koneksi gagal: ' . $e->getMessage(),
                'details' => [
                    'error' => $e->getMessage(),
                ],
            ];
        }
    }

    private function checkCache(): array
    {
        $start = microtime(true);
        $driver = (string) config('cache.default', 'database');
        $probeKey = 'simsit:system-monitor:probe:' . uniqid('', true);

        try {
            Cache::put($probeKey, 'ok', 15);
            $val = Cache::get($probeKey);
            Cache::forget($probeKey);
            $latency = round((microtime(true) - $start) * 1000, 1);

            $ok = $val === 'ok';

            return [
                'key' => 'cache',
                'name' => 'Layanan Cache',
                'status' => $ok ? 'healthy' : 'warning',
                'latency_ms' => $latency,
                'summary' => strtoupper($driver) . " • {$latency} ms",
                'details' => [
                    'driver' => $driver,
                    'probe_ok' => $ok,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'key' => 'cache',
                'name' => 'Layanan Cache',
                'status' => 'error',
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
                'summary' => 'Probe cache gagal: ' . $e->getMessage(),
                'details' => [
                    'driver' => $driver,
                    'error' => $e->getMessage(),
                ],
            ];
        }
    }

    private function checkQueue(): array
    {
        $driver = (string) config('queue.default', 'database');
        try {
            $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
            $failedJobsCount = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

            $recentFailed = [];
            if ($failedJobsCount > 0 && Schema::hasTable('failed_jobs')) {
                $rows = DB::table('failed_jobs')
                    ->select('id', 'uuid', 'connection', 'queue', 'exception', 'failed_at')
                    ->orderByDesc('failed_at')
                    ->limit(10)
                    ->get();

                $recentFailed = $rows->map(function ($row) {
                    $firstLine = strtok((string) $row->exception, "\n") ?: 'Exception tidak tersedia';
                    return [
                        'id' => $row->id,
                        'uuid' => $row->uuid,
                        'connection' => $row->connection,
                        'queue' => $row->queue,
                        'exception_summary' => mb_substr($firstLine, 0, 240),
                        'failed_at' => $row->failed_at,
                    ];
                })->values()->all();
            }

            $status = $failedJobsCount > 0 ? 'warning' : 'healthy';

            return [
                'key' => 'queue',
                'name' => 'Antrean Background (Queue)',
                'status' => $status,
                'latency_ms' => null,
                'summary' => "{$pendingJobs} menunggu • {$failedJobsCount} gagal",
                'details' => [
                    'driver' => $driver,
                    'pending_jobs' => $pendingJobs,
                    'failed_jobs' => $failedJobsCount,
                    'recent_failed' => $recentFailed,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'key' => 'queue',
                'name' => 'Antrean Background (Queue)',
                'status' => 'error',
                'latency_ms' => null,
                'summary' => 'Gagal membaca tabel antrean',
                'details' => [
                    'driver' => $driver,
                    'pending_jobs' => 0,
                    'failed_jobs' => 0,
                    'recent_failed' => [],
                    'error' => $e->getMessage(),
                ],
            ];
        }
    }

    private function checkWebsocket(): array
    {
        $broadcastDriver = strtolower((string) config('broadcasting.default', 'null'));
        if (in_array($broadcastDriver, ['null', 'log', ''], true)) {
            return [
                'key' => 'websocket',
                'name' => 'Realtime WebSocket',
                'status' => 'healthy',
                'latency_ms' => null,
                'summary' => "Nonaktif sesuai konfigurasi (driver: {$broadcastDriver})",
                'details' => [
                    'driver' => $broadcastDriver ?: 'null',
                    'connected' => false,
                ],
            ];
        }

        $host = (string) env('WS_HEALTH_HOST', '127.0.0.1');
        $port = (int) env('WS_PORT', 6001);
        $start = microtime(true);

        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, 0.5);
        $latency = round((microtime(true) - $start) * 1000, 1);

        if ($socket) {
            fclose($socket);
            return [
                'key' => 'websocket',
                'name' => 'Realtime WebSocket',
                'status' => 'healthy',
                'latency_ms' => $latency,
                'summary' => "Aktif di {$host}:{$port} • {$latency} ms",
                'details' => [
                    'host' => $host,
                    'port' => $port,
                    'connected' => true,
                ],
            ];
        }

        return [
            'key' => 'websocket',
            'name' => 'Realtime WebSocket',
            'status' => 'warning',
            'latency_ms' => $latency,
            'summary' => "Port {$port} tidak merespons (offline)",
            'details' => [
                'host' => $host,
                'port' => $port,
                'connected' => false,
                'error' => $errstr ?: 'Connection refused',
            ],
        ];
    }

    private function checkSipdei(): array
    {
        $provider = (string) config('services.sipdei.provider', 'http');
        $baseUrl = (string) config('services.sipdei.base_url', '');
        $apiKeyConfigured = ! empty(config('services.sipdei.api_key'));
        $webhookSecretConfigured = ! empty(config('services.sipdei.webhook_secret'));
        $portalSyncEnabled = (bool) config('services.sipdei.portal_sync_enabled', true);

        $status = 'healthy';
        if ($provider === 'http' && ! $apiKeyConfigured) {
            $status = 'warning';
        }

        $modeLabel = $provider === 'http' ? 'Live HTTP' : strtoupper($provider);

        return [
            'key' => 'sipdei',
            'name' => 'Integrasi Keuangan SIPDEI',
            'status' => $status,
            'latency_ms' => null,
            'summary' => "{$modeLabel} • Sync " . ($portalSyncEnabled ? 'Aktif' : 'Nonaktif'),
            'details' => [
                'provider' => $provider,
                'base_url' => $baseUrl,
                'portal_sync_enabled' => $portalSyncEnabled,
                'api_key_configured' => $apiKeyConfigured,
                'webhook_secret_configured' => $webhookSecretConfigured,
                'cache_ttl_seconds' => (int) config('services.sipdei.cache_ttl', 600),
                'sync_batch_limit' => (int) config('services.sipdei.sync_batch_limit', 150),
            ],
        ];
    }

    private function inspectScheduler(): array
    {
        $tasks = [];
        try {
            // Ensure console kernel schedule definitions are loaded
            $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();

            $schedule = app(Schedule::class);
            $events = $schedule->events();

            foreach ($events as $event) {
                $rawCommand = (string) ($event->command ?? $event->description ?? 'Closure Task');
                $cleanCommand = $this->cleanArtisanCommand($rawCommand);
                $expression = (string) $event->expression;
                $tz = (string) ($event->timezone ?: config('app.timezone', 'Asia/Jakarta'));

                $nextRunAt = null;
                $nextRunHuman = null;
                try {
                    $cron = new CronExpression($expression);
                    $nextDate = Carbon::instance($cron->getNextRunDate(now($tz), 0, false, $tz));
                    $nextRunAt = $nextDate->toIso8601String();
                    $nextRunHuman = $nextDate->locale('id')->diffForHumans();
                } catch (Throwable) {
                    $nextRunAt = null;
                }

                $tasks[] = [
                    'command' => $cleanCommand,
                    'expression' => $expression,
                    'timezone' => $tz,
                    'next_run_at' => $nextRunAt,
                    'next_run_human' => $nextRunHuman,
                    'without_overlapping' => (bool) ($event->withoutOverlapping ?? false),
                    'description' => $event->description ?: null,
                ];
            }

            usort($tasks, fn ($a, $b) => strcmp((string) ($a['next_run_at'] ?? '9999'), (string) ($b['next_run_at'] ?? '9999')));
        } catch (Throwable $e) {
            Log::warning('SystemMonitor: Gagal membaca daftar jadwal Artisan.', ['error' => $e->getMessage()]);
        }

        return [
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
            'tasks' => $tasks,
        ];
    }

    private function inspectSystemAndDeploy(): array
    {
        // Migration status
        $migrationFiles = collect(File::glob(database_path('migrations/*.php')))
            ->map(fn ($path) => pathinfo($path, PATHINFO_FILENAME))
            ->values();

        $ranMigrations = Schema::hasTable('migrations')
            ? DB::table('migrations')->orderByDesc('batch')->orderByDesc('id')->get()
            : collect();

        $ranNames = $ranMigrations->pluck('migration')->all();
        $pendingMigrations = $migrationFiles
            ->reject(fn ($name) => in_array($name, $ranNames, true))
            ->values()
            ->all();

        $latestExecuted = $ranMigrations->take(10)->map(fn ($row) => [
            'migration' => $row->migration,
            'batch' => (int) $row->batch,
        ])->values()->all();

        // Git info (safe read, no crash if .git is absent in shared hosting)
        $git = $this->readGitMetadata();

        return [
            'app_name' => (string) config('app.name', 'SIMSIT'),
            'app_env' => (string) config('app.env', 'production'),
            'app_debug' => (bool) config('app.debug', false),
            'app_url' => (string) config('app.url', ''),
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'server_time' => now()->toIso8601String(),
            'git' => $git,
            'migrations' => [
                'total_files' => $migrationFiles->count(),
                'executed_count' => count($ranNames),
                'pending_count' => count($pendingMigrations),
                'pending' => $pendingMigrations,
                'latest_executed' => $latestExecuted,
            ],
        ];
    }

    private function readGitMetadata(): array
    {
        $repoRoot = realpath(base_path('..')) ?: base_path();
        $headFile = $repoRoot . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR . 'HEAD';

        if (! File::exists($headFile)) {
            return [
                'available' => false,
                'branch' => null,
                'commit_short' => null,
                'commit_message' => null,
                'commit_date' => null,
            ];
        }

        $branch = null;
        $commitHash = null;
        $headContent = trim((string) File::get($headFile));

        if (str_starts_with($headContent, 'ref: ')) {
            $ref = trim(substr($headContent, 5));
            $branch = basename($ref);
            $refFile = $repoRoot . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR . $ref;
            if (File::exists($refFile)) {
                $commitHash = trim((string) File::get($refFile));
            }
        } else {
            $commitHash = $headContent;
        }

        $commitMessage = null;
        $commitDate = null;
        try {
            $cmd = 'git -C ' . escapeshellarg($repoRoot) . ' log -1 --format="%h|%s|%cI" 2>/dev/null';
            $out = @shell_exec($cmd);
            if (is_string($out) && trim($out) !== '') {
                $parts = explode('|', trim($out), 3);
                $commitHash = $parts[0] ?? $commitHash;
                $commitMessage = $parts[1] ?? null;
                $commitDate = $parts[2] ?? null;
            }
        } catch (Throwable) {
            // Ignore shell_exec restrictions on shared hosting
        }

        return [
            'available' => true,
            'branch' => $branch,
            'commit_short' => $commitHash ? substr($commitHash, 0, 8) : null,
            'commit_message' => $commitMessage,
            'commit_date' => $commitDate,
        ];
    }

    private function inspectLogFilesSummary(): array
    {
        $logDir = storage_path('logs');
        $files = $this->listLogFiles($logDir);
        $primary = collect($files)->firstWhere('name', 'laravel.log') ?? ($files[0] ?? null);

        return [
            'total_files' => count($files),
            'primary_file' => $primary['name'] ?? 'laravel.log',
            'primary_size_bytes' => $primary['size_bytes'] ?? 0,
            'primary_size_mb' => $primary['size_mb'] ?? 0,
            'primary_updated_at' => $primary['updated_at'] ?? null,
        ];
    }

    private function listLogFiles(string $logDir): array
    {
        if (! File::isDirectory($logDir)) {
            return [];
        }

        return collect(File::glob($logDir . DIRECTORY_SEPARATOR . '*.log'))
            ->map(function (string $path) {
                $size = (int) File::size($path);
                $mtime = (int) File::lastModified($path);
                return [
                    'name' => basename($path),
                    'size_bytes' => $size,
                    'size_mb' => round($size / (1024 * 1024), 2),
                    'updated_at' => Carbon::createFromTimestamp($mtime)->toIso8601String(),
                ];
            })
            ->sortByDesc('updated_at')
            ->values()
            ->all();
    }

    private function readFileTail(string $filePath, int $maxBytes): string
    {
        $handle = @fopen($filePath, 'rb');
        if (! $handle) {
            return '';
        }

        try {
            fseek($handle, 0, SEEK_END);
            $size = ftell($handle);
            if ($size <= 0) {
                return '';
            }

            $readBytes = min($size, $maxBytes);
            fseek($handle, -$readBytes, SEEK_END);
            $content = fread($handle, $readBytes);

            return is_string($content) ? $content : '';
        } finally {
            fclose($handle);
        }
    }

    private function parseLaravelLog(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        $pattern = '/^\[(\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+-]\d{2}:?\d{2}|Z)?)\]\s+([A-Za-z0-9_-]+)\.([A-Z]+):\s(.*)$/';
        $lines = preg_split("/\r\n|\n|\r/", $raw) ?: [];

        $entries = [];
        $current = null;

        foreach ($lines as $line) {
            if (preg_match($pattern, $line, $m)) {
                if ($current !== null) {
                    $entries[] = $this->finalizeLogEntry($current);
                }
                $level = strtoupper($m[3]);
                $current = [
                    'timestamp' => $m[1],
                    'env' => $m[2],
                    'level' => $level,
                    'level_group' => $this->mapLevelGroup($level),
                    'message' => trim($m[4]),
                    'stack_lines' => [],
                ];
            } elseif ($current !== null) {
                // Limit stack trace lines per entry to keep payload fast and compact
                if (count($current['stack_lines']) < 25) {
                    $current['stack_lines'][] = $line;
                }
            }
        }

        if ($current !== null) {
            $entries[] = $this->finalizeLogEntry($current);
        }

        return $entries;
    }

    private function finalizeLogEntry(array $entry): array
    {
        $context = trim(implode("\n", $entry['stack_lines']));
        unset($entry['stack_lines']);
        $entry['id'] = md5($entry['timestamp'] . '|' . $entry['level'] . '|' . mb_substr($entry['message'], 0, 120));
        $entry['context'] = $context;

        return $entry;
    }

    private function mapLevelGroup(string $level): string
    {
        return match ($level) {
            'EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR' => 'ERROR',
            'WARNING', 'NOTICE' => 'WARNING',
            'INFO' => 'INFO',
            default => 'DEBUG',
        };
    }

    private function cleanArtisanCommand(string $raw): string
    {
        if (preg_match("/['\"]?artisan['\"]?\s+(.+)$/", $raw, $m)) {
            return 'php artisan ' . trim($m[1]);
        }

        return trim($raw);
    }
}

