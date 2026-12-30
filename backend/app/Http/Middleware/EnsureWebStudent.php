<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web app pages: a signed-in student whose browser still holds the account's web slot.
 * If the student signed in on another computer (or signed this one out from the phone),
 * this browser is signed out with a clear message.
 */
class EnsureWebStudent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->is_staff) {
            // Like the phone app: new visitors start on the welcome screen.
            return redirect()->route('webapp.welcome');
        }

        $deviceId = $request->session()->get('web_device_id');
        $device = $deviceId ? Device::query()->whereKey($deviceId)->where('user_id', $user->id)->first() : null;
        if (! $device || $device->revoked_at || $user->isSuspended()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('webapp.login')->with('status', $user->isSuspended()
                ? 'This account is suspended. Contact support on Telegram.'
                : 'You were signed out because this account was opened on another computer.');
        }

        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subMinutes(10))) {
            $device->forceFill(['last_seen_at' => now()])->save();
        }

        return $next($request);
    }
}
