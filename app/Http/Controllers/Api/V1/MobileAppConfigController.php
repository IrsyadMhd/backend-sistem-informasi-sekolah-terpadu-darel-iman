<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MobileAppConfig;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MobileAppConfigController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $setting = MobileAppConfig::android();

        abort_unless($setting->is_published, 404);

        $etag = '"android-config-'.$setting->version.'-'.substr(md5($request->getSchemeAndHttpHost()), 0, 6).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)->header('ETag', $etag);
        }

        return response()->json(['data' => $this->payload($setting, $request)])
            ->header('Cache-Control', 'no-cache, must-revalidate')
            ->header('ETag', $etag);
    }

    /**
     * Serve public branding/logo media via Laravel API so images work reliably
     * on local and staging/production regardless of web-server /storage symlink rules.
     */
    public function serveBrandingMedia(string $path)
    {
        $cleanPath = ltrim(str_replace('\\', '/', $path), '/');
        if ($cleanPath === '' || str_contains($cleanPath, '..')) {
            abort(404);
        }

        $allowedPrefixes = ['site/', 'mobile-config/', 'branding/'];
        $isAllowed = false;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($cleanPath, $prefix)) {
                $isAllowed = true;
                break;
            }
        }
        abort_unless($isAllowed, 404);
        abort_unless(Storage::disk('public')->exists($cleanPath), 404);

        return Storage::disk('public')->response($cleanPath, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function adminShow(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload(MobileAppConfig::android(), $request)]);
    }

    public function update(Request $request): JsonResponse
    {
        if (is_array($request->input('onboarding.slides'))) {
            $onboardingInput = $request->input('onboarding');
            $onboardingInput['slides'] = $this->normalizeOnboardingSlides($onboardingInput['slides']);
            $request->merge(['onboarding' => $onboardingInput]);
        }

        $validated = $request->validate($this->rules());
        $setting = MobileAppConfig::android();
        $currentConfig = $setting->config ?? MobileAppConfig::defaults();

        $mergedConfig = $currentConfig;
        foreach ($validated as $key => $value) {
            if (is_array($value) && isset($mergedConfig[$key]) && is_array($mergedConfig[$key])) {
                if (array_is_list($value)) {
                    $mergedConfig[$key] = $value;
                } else {
                    $mergedConfig[$key] = array_replace_recursive($mergedConfig[$key], $value);
                }
            } else {
                $mergedConfig[$key] = $value;
            }
        }

        if (isset($validated['onboarding']['slides']) && is_array($validated['onboarding']['slides'])) {
            $mergedConfig['onboarding']['slides'] = $this->normalizeOnboardingSlides(
                $validated['onboarding']['slides'],
                $mergedConfig['media_paths'] ?? [],
                $request,
            );
        }

        $setting->update([
            'config' => $mergedConfig,
            'version' => $setting->version + 1,
            'is_published' => true,
            'published_at' => now(),
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => 'Konfigurasi tampilan Android berhasil dipublikasikan.',
            'data' => $this->payload($setting->fresh(), $request),
        ]);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $type = $request->input('type');
        $isBanner = $type === 'login_banner';
        $isOnboarding = (bool) preg_match('/^onboarding_([1-3])$/', $type, $matches);

        $rules = [
            'type' => ['required', Rule::in(['logo_header', 'logo_login', 'logo_footer', 'login_banner', 'onboarding_1', 'onboarding_2', 'onboarding_3'])],
            'file' => [
                'required',
                'file',
                'image',
                ($isBanner || $isOnboarding) ? 'mimes:png,jpg,jpeg,webp' : 'mimes:png,jpg,jpeg,webp,svg',
                ($isBanner || $isOnboarding) ? 'max:4096' : 'max:2048',
            ],
        ];

        $request->validate($rules);

        $setting = MobileAppConfig::android();
        $config = $setting->config ?? MobileAppConfig::defaults();

        $oldPath = $config['media_paths'][$type] ?? null;

        // Store new asset in public disk under mobile-config/{type}
        $newPath = $request->file('file')->store("mobile-config/{$type}", 'public');
        $newUrl = $request->getSchemeAndHttpHost().'/storage/'.ltrim($newPath, '/');

        if ($isOnboarding) {
            $idx = ((int) $matches[1]) - 1;
            if (!isset($config['onboarding']['slides']) || !is_array($config['onboarding']['slides'])) {
                $config['onboarding'] = MobileAppConfig::defaults()['onboarding'];
            }
            $config['onboarding']['slides'][$idx]['image_url'] = $newUrl;
            $config['onboarding']['slides'] = $this->normalizeOnboardingSlides($config['onboarding']['slides']);
        } elseif ($isBanner) {
            $config['theme']['login_banner_url'] = $newUrl;
        } else {
            $config['branding']["{$type}_url"] = $newUrl;
        }

        if (!isset($config['media_paths']) || !is_array($config['media_paths'])) {
            $config['media_paths'] = [];
        }
        $config['media_paths'][$type] = $newPath;

        $setting->update([
            'config' => $config,
            'version' => $setting->version + 1,
            'is_published' => true,
            'published_at' => now(),
            'updated_by' => $request->user()?->id,
        ]);

        // Safely delete previous asset only if it belongs to mobile-config namespace
        if ($oldPath && $oldPath !== $newPath && str_starts_with($oldPath, 'mobile-config/') && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'message' => 'Asset mobile berhasil diunggah dan dipublikasikan.',
            'data' => $this->payload($setting->fresh(), $request),
        ]);
    }

    public function deleteMedia(Request $request, string $type): JsonResponse
    {
        if (!in_array($type, ['logo_header', 'logo_login', 'logo_footer', 'login_banner', 'onboarding_1', 'onboarding_2', 'onboarding_3'])) {
            return response()->json(['message' => 'Tipe asset tidak valid.'], 422);
        }

        $setting = MobileAppConfig::android();
        $config = $setting->config ?? MobileAppConfig::defaults();

        $oldPath = $config['media_paths'][$type] ?? null;

        if (preg_match('/^onboarding_([1-3])$/', $type, $matches)) {
            $idx = ((int) $matches[1]) - 1;
            if (isset($config['onboarding']['slides'][$idx])) {
                $config['onboarding']['slides'][$idx]['image_url'] = null;
            }
        } elseif ($type === 'login_banner') {
            $config['theme']['login_banner_url'] = null;
        } else {
            $config['branding']["{$type}_url"] = null;
        }
        if (isset($config['media_paths'][$type])) {
            unset($config['media_paths'][$type]);
        }

        $setting->update([
            'config' => $config,
            'version' => $setting->version + 1,
            'is_published' => true,
            'published_at' => now(),
            'updated_by' => $request->user()?->id,
        ]);

        if ($oldPath && str_starts_with($oldPath, 'mobile-config/') && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'message' => 'Asset mobile berhasil dihapus dan dikembalikan ke fallback.',
            'data' => $this->payload($setting->fresh(), $request),
        ]);
    }

    private function payload(MobileAppConfig $setting, Request $request): array
    {
        $defaults = MobileAppConfig::defaults();
        $config = $setting->config ?? [];

        $theme = array_replace_recursive($defaults['theme'], $config['theme'] ?? []);
        $branding = array_replace_recursive($defaults['branding'], $config['branding'] ?? []);
        $navigation = array_replace_recursive($defaults['navigation'], $config['navigation'] ?? []);
        if (isset($config['navigation']['items']) && is_array($config['navigation']['items'])) {
            $navigation['items'] = $config['navigation']['items'];
        }

        $homeLayout = array_replace_recursive($defaults['home_layout'], $config['home_layout'] ?? []);
        if (isset($config['home_layout']['sections']) && is_array($config['home_layout']['sections'])) {
            $homeLayout['sections'] = $config['home_layout']['sections'];
        }

        $roleHomeLayouts = $defaults['role_home_layouts'];
        if (isset($config['role_home_layouts']) && is_array($config['role_home_layouts'])) {
            foreach ($config['role_home_layouts'] as $role => $layout) {
                if (isset($layout['sections']) && is_array($layout['sections'])) {
                    $roleHomeLayouts[$role] = $layout;
                }
            }
        }

        $features = array_replace_recursive($defaults['features'], $config['features'] ?? []);
        $system = array_replace_recursive($defaults['system'], $config['system'] ?? []);
        $mediaPaths = is_array($config['media_paths'] ?? null) ? $config['media_paths'] : [];
        $onboarding = array_replace_recursive($defaults['onboarding'], $config['onboarding'] ?? []);
        if (isset($config['onboarding']['slides']) && is_array($config['onboarding']['slides'])) {
            $onboarding['slides'] = $config['onboarding']['slides'];
        }
        $onboarding['slides'] = $this->normalizeOnboardingSlides($onboarding['slides'] ?? [], $mediaPaths, $request);

        $siteSetting = SiteSetting::current();
        $system['mapbox_token'] = $siteSetting->mapbox_token;
        $fallbackLogoUrl = $siteSetting->logo_url
            ? $this->resolveStoredMediaUrl(null, $siteSetting->logo_url, $request)
            : null;

        $branding['has_dedicated_logo_header'] = !empty($config['branding']['logo_header_url']) || !empty($mediaPaths['logo_header']);
        $branding['has_dedicated_logo_login'] = !empty($config['branding']['logo_login_url']) || !empty($mediaPaths['logo_login']);
        $branding['has_dedicated_logo_footer'] = !empty($config['branding']['logo_footer_url']) || !empty($mediaPaths['logo_footer']);
        $branding['fallback_logo_url'] = $fallbackLogoUrl;

        $theme['login_banner_url'] = $this->resolveStoredMediaUrl(
            $mediaPaths['login_banner'] ?? null,
            $theme['login_banner_url'] ?? null,
            $request,
        );
        $theme['has_dedicated_login_banner'] = !empty($theme['login_banner_url']);

        $resolvedLogoUrl = $this->resolveStoredMediaUrl(null, $branding['logo_url'] ?? null, $request);
        $branding['logo_url'] = $resolvedLogoUrl ?: $fallbackLogoUrl;
        $branding['logo_header_url'] = $this->resolveStoredMediaUrl($mediaPaths['logo_header'] ?? null, $branding['logo_header_url'] ?? null, $request) ?: $branding['logo_url'];
        $branding['logo_login_url'] = $this->resolveStoredMediaUrl($mediaPaths['logo_login'] ?? null, $branding['logo_login_url'] ?? null, $request) ?: $branding['logo_url'];
        $branding['logo_footer_url'] = $this->resolveStoredMediaUrl($mediaPaths['logo_footer'] ?? null, $branding['logo_footer_url'] ?? null, $request) ?: $branding['logo_url'];
        $branding['card_rules_student'] = $siteSetting->card_rules_student;
        $branding['card_footer_motto'] = $siteSetting->card_footer_motto;

        $configuredContact = is_array($config['branding']['contact'] ?? null) ? $config['branding']['contact'] : [];
        $branding['contact'] = [
            'phone' => !empty($configuredContact['phone']) ? $configuredContact['phone'] : ($siteSetting->phone ?: null),
            'email' => !empty($configuredContact['email']) ? $configuredContact['email'] : ($siteSetting->email ?: null),
            'website' => !empty($configuredContact['website']) ? $configuredContact['website'] : ($siteSetting->website ?: null),
            'service_hours' => !empty($configuredContact['service_hours'])
                ? $configuredContact['service_hours']
                : ($defaults['branding']['contact']['service_hours'] ?? "Senin – Jum'at: 07.30 – 16.00 WIB"),
        ];

        $educationUnits = \App\Models\EducationUnit::query()
            ->select(['id', 'name', 'code', 'metadata'])
            ->orderBy('id')
            ->get()
            ->map(function ($u) {
                $meta = is_array($u->metadata) ? $u->metadata : [];
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'code' => $u->code,
                    'phone' => $meta['phone'] ?? $meta['no_telp'] ?? $meta['telepon'] ?? $meta['whatsapp'] ?? null,
                    'email' => $meta['email'] ?? null,
                    'address' => $meta['address'] ?? $meta['alamat'] ?? null,
                ];
            });

        return [
            'platform' => 'android',
            'version' => $setting->version,
            'theme' => $theme,
            'branding' => $branding,
            'education_units' => $educationUnits,
            'navigation' => $navigation,
            'home_layout' => $homeLayout,
            'role_home_layouts' => $roleHomeLayouts,
            'role_menus' => $config['role_menus'] ?? null,
            'features' => $features,
            'system' => $system,
            'onboarding' => $onboarding,
            'mapbox_token' => $siteSetting->mapbox_token,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }

    private function rules(): array
    {
        $hex = ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $hexNullable = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $urlNullable = ['nullable', 'url', 'max:500'];

        return [
            'theme' => ['sometimes', 'required', 'array'],
            'theme.primary_color' => $hex,
            'theme.secondary_color' => $hex,
            'theme.accent_color' => $hexNullable,
            'theme.background_color' => $hex,
            'theme.background_gradient_enabled' => ['sometimes', 'required', 'boolean'],
            'theme.background_gradient_start' => $hex,
            'theme.background_gradient_end' => $hex,
            'theme.background_gradient_direction' => ['sometimes', 'required', Rule::in(['vertical', 'horizontal', 'diagonal'])],
            'theme.surface_color' => $hex,
            'theme.text_color' => $hex,
            'theme.muted_text_color' => $hex,
            'theme.font_family' => ['sometimes', 'required', Rule::in(['system', 'Poppins', 'Nunito'])],
            'theme.font_scale' => ['sometimes', 'required', Rule::in(['compact', 'normal', 'large'])],
            'theme.button_radius' => ['sometimes', 'required', 'integer', 'between:0,30'],
            'theme.card_radius' => ['sometimes', 'required', 'integer', 'between:0,32'],
            'theme.welcome_text' => ['nullable', 'string', 'max:255'],
            'theme.login_banner_url' => $urlNullable,
            'theme.news_gradient_start' => $hexNullable,
            'theme.news_gradient_end' => $hexNullable,
            'branding' => ['sometimes', 'required', 'array'],
            'branding.app_name' => ['sometimes', 'required', 'string', 'max:100'],
            'branding.school_name' => ['sometimes', 'required', 'string', 'max:150'],
            'branding.splash_background_color' => $hex,
            'branding.logo_url' => $urlNullable,
            'branding.logo_header_url' => $urlNullable,
            'branding.logo_login_url' => $urlNullable,
            'branding.logo_footer_url' => $urlNullable,
            'branding.contact' => ['sometimes', 'nullable', 'array'],
            'branding.contact.phone' => ['nullable', 'string', 'max:50'],
            'branding.contact.email' => ['nullable', 'email', 'max:150'],
            'branding.contact.website' => ['nullable', 'string', 'max:255'],
            'branding.contact.service_hours' => ['nullable', 'string', 'max:120'],
            'navigation' => ['sometimes', 'required', 'array'],
            'navigation.style' => ['sometimes', 'required', Rule::in(['bottom_tabs'])],
            'navigation.show_labels' => ['sometimes', 'required', 'boolean'],
            'navigation.items' => ['sometimes', 'required', 'array', 'min:1', 'max:8'],
            'navigation.items.*.key' => ['required_with:navigation.items', Rule::in(['home', 'notifications', 'qr', 'profile', 'more'])],
            'navigation.items.*.label' => ['required_with:navigation.items', 'string', 'max:20'],
            'navigation.items.*.icon' => ['required_with:navigation.items', 'string', 'max:50'],
            'navigation.items.*.enabled' => ['required_with:navigation.items', 'boolean'],
            'navigation.items.*.order' => ['required_with:navigation.items', 'integer', 'between:1,20'],
            'home_layout' => ['sometimes', 'required', 'array'],
            'home_layout.template' => ['sometimes', 'required', Rule::in(['dashboard_default', 'dashboard_compact'])],
            'home_layout.sections' => ['sometimes', 'required', 'array', 'min:1', 'max:8'],
            'home_layout.sections.*.type' => ['required_with:home_layout.sections', Rule::in(['announcements', 'quick_menu', 'metrics', 'schedule'])],
            'home_layout.sections.*.enabled' => ['required_with:home_layout.sections', 'boolean'],
            'home_layout.sections.*.order' => ['required_with:home_layout.sections', 'integer', 'between:1,20'],
            'role_home_layouts' => ['sometimes', 'required', 'array:super_admin,foundation,principal,divisi,tu,teacher,musyrif,parent,student,staff,alumni'],
            'role_home_layouts.*' => ['sometimes', 'required', 'array'],
            'role_home_layouts.*.template' => ['sometimes', 'required', Rule::in(['dashboard_default', 'dashboard_compact'])],
            'role_home_layouts.*.customized' => ['nullable', 'boolean'],
            'role_home_layouts.*.sections' => ['sometimes', 'required', 'array', 'min:1', 'max:8'],
            'role_home_layouts.*.sections.*.type' => ['required_with:role_home_layouts.*.sections', Rule::in(['announcements', 'quick_menu', 'metrics', 'schedule'])],
            'role_home_layouts.*.sections.*.enabled' => ['required_with:role_home_layouts.*.sections', 'boolean'],
            'role_home_layouts.*.sections.*.order' => ['required_with:role_home_layouts.*.sections', 'integer', 'between:1,20'],
            'features' => ['sometimes', 'nullable', 'array'],
            'features.qr_login' => ['nullable', 'boolean'],
            'features.qr_attendance' => ['nullable', 'boolean'],
            'features.chat' => ['nullable', 'boolean'],
            'features.notifications' => ['nullable', 'boolean'],
            'features.tahfizh' => ['nullable', 'boolean'],
            'features.mutabaah' => ['nullable', 'boolean'],
            'features.cbt' => ['nullable', 'boolean'],
            'features.school_info' => ['nullable', 'boolean'],
            'system' => ['sometimes', 'nullable', 'array'],
            'system.min_app_version' => [
                'nullable',
                'regex:/^\d+\.\d+(\.\d+)?$/',
                function ($attribute, $value, $fail) {
                    $latest = request()->input('system.latest_app_version');
                    if ($latest && version_compare($value, $latest, '>')) {
                        $fail('Versi minimum aplikasi tidak boleh lebih tinggi dari versi rilis terbaru.');
                    }
                },
            ],
            'system.latest_app_version' => ['nullable', 'regex:/^\d+\.\d+(\.\d+)?$/'],
            'system.maintenance_mode' => ['nullable', 'boolean'],
            'system.maintenance_message' => [
                'nullable',
                'string',
                'max:500',
                'required_if:system.maintenance_mode,true',
            ],
            'system.force_update' => ['nullable', 'boolean'],
            'system.update_url' => [
                'nullable',
                'url',
                'max:500',
                'required_if:system.force_update,true',
            ],
            'onboarding' => ['sometimes', 'nullable', 'array'],
            'onboarding.enabled' => ['nullable', 'boolean'],
            'onboarding.slides' => ['nullable', 'array'],
            'onboarding.slides.*.id' => ['nullable', 'integer'],
            'onboarding.slides.*.title' => ['required_with:onboarding.slides', 'string', 'max:100'],
            'onboarding.slides.*.desc' => ['required_with:onboarding.slides', 'string', 'max:300'],
            'onboarding.slides.*.description' => ['nullable', 'string', 'max:300'],
            'onboarding.slides.*.image_url' => ['nullable', 'url', 'max:500'],
        ];
    }

    /**
     * Ensure every onboarding slide includes id, title, desc, description, and host-aware image_url.
     */
    private function normalizeOnboardingSlides(array $slides, array $mediaPaths = [], ?Request $request = null): array
    {
        return array_values(array_map(function ($slide, int $idx) use ($mediaPaths, $request) {
            $item = is_array($slide) ? $slide : [];
            $text = (string) ($item['description'] ?? $item['desc'] ?? '');
            $mediaKey = 'onboarding_'.($idx + 1);
            $imageUrl = $item['image_url'] ?? null;

            if ($request) {
                $imageUrl = $this->resolveStoredMediaUrl($mediaPaths[$mediaKey] ?? null, $imageUrl, $request);
            }

            return [
                'id' => isset($item['id']) ? (int) $item['id'] : $idx + 1,
                'title' => (string) ($item['title'] ?? ''),
                'desc' => $text,
                'description' => $text,
                'image_url' => $imageUrl,
            ];
        }, $slides, array_keys($slides)));
    }

    /**
     * Resolve uploaded storage asset URLs dynamically against the current request scheme/host.
     * Rewrites any /storage/... URL (including stale localhost URLs from DB dumps) to the public
     * Laravel branding-media endpoint when the file exists on disk, or returns null so clients
     * cleanly fall back to their bundled default logo instead of broken 403/localhost images.
     */
    private function resolveStoredMediaUrl(?string $mediaPath, ?string $storedUrl, Request $request): ?string
    {
        $hostBase = rtrim($request->getSchemeAndHttpHost(), '/');
        $allowedPrefixes = ['site/', 'mobile-config/', 'branding/'];

        $toPublicUrl = function (string $relative) use ($hostBase, $allowedPrefixes): ?string {
            $clean = ltrim(str_replace('\\', '/', $relative), '/');
            if ($clean === '' || str_contains($clean, '..')) {
                return null;
            }
            if (!Storage::disk('public')->exists($clean)) {
                return null;
            }
            foreach ($allowedPrefixes as $prefix) {
                if (str_starts_with($clean, $prefix)) {
                    return $hostBase.'/api/public/branding-media/'.$clean;
                }
            }
            return $hostBase.'/storage/'.$clean;
        };

        if (!empty($mediaPath)) {
            return $toPublicUrl($mediaPath);
        }

        if (empty($storedUrl) || !is_string($storedUrl)) {
            return null;
        }

        $trimmed = trim($storedUrl);
        $parsedPath = parse_url($trimmed, PHP_URL_PATH);
        if (is_string($parsedPath) && str_starts_with($parsedPath, '/storage/')) {
            $relative = ltrim(substr($parsedPath, strlen('/storage/')), '/');
            return $toPublicUrl($relative);
        }

        // Ignore stale localhost/loopback URLs when served from a non-local host
        $parsedHost = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
        $reqHost = strtolower((string) $request->getHost());
        if (in_array($parsedHost, ['localhost', '127.0.0.1'], true) && !in_array($reqHost, ['localhost', '127.0.0.1'], true)) {
            return null;
        }

        return $trimmed;
    }
}
