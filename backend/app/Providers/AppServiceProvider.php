<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Otp\LogChannel;
use App\Services\Otp\OtpChannel;
use App\Services\Otp\TelegramGatewayChannel;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OtpChannel::class, fn () => match (config('services.otp.driver')) {
            'telegram' => new TelegramGatewayChannel(
                (string) config('services.telegram_gateway.token'),
                config('services.telegram_gateway.sender_username'),
                config('services.telegram_gateway.reports') && str_starts_with((string) config('app.url'), 'https://') ? route('webhooks.telegram-gateway') : null,
            ),
            default => new LogChannel,
        });
    }

    public function boot(): void
    {
        // Trust X-Forwarded-* only from configured proxies (otherwise clients could fake their IP past the rate limits).
        if ($proxies = config('medalbumin.trusted_proxies')) {
            \Illuminate\Http\Middleware\TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', (string) $proxies)));
        } else {
            \Illuminate\Http\Middleware\TrustProxies::at([]);
        }

        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        // Every endpoint returns plain objects ({...} not {data: {...}}) for a predictable app client.
        JsonResource::withoutWrapping();

        // Emails and pushes for website payment orders (queued).
        \Illuminate\Support\Facades\Event::subscribe(\App\Listeners\SendOrderNotifications::class);

        // Short, stable names in polymorphic columns (user_notes.notable_type).
        Relation::morphMap([
            'note' => \App\Models\Note::class,
            'question' => \App\Models\Question::class,
            'video' => \App\Models\Video::class,
            'user' => User::class,
        ]);

        // Super admins can do everything.
        Gate::before(fn (User $user) => $user->hasRole('Super admin') ? true : null);

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('otp', fn (Request $r) => [
            Limit::perHour(5)->by('otp-phone:'.preg_replace('/\D+/', '', (string) $r->input('phone'))),
            Limit::perHour(20)->by('otp-ip:'.$r->ip()),
        ]);
        RateLimiter::for('email', fn (Request $r) => [
            Limit::perHour(6)->by('email:'.mb_strtolower(trim((string) $r->input('email')))),
            Limit::perHour(20)->by('email-ip:'.$r->ip()),
        ]);
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('posts', fn (Request $r) => Limit::perMinute(6)->by($r->user()?->id ?: $r->ip()));
        // New guest accounts per network, and how fast guests may pull questions.
        RateLimiter::for('guest', fn (Request $r) => [
            Limit::perMinute(5)->by('guest-min:'.$r->ip()),
            Limit::perHour(30)->by('guest-hour:'.$r->ip()),
        ]);
        // Question endpoints. The hour and day caps sit far above real study pace (a student answers a
        // few questions a minute) but stop scripts from copying the whole bank; hitting one alerts staff.
        RateLimiter::for('quiz', fn (Request $r) => $r->user()?->is_guest
            ? [Limit::perMinute(30)->by('quiz-guest:'.$r->user()->id), Limit::perMinute(60)->by('quiz-guest-ip:'.$r->ip())]
            : [
                Limit::perMinute(60)->by('quiz:'.($r->user()?->id ?: $r->ip())),
                Limit::perHour(900)->by('quiz-hour:'.($r->user()?->id ?: $r->ip()))->response(fn () => $this->scrapeAlert($r, 'hour')),
                Limit::perDay(3000)->by('quiz-day:'.($r->user()?->id ?: $r->ip()))->response(fn () => $this->scrapeAlert($r, 'day')),
            ]);
        // Offline packs carry whole departments with their answers.
        RateLimiter::for('packs', fn (Request $r) => Limit::perDay(6)->by('packs:'.($r->user()?->id ?: $r->ip()))->response(fn () => $this->scrapeAlert($r, 'offline packs')));
        // Payment submissions and "send me a new link".
        RateLimiter::for('payments', fn (Request $r) => [
            Limit::perMinutes(10, 5)->by('pay:'.(session('pay_user_id') ?: $r->user()?->id ?: $r->ip())),
            Limit::perHour(30)->by('pay-ip:'.$r->ip()),
        ]);
        RateLimiter::for('pay-link', fn (Request $r) => [
            Limit::perHour(3)->by('pay-link:'.mb_strtolower(trim((string) $r->input('email')))),
            Limit::perHour(10)->by('pay-link-ip:'.$r->ip()),
        ]);

        $this->bootScramble();
    }

    /** 429 for a question cap; staff hear about it once per account per day (Telegram error alerts). */
    private function scrapeAlert(Request $r, string $cap): \Illuminate\Http\JsonResponse
    {
        $id = $r->user()?->id;
        if (\Illuminate\Support\Facades\Cache::add('scrape-alert:'.($id ?: $r->ip()).':'.now()->toDateString(), true, now()->endOfDay())) {
            \Illuminate\Support\Facades\Log::error('Possible question scraping: an account hit the '.$cap.' question limit', [
                'user_id' => $id, 'ip' => $r->ip(), 'path' => $r->path(), 'agent' => mb_substr((string) $r->userAgent(), 0, 120),
            ]);
        }

        return response()->json(['message' => 'You’ve practised a lot today. Take a break and continue later.'], 429);
    }

    private function bootScramble(): void
    {
        Scramble::configure()
            ->routes(fn ($route) => str_starts_with($route->uri, 'api/v1'))
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(SecurityScheme::http('bearer'));
            });

        Gate::define('viewApiDocs', fn (?User $user) => $this->app->isLocal() || ($user?->is_staff ?? false));
    }
}
