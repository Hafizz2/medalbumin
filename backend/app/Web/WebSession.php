<?php

namespace App\Web;

use App\Models\Device;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Signing in to the web app. The browser counts as the account's one "web" device
 * (the phone app uses the other slot), identified by a long-lived cookie.
 */
class WebSession
{
    public const COOKIE = 'ma_device';

    public function __construct(private readonly AuthService $auth) {}

    public static function browserId(Request $request): string
    {
        $id = (string) $request->cookie(self::COOKIE);
        if (! preg_match('/^web-[A-Za-z0-9]{24}$/', $id)) {
            $id = 'web-'.Str::random(24);
        }
        Cookie::queue(self::COOKIE, $id, 60 * 24 * 365 * 2);

        return $id;
    }

    /**
     * "Try the free questions" without an account: this browser's guest (reused, so
     * its answers stay), signed in. Returns false when this IP made too many guests.
     */
    public function startGuest(Request $request): bool
    {
        $key = 'web-guest:'.$request->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 20)) {
            return false;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);

        $browser = self::browserId($request);
        $guest = User::query()->where('is_guest', true)
            ->whereHas('devices', fn ($q) => $q->where('device_id', $browser))->first()
            ?? User::query()->forceCreate(['is_guest' => true, 'app_locale' => 'en', 'content_locale' => 'en']);
        $this->signIn($guest, $request);

        return true;
    }

    /** Throws DeviceLimitException when another browser holds the web slot (unless it is being replaced). */
    public function signIn(User $user, Request $request, ?int $replaceDeviceId = null): void
    {
        $device = [
            'device_id' => self::browserId($request),
            'platform' => 'web',
            'replace_device_id' => $replaceDeviceId,
        ];
        $this->auth->assertDeviceAllowed($user, $device);

        if ($replaceDeviceId && ($old = $user->devices()->active()->whereKey($replaceDeviceId)->first())) {
            $this->auth->revokeDevice($old);
        }

        $model = Device::query()->updateOrCreate(
            ['user_id' => $user->id, 'device_id' => $device['device_id']],
            ['name' => self::browserName($request), 'platform' => 'web', 'last_seen_at' => now(), 'revoked_at' => null],
        );

        Auth::login($user, remember: true);
        session()->regenerate();
        session()->put('web_device_id', $model->id);
        $user->forceFill(['last_active_at' => now()])->save();
    }

    public function signOut(Request $request): void
    {
        $id = session()->get('web_device_id');
        $id && Device::query()->whereKey($id)->update(['revoked_at' => now()]);
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
    }

    private static function browserName(Request $request): string
    {
        $ua = (string) $request->userAgent();
        $browser = collect(['Edg' => 'Edge', 'OPR' => 'Opera', 'Chrome' => 'Chrome', 'Firefox' => 'Firefox', 'Safari' => 'Safari'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle)) ?? 'Browser';
        $os = collect(['Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux', 'CrOS' => 'Chromebook'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle)) ?? 'computer';

        return "{$browser} on {$os}";
    }
}
