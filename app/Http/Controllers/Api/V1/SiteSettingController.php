<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SiteSettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $setting = SiteSetting::current()->toArray();

        // Keamanan: Cek otorisasi untuk field sensitif (mapbox_token & sipdei_api_key)
        // Pengguna publik/unauthenticated atau role non-admin TIDAK boleh melihat token ini
        $user = auth('sanctum')->user() ?? $request->user();
        if (!$user || !$user->can('sistem.pengaturan')) {
            unset($setting['mapbox_token']);
            unset($setting['sipdei_api_key']);
            unset($setting['sipdei_webhook_secret']);
        }

        // 1. Ambil FAQ portal dari school_settings jika tersedia
        $faqSetting = DB::table('school_settings')->where('setting_key', 'portal_faqs')->first();
        if ($faqSetting && $faqSetting->setting_value !== null) {
            $parsedFaqs = is_string($faqSetting->setting_value) ? json_decode($faqSetting->setting_value, true) : $faqSetting->setting_value;
            if (is_array($parsedFaqs)) {
                $setting['custom_faqs'] = $parsedFaqs;
            }
        }

        // 2. Ambil Panduan portal dari school_settings jika tersedia
        $manualSetting = DB::table('school_settings')->where('setting_key', 'portal_manuals')->first();
        if ($manualSetting && $manualSetting->setting_value !== null) {
            $parsedManuals = is_string($manualSetting->setting_value) ? json_decode($manualSetting->setting_value, true) : $manualSetting->setting_value;
            if (is_array($parsedManuals)) {
                $setting['custom_manuals'] = $parsedManuals;
            }
        }

        // 3. Ambil Kustomisasi Label UI dari school_settings jika tersedia
        $labelsSetting = DB::table('school_settings')->where('setting_key', 'custom_labels')->first();
        if ($labelsSetting && $labelsSetting->setting_value !== null) {
            $parsedLabels = is_string($labelsSetting->setting_value) ? json_decode($labelsSetting->setting_value, true) : $labelsSetting->setting_value;
            if (is_array($parsedLabels)) {
                $setting['custom_labels'] = $parsedLabels;
            }
        }

        // 4. Ambil konfigurasi penguncian portal siswa dari school_settings
        $setting['student_portal_gate'] = \App\Services\ChildPortalGateService::getStudentGateSettings();

        // 5. Ambil konfigurasi operasional & preferensi breadcrumb dari school_settings (dinamis dari DB)
        $setting = array_merge($setting, $this->loadOperationalAndUiSettings());

        return response()->json(['data' => $setting]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $roles = $user?->roles?->pluck('name')->map(fn($r) => strtolower(preg_replace('/[\s_-]+/', '', $r)))->toArray() ?? [];
        $isSuperAdminOrAdmin = in_array('superadmin', $roles) || in_array('admin', $roles) || in_array('administrator', $roles);
        if (!$isSuperAdminOrAdmin) {
            return response()->json([
                'message' => 'Akses ditolak. Pengaturan sistem hanya dapat diubah oleh Super Admin dan Admin.',
            ], 403);
        }

        $data = $request->validate([
            'application_name' => ['required', 'string', 'max:100'],
            'school_name' => ['required', 'string', 'max:150'],
            'logo_text' => ['required', 'string', 'max:20'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'sk_pendirian' => ['nullable', 'string', 'max:100'],
            'motto' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bsi_va_prefix' => ['nullable', 'string', 'max:20'],
            'bsi_va_format' => ['nullable', 'string', 'max:50'],
            'card_rules_student' => ['nullable', 'string'],
            'card_rules_employee' => ['nullable', 'string'],
            'card_footer_motto' => ['nullable', 'string', 'max:255'],
            'header_style' => ['required', Rule::in(['light', 'solid', 'transparent'])],
            'header_sticky' => ['required', 'boolean'],
            'sidebar_style' => ['required', Rule::in(['gradient', 'solid', 'light'])],
            'sidebar_position' => ['required', Rule::in(['left', 'right'])],
            'sidebar_collapsed' => ['required', 'boolean'],
            'template' => ['required', Rule::in(['modern', 'compact', 'comfortable'])],
            'sidebar_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sidebar_accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'body_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'header_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,webp,svg', 'max:512'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],
            'mapbox_token' => ['nullable', 'string', 'max:255'],
            'sipdei_base_url' => ['nullable', 'string', 'max:255'],
            'sipdei_api_key' => ['nullable', 'string'],
            'sipdei_webhook_secret' => ['nullable', 'string'],
            'sipdei_cache_ttl' => ['nullable', 'integer', 'min:10', 'max:86400'],
            'custom_faqs' => ['nullable'],
            'custom_manuals' => ['nullable'],
            'custom_labels' => ['nullable'],
            'student_portal_gate' => ['nullable'],
            'breadcrumb_divider' => ['nullable', Rule::in(['chevron', 'slash', 'dot'])],
            'breadcrumb_show_home' => ['nullable', 'boolean'],
            'tahun_ajaran_aktif' => ['nullable', 'string', 'max:50'],
            'semester_aktif' => ['nullable', Rule::in(['Ganjil', 'Genap'])],
            'jam_masuk_gerbang' => ['nullable', 'string', 'max:10'],
            'jam_pulang_gerbang' => ['nullable', 'string', 'max:10'],
            'toleransi_keterlambatan_menit' => ['nullable', 'integer', 'min:0', 'max:180'],
            'target_tahfizh_bawaan' => ['nullable', 'numeric', 'min:0', 'max:30'],
        ]);

        $customFaqsRaw = $data['custom_faqs'] ?? null;
        $customManualsRaw = $data['custom_manuals'] ?? null;
        $customLabelsRaw = $data['custom_labels'] ?? null;
        $studentPortalGateRaw = $data['student_portal_gate'] ?? null;
        $operationalPayload = [
            'tahun_ajaran_aktif' => $data['tahun_ajaran_aktif'] ?? null,
            'semester_aktif' => $data['semester_aktif'] ?? null,
            'jam_masuk_gerbang' => $data['jam_masuk_gerbang'] ?? null,
            'jam_pulang_gerbang' => $data['jam_pulang_gerbang'] ?? null,
            'toleransi_keterlambatan_menit' => $data['toleransi_keterlambatan_menit'] ?? null,
            'target_tahfizh_bawaan' => $data['target_tahfizh_bawaan'] ?? null,
        ];
        $breadcrumbPayload = [
            'breadcrumb_divider' => $data['breadcrumb_divider'] ?? null,
            'breadcrumb_show_home' => $request->has('breadcrumb_show_home') ? $request->boolean('breadcrumb_show_home') : null,
        ];
        $responseData = [];

        DB::transaction(function () use ($request, $data, $customFaqsRaw, $customManualsRaw, $customLabelsRaw, $studentPortalGateRaw, $operationalPayload, $breadcrumbPayload, &$responseData) {
            $setting = SiteSetting::current();
            $oldData = $setting->only(array_keys($data));

            $this->replaceFile($request, $setting, 'logo', 'logo_path', 'site/logo');
            $this->replaceFile($request, $setting, 'favicon', 'favicon_path', 'site/favicon');

            foreach (['logo', 'favicon'] as $type) {
                if ($request->boolean("remove_{$type}")) {
                    $column = "{$type}_path";
                    if ($setting->{$column}) {
                        Storage::disk('public')->delete($setting->{$column});
                    }
                    $setting->{$column} = null;
                }
            }

            unset(
                $data['logo'],
                $data['favicon'],
                $data['remove_logo'],
                $data['remove_favicon'],
                $data['custom_faqs'],
                $data['custom_manuals'],
                $data['custom_labels'],
                $data['student_portal_gate'],
                $data['breadcrumb_divider'],
                $data['breadcrumb_show_home'],
                $data['tahun_ajaran_aktif'],
                $data['semester_aktif'],
                $data['jam_masuk_gerbang'],
                $data['jam_pulang_gerbang'],
                $data['toleransi_keterlambatan_menit'],
                $data['target_tahfizh_bawaan']
            );

            $setting->fill($data)->save();

            // 1. Simpan custom_faqs jika disertakan
            $faqsSaved = null;
            if ($request->has('custom_faqs')) {
                $faqs = is_string($customFaqsRaw) ? json_decode($customFaqsRaw, true) : $customFaqsRaw;
                if (is_array($faqs)) {
                    if (count($faqs) > 100) {
                        abort(422, 'Jumlah FAQ portal maksimal 100 item.');
                    }
                    $this->saveSchoolSetting('portal_faqs', $faqs, 'Daftar FAQ Portal Resmi SIMSIT');
                    $faqsSaved = $faqs;
                }
            }

            // 2. Simpan custom_manuals jika disertakan
            $manualsSaved = null;
            if ($request->has('custom_manuals')) {
                $manuals = is_string($customManualsRaw) ? json_decode($customManualsRaw, true) : $customManualsRaw;
                if (is_array($manuals)) {
                    if (count($manuals) > 100) {
                        abort(422, 'Jumlah Buku Panduan portal maksimal 100 item.');
                    }
                    $this->saveSchoolSetting('portal_manuals', $manuals, 'Daftar Buku Panduan Pengguna SIMSIT');
                    $manualsSaved = $manuals;
                }
            }

            // 3. Simpan custom_labels jika disertakan
            $labelsSaved = null;
            if ($request->has('custom_labels')) {
                $labels = is_string($customLabelsRaw) ? json_decode($customLabelsRaw, true) : $customLabelsRaw;
                if (is_array($labels)) {
                    $this->saveSchoolSetting('custom_labels', $labels, 'Kustomisasi Label dan Terminologi Antarmuka Sistem');
                    $labelsSaved = $labels;
                }
            }

            // 3b. Simpan student_portal_gate jika disertakan
            if ($request->has('student_portal_gate')) {
                $gateCfg = is_string($studentPortalGateRaw) ? json_decode($studentPortalGateRaw, true) : $studentPortalGateRaw;
                if (is_array($gateCfg)) {
                    $normalizedGate = \App\Services\ChildPortalGateService::normalizeStudentGateSettings($gateCfg);
                    $this->saveSchoolSetting('student_portal_gate', $normalizedGate, 'Konfigurasi Penguncian Menu Portal Siswa Berdasarkan SIPDEI & SPP');
                    \Illuminate\Support\Facades\Cache::forget('student_portal_gate_settings');
                }
            }

            // 3c. Simpan kebijakan operasional (6 field) ke school_settings
            $existingExtras = $this->loadOperationalAndUiSettings();
            $opToSave = [
                'tahun_ajaran_aktif' => $operationalPayload['tahun_ajaran_aktif'] ?? $existingExtras['tahun_ajaran_aktif'],
                'semester_aktif' => $operationalPayload['semester_aktif'] ?? $existingExtras['semester_aktif'],
                'jam_masuk_gerbang' => $operationalPayload['jam_masuk_gerbang'] ?? $existingExtras['jam_masuk_gerbang'],
                'jam_pulang_gerbang' => $operationalPayload['jam_pulang_gerbang'] ?? $existingExtras['jam_pulang_gerbang'],
                'toleransi_keterlambatan_menit' => $operationalPayload['toleransi_keterlambatan_menit'] !== null
                    ? (int) $operationalPayload['toleransi_keterlambatan_menit']
                    : (int) $existingExtras['toleransi_keterlambatan_menit'],
                'target_tahfizh_bawaan' => $operationalPayload['target_tahfizh_bawaan'] !== null
                    ? (string) $operationalPayload['target_tahfizh_bawaan']
                    : (string) $existingExtras['target_tahfizh_bawaan'],
            ];
            $this->saveSchoolSetting('operational_policy', $opToSave, 'Kebijakan Operasional, Absensi Gerbang, dan Target Tahfizh Bawaan');

            // 3d. Simpan preferensi breadcrumb UI (2 field) ke school_settings
            $uiBreadcrumbToSave = [
                'breadcrumb_divider' => $breadcrumbPayload['breadcrumb_divider'] ?? $existingExtras['breadcrumb_divider'],
                'breadcrumb_show_home' => $breadcrumbPayload['breadcrumb_show_home'] !== null
                    ? (bool) $breadcrumbPayload['breadcrumb_show_home']
                    : (bool) $existingExtras['breadcrumb_show_home'],
            ];
            $this->saveSchoolSetting('ui_breadcrumb_preferences', $uiBreadcrumbToSave, 'Preferensi Tampilan Breadcrumb Antarmuka Global');

            // 4. Catat audit trail perubahan konfigurasi (token rahasia disanitasi)
            $this->recordSettingAudit($request, $oldData, $data, [
                'has_faqs_update' => $faqsSaved !== null,
                'faqs_count' => $faqsSaved !== null ? count($faqsSaved) : null,
                'has_manuals_update' => $manualsSaved !== null,
                'manuals_count' => $manualsSaved !== null ? count($manualsSaved) : null,
                'has_labels_update' => $labelsSaved !== null,
            ]);

            $result = $setting->fresh()->toArray();
            $result['student_portal_gate'] = \App\Services\ChildPortalGateService::getStudentGateSettings();
            $result = array_merge($result, $opToSave, $uiBreadcrumbToSave);
            if ($faqsSaved !== null) {
                $result['custom_faqs'] = $faqsSaved;
            } else {
                $faqSetting = DB::table('school_settings')->where('setting_key', 'portal_faqs')->first();
                if ($faqSetting && $faqSetting->setting_value !== null) {
                    $result['custom_faqs'] = is_string($faqSetting->setting_value) ? json_decode($faqSetting->setting_value, true) : $faqSetting->setting_value;
                }
            }

            if ($manualsSaved !== null) {
                $result['custom_manuals'] = $manualsSaved;
            } else {
                $manualSetting = DB::table('school_settings')->where('setting_key', 'portal_manuals')->first();
                if ($manualSetting && $manualSetting->setting_value !== null) {
                    $result['custom_manuals'] = is_string($manualSetting->setting_value) ? json_decode($manualSetting->setting_value, true) : $manualSetting->setting_value;
                }
            }

            if ($labelsSaved !== null) {
                $result['custom_labels'] = $labelsSaved;
            } else {
                $labelsSetting = DB::table('school_settings')->where('setting_key', 'custom_labels')->first();
                if ($labelsSetting && $labelsSetting->setting_value !== null) {
                    $result['custom_labels'] = is_string($labelsSetting->setting_value) ? json_decode($labelsSetting->setting_value, true) : $labelsSetting->setting_value;
                }
            }

            $responseData = $result;
        });

        return response()->json([
            'message' => 'Pengaturan situs berhasil disimpan.',
            'data' => $responseData,
        ]);
    }

    private function replaceFile(Request $request, SiteSetting $setting, string $input, string $column, string $directory): void
    {
        if (! $request->hasFile($input)) {
            return;
        }

        if ($setting->{$column}) {
            Storage::disk('public')->delete($setting->{$column});
        }

        $setting->{$column} = $request->file($input)->store($directory, 'public');
    }

    private function loadOperationalAndUiSettings(): array
    {
        $activeYearName = DB::table('academic_years')
            ->where('is_active', true)
            ->value('name') ?: (now()->year . '/' . (now()->year + 1));

        $defaults = [
            'tahun_ajaran_aktif' => $activeYearName,
            'semester_aktif' => 'Ganjil',
            'jam_masuk_gerbang' => '07:15',
            'jam_pulang_gerbang' => '15:30',
            'toleransi_keterlambatan_menit' => 15,
            'target_tahfizh_bawaan' => '1.0',
            'breadcrumb_divider' => 'chevron',
            'breadcrumb_show_home' => true,
        ];

        $opRow = DB::table('school_settings')->where('setting_key', 'operational_policy')->first();
        if ($opRow && $opRow->setting_value !== null) {
            $parsed = is_string($opRow->setting_value) ? json_decode($opRow->setting_value, true) : $opRow->setting_value;
            if (is_array($parsed)) {
                foreach (['tahun_ajaran_aktif', 'semester_aktif', 'jam_masuk_gerbang', 'jam_pulang_gerbang', 'toleransi_keterlambatan_menit', 'target_tahfizh_bawaan'] as $k) {
                    if (array_key_exists($k, $parsed) && $parsed[$k] !== null && $parsed[$k] !== '') {
                        $defaults[$k] = $parsed[$k];
                    }
                }
            }
        }

        $bcRow = DB::table('school_settings')->where('setting_key', 'ui_breadcrumb_preferences')->first();
        if ($bcRow && $bcRow->setting_value !== null) {
            $parsed = is_string($bcRow->setting_value) ? json_decode($bcRow->setting_value, true) : $bcRow->setting_value;
            if (is_array($parsed)) {
                if (!empty($parsed['breadcrumb_divider'])) {
                    $defaults['breadcrumb_divider'] = $parsed['breadcrumb_divider'];
                }
                if (array_key_exists('breadcrumb_show_home', $parsed)) {
                    $defaults['breadcrumb_show_home'] = (bool) $parsed['breadcrumb_show_home'];
                }
            }
        }

        return $defaults;
    }

    private function saveSchoolSetting(string $key, array $value, ?string $description = null): void
    {
        $encoded = json_encode($value);
        $existing = DB::table('school_settings')->where('setting_key', $key)->first();
        if ($existing) {
            DB::table('school_settings')->where('id', $existing->id)->update([
                'setting_value' => $encoded,
                'description' => $description ?? $existing->description,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('school_settings')->insert([
                'id' => (string) Str::uuid(),
                'setting_key' => $key,
                'setting_value' => $encoded,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function recordSettingAudit(Request $request, array $oldValues, array $newValues, array $extra = []): void
    {
        $changes = [];
        $changedKeys = [];

        foreach ($newValues as $key => $newVal) {
            $oldVal = $oldValues[$key] ?? null;
            if ($oldVal != $newVal) {
                $changedKeys[] = $key;
                if ($key === 'mapbox_token') {
                    $changes[$key] = [
                        'old' => !empty($oldVal) ? '[REDACTED]' : null,
                        'new' => !empty($newVal) ? '[REDACTED]' : null,
                    ];
                } else {
                    $changes[$key] = [
                        'old' => $oldVal,
                        'new' => $newVal,
                    ];
                }
            }
        }

        $user = $request->user();
        $auditEntry = [
            'id' => (string) Str::uuid(),
            'action' => 'update_site_settings',
            'actor_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Administrator',
            'actor_email' => $user?->email,
            'actor_role' => $user?->roles?->pluck('name')->first() ?? 'Admin',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'timestamp' => app(\App\Services\Simulation\SimulationClockService::class)->realNow()->toIso8601String(),
            'changed_fields' => $changedKeys,
            'changes' => $changes,
            'extra' => $extra,
        ];

        // 1. Structured log Laravel (token rahasia sudah disanitasi)
        Log::info('Pengaturan Situs diperbarui oleh ' . ($user?->name ?? 'Admin'), $auditEntry);

        // 2. Simpan ke capped log di school_settings (50 entri terbaru) dengan lockForUpdate
        $logRow = DB::table('school_settings')
            ->where('setting_key', 'settings_audit_log')
            ->lockForUpdate()
            ->first();

        $logs = [];
        if ($logRow && !empty($logRow->setting_value)) {
            $logs = is_string($logRow->setting_value) ? json_decode($logRow->setting_value, true) : $logRow->setting_value;
            if (!is_array($logs)) {
                $logs = [];
            }
        }
        array_unshift($logs, $auditEntry);
        $logs = array_slice($logs, 0, 50);
        $this->saveSchoolSetting('settings_audit_log', $logs, 'Histori Audit Perubahan Pengaturan Global');
    }
}
