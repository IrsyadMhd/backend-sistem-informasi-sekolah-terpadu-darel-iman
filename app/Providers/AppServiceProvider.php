<?php

namespace App\Providers;

use App\Models\MutabaahAgendaItem;
use App\Models\MutabaahCategory;
use App\Models\MutabaahSupervisorAssignment;
use App\Models\MutabaahTemplate;
use App\Models\MutabaahTemplateAssignment;
use App\Models\PersonalAccessToken;
use App\Policies\MutabaahPolicy;
use App\Repositories\Contracts\CapaianPembelajaranRepositoryInterface;
use App\Repositories\Contracts\ClassRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\JenisUnitPendidikanRepositoryInterface;
use App\Repositories\Contracts\KelasRepositoryInterface;
use App\Repositories\Contracts\LmsAktivitasBelajarRepositoryInterface;
use App\Repositories\Contracts\LmsBankSoalRepositoryInterface;
use App\Repositories\Contracts\LmsDiskusiRepositoryInterface;
use App\Repositories\Contracts\LmsKisiKisiRepositoryInterface;
use App\Repositories\Contracts\LmsMateriRepositoryInterface;
use App\Repositories\Contracts\LmsMediaRepositoryInterface;
use App\Repositories\Contracts\LmsModulAjarRepositoryInterface;
use App\Repositories\Contracts\LmsPengumpulanTugasRepositoryInterface;
use App\Repositories\Contracts\LmsPenilaianRepositoryInterface;
use App\Repositories\Contracts\LmsPenugasanRepositoryInterface;
use App\Repositories\Contracts\LmsPresensiRepositoryInterface;
use App\Repositories\Contracts\LmsRaporRepositoryInterface;
use App\Repositories\Contracts\LmsReferensiRepositoryInterface;
use App\Repositories\Contracts\LmsUjianRepositoryInterface;
use App\Repositories\Contracts\MasterKurikulumRepositoryInterface;
use App\Repositories\Contracts\ModulSemesterRepositoryInterface;
use App\Repositories\Contracts\MutabaahRepositoryInterface;
use App\Repositories\Contracts\StudentRepositoryInterface;
use App\Repositories\Contracts\SubjectRepositoryInterface;
use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use App\Policies\CentralCalendarPolicy;
use App\Repositories\Contracts\CentralCalendarRepositoryInterface;
use App\Repositories\Contracts\SemesterRepositoryInterface;
use App\Repositories\Contracts\TahunAjaranRepositoryInterface;
use App\Repositories\Contracts\TeacherRepositoryInterface;
use App\Repositories\Contracts\TujuanPembelajaranRepositoryInterface;
use App\Repositories\Eloquent\CapaianPembelajaranRepository;
use App\Repositories\Eloquent\ClassRepository;
use App\Repositories\Eloquent\EmployeeRepository;
use App\Repositories\Eloquent\JenisUnitPendidikanRepository;
use App\Repositories\Eloquent\KelasRepository;
use App\Repositories\Eloquent\LmsAktivitasBelajarRepository;
use App\Repositories\Eloquent\LmsBankSoalRepository;
use App\Repositories\Eloquent\LmsDiskusiRepository;
use App\Repositories\Eloquent\LmsKisiKisiRepository;
use App\Repositories\Eloquent\LmsMateriRepository;
use App\Repositories\Eloquent\LmsMediaRepository;
use App\Repositories\Eloquent\LmsModulAjarRepository;
use App\Repositories\Eloquent\LmsPengumpulanTugasRepository;
use App\Repositories\Eloquent\LmsPenilaianRepository;
use App\Repositories\Eloquent\LmsPenugasanRepository;
use App\Repositories\Eloquent\LmsPresensiRepository;
use App\Repositories\Eloquent\LmsRaporRepository;
use App\Repositories\Eloquent\LmsReferensiRepository;
use App\Repositories\Eloquent\LmsUjianRepository;
use App\Repositories\Eloquent\MasterKurikulumRepository;
use App\Repositories\Eloquent\ModulSemesterRepository;
use App\Repositories\Eloquent\MutabaahRepository;
use App\Repositories\Eloquent\StudentRepository;
use App\Repositories\Eloquent\SubjectRepository;
use App\Repositories\Eloquent\CentralCalendarRepository;
use App\Repositories\Eloquent\SemesterRepository;
use App\Repositories\Eloquent\TahunAjaranRepository;
use App\Repositories\Eloquent\TeacherRepository;
use App\Repositories\Eloquent\TujuanPembelajaranRepository;
use App\Support\RoleName;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(StudentRepositoryInterface::class, StudentRepository::class);
        $this->app->bind(TeacherRepositoryInterface::class, TeacherRepository::class);
        $this->app->bind(ClassRepositoryInterface::class, ClassRepository::class);
        $this->app->bind(EmployeeRepositoryInterface::class, EmployeeRepository::class);
        $this->app->bind(KelasRepositoryInterface::class, KelasRepository::class);
        $this->app->bind(JenisUnitPendidikanRepositoryInterface::class, JenisUnitPendidikanRepository::class);
        $this->app->bind(SubjectRepositoryInterface::class, SubjectRepository::class);
        $this->app->bind(TahunAjaranRepositoryInterface::class, TahunAjaranRepository::class);
        $this->app->bind(SemesterRepositoryInterface::class, SemesterRepository::class);
        $this->app->bind(CentralCalendarRepositoryInterface::class, CentralCalendarRepository::class);
        $this->app->bind(ModulSemesterRepositoryInterface::class, ModulSemesterRepository::class);
        $this->app->bind(MasterKurikulumRepositoryInterface::class, MasterKurikulumRepository::class);
        $this->app->bind(LmsModulAjarRepositoryInterface::class, LmsModulAjarRepository::class);
        $this->app->bind(TujuanPembelajaranRepositoryInterface::class, TujuanPembelajaranRepository::class);
        $this->app->bind(LmsMateriRepositoryInterface::class, LmsMateriRepository::class);
        $this->app->bind(LmsMediaRepositoryInterface::class, LmsMediaRepository::class);
        $this->app->bind(LmsReferensiRepositoryInterface::class, LmsReferensiRepository::class);
        $this->app->bind(LmsAktivitasBelajarRepositoryInterface::class, LmsAktivitasBelajarRepository::class);
        $this->app->bind(LmsDiskusiRepositoryInterface::class, LmsDiskusiRepository::class);
        $this->app->bind(LmsPenugasanRepositoryInterface::class, LmsPenugasanRepository::class);
        $this->app->bind(LmsPengumpulanTugasRepositoryInterface::class, LmsPengumpulanTugasRepository::class);
        $this->app->bind(LmsPresensiRepositoryInterface::class, LmsPresensiRepository::class);
        $this->app->bind(LmsKisiKisiRepositoryInterface::class, LmsKisiKisiRepository::class);
        $this->app->bind(LmsBankSoalRepositoryInterface::class, LmsBankSoalRepository::class);
        $this->app->bind(LmsUjianRepositoryInterface::class, LmsUjianRepository::class);
        $this->app->bind(LmsPenilaianRepositoryInterface::class, LmsPenilaianRepository::class);
        $this->app->bind(CapaianPembelajaranRepositoryInterface::class, CapaianPembelajaranRepository::class);
        $this->app->bind(LmsRaporRepositoryInterface::class, LmsRaporRepository::class);
        $this->app->bind(MutabaahRepositoryInterface::class, MutabaahRepository::class);

        $this->app->bind(\App\Contracts\SipdeiProviderInterface::class, function () {
            $provider = strtolower((string) config('services.sipdei.provider', 'http'));
            if ($provider === 'json') {
                if (! app()->environment('simulation')) {
                    throw new \RuntimeException('SIPDEI JSON provider is strictly forbidden outside simulation environment.');
                }
                return new \App\Services\SipdeiSimulationJsonProvider();
            }
            if ($provider === 'http') {
                return new \App\Services\SipdeiBillingService();
            }
            throw new \RuntimeException("Invalid SIPDEI provider configuration: [{$provider}].");
        });

        $this->app->extend(\Illuminate\Cache\RateLimiter::class, function ($limiter, $app) {
            return new \App\Support\RealTimeRateLimiter(
                $app->make('cache')->driver($app['config']->get('cache.limiter'))
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Global authorization bypass untuk Super Admin
        Gate::before(function (\App\Models\User $user, string $ability) {
            return RoleName::userHasAny($user, ['Super Admin']) ? true : null;
        });

        // Slow Query Automatic Alert Warning Log (>500ms)
        \Illuminate\Support\Facades\DB::whenQueryingForLongerThan(500, function (\Illuminate\Database\Connection $connection, \Illuminate\Database\Events\QueryExecuted $event) {
            \Illuminate\Support\Facades\Log::warning("Slow DB Query ({$event->time}ms): {$event->sql}");
        });

        foreach ([
            MutabaahCategory::class,
            MutabaahAgendaItem::class,
            MutabaahTemplate::class,
            MutabaahTemplateAssignment::class,
            MutabaahSupervisorAssignment::class,
        ] as $model) {
            Gate::policy($model, MutabaahPolicy::class);
        }

        Gate::policy(AcademicCalendarPeriod::class, CentralCalendarPolicy::class);
        Gate::policy(AcademicCalendarEvent::class, CentralCalendarPolicy::class);

        if ($this->app->environment('simulation')) {
            $clock = app(\App\Services\Simulation\SimulationClockService::class);

            \Illuminate\Support\Facades\Queue::before(function () use ($clock) {
                $clock->applyToCarbon();
            });
            \Illuminate\Support\Facades\Queue::after(function () use ($clock) {
                $clock->clearFromCarbon();
            });

            // Konsistensi waktu simulasi untuk Scheduler & Artisan Commands (termasuk nested commands)
            $commandDepth = 0;
            \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\CommandStarting::class, function ($event) use ($clock, &$commandDepth) {
                if ($event->command === 'simulation:clock') {
                    return;
                }
                if ($commandDepth === 0) {
                    $clock->applyToCarbon();
                }
                $commandDepth++;
            });
            \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\CommandFinished::class, function ($event) use ($clock, &$commandDepth) {
                if ($event->command === 'simulation:clock') {
                    return;
                }
                $commandDepth = max(0, $commandDepth - 1);
                if ($commandDepth === 0) {
                    $clock->clearFromCarbon();
                }
            });

            // Pisahkan waktu keamanan: PersonalAccessToken.last_used_at tetap memakai waktu nyata
            PersonalAccessToken::saving(function (PersonalAccessToken $token) use ($clock) {
                if ($clock->isEnabled()) {
                    $real = $clock->realNow();
                    if ($token->isDirty('last_used_at') && $token->last_used_at !== null) {
                        $token->last_used_at = $real;
                    }
                    $token->updated_at = $real;
                    if (! $token->exists) {
                        $token->created_at = $real;
                    }
                }
            });
        }
    }
}
