<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Setting;
use App\Models\University;
use App\Services\Telegram\TelegramLogin;
use App\Services\UiTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CatalogController extends Controller
{
    /** Public app configuration, fetched on launch (before sign-in). */
    public function config(TelegramLogin $telegram, UiTranslationService $ui): JsonResponse
    {
        $counts = Cache::remember('catalog.counts', now()->addMinutes(10), fn () => [
            'questions' => Question::query()->published()->count(),
            'papers' => Paper::query()->published()->count(),
            // For the welcome screen's stats row.
            'exam_years' => Paper::query()->published()->whereNotNull('year')->distinct()->count('year'),
            'departments' => \App\Models\Department::query()->where('is_active', true)->where('audience', \App\Support\Audience::RESIDENT)->count(),
            'subjects' => \App\Models\Department::query()->where('is_active', true)->count(),
        ]);

        return response()->json([
            // Only live languages. `ui_version` changes whenever that language's app text changes.
            // With the picker off (Admin → Languages) only the default language is listed, which hides
            // the picker in every app version.
            'languages' => Language::active()->filter(fn (Language $l) => \App\Support\LanguagePicker::on() || $l->code === Language::DEFAULT)->map(fn (Language $l) => [
                'code' => $l->code,
                'name' => $l->name,
                'native_name' => $l->native_name,
                'direction' => $l->direction,
                'ui_version' => $ui->version($l->code),
            ])->values(),
            'default_language' => Language::DEFAULT,
            'language_picker' => \App\Support\LanguagePicker::on(),
            'min_app_version' => config('medalbumin.min_app_version'),
            'auth' => [
                'telegram_login' => $telegram->isConfigured(),
                'telegram_login_url' => route('auth.telegram.redirect', ['intent' => 'app']),
                'phone_code_via' => config('services.otp.driver') === 'telegram' ? 'telegram' : 'log',
                'apple' => true,
                'email' => true,
            ],
            'support' => config('services.support'),
            'legal' => [
                // embed=1 hides the site menu (pricing, account) when the app opens these pages.
                'terms_url' => route('legal.terms', ['embed' => 1]),
                'privacy_url' => route('legal.privacy', ['embed' => 1]),
                'delete_account_url' => route('legal.delete-account', ['embed' => 1]),
            ],
            'counts' => $counts,
            'guest_free_questions' => app(\App\Services\ContentAccess::class)->guestQuestionLimit(),
            'free_account_questions' => app(\App\Services\ContentAccess::class)->freeQuestionLimit(),
            // Version-1 switches (Admin → Settings → Features). Missing key = off.
            'features' => \App\Support\Features::all(),
            'audiences' => collect(\App\Support\Audience::ALL)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'grades' => \App\Support\Audience::GRADES,
            'devices' => ['phones' => app(\App\Services\AuthService::class)->maxDevices('mobile'), 'web' => app(\App\Services\AuthService::class)->maxDevices('web')],
        ]);
    }

    public function universities(): JsonResponse
    {
        return response()->json([
            'data' => University::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'short_name', 'city']),
        ]);
    }

    /**
     * App interface text for one live language (English fills any gaps).
     * Send If-None-Match with the last ETag to get 304 when nothing changed.
     */
    public function i18n(Request $request, string $locale, UiTranslationService $ui): JsonResponse
    {
        abort_unless(in_array($locale, Language::activeCodes(), true), 404, 'Language not available.');
        $version = $ui->version($locale);
        $etag = '"'.$version.'"';

        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)->setEtag($version);
        }

        $bundle = $ui->bundle($locale);

        return response()->json([
            'locale' => $locale,
            'direction' => Language::isRtl($locale) ? 'rtl' : 'ltr',
            'version' => $version,
            'missing' => $bundle['missing'],
            // Nested like the app's en.json: {"home": {"cta": "Continue"}}
            'strings' => (object) \Illuminate\Support\Arr::undot($bundle['strings']),
        ])->setEtag($version)->header('Cache-Control', 'public, max-age=300');
    }
}
