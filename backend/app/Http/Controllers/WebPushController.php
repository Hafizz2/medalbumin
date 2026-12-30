<?php

namespace App\Http\Controllers;

use App\Models\WebPushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The web app's "Notifications on this computer" switch. */
class WebPushController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url', 'starts_with:https://', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $user = $request->user();
        abort_if($user->is_guest, 403, 'Create a free account to get notifications.');

        // One browser = one row. If another account used this browser before, it moves here.
        WebPushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => WebPushSubscription::hashOf($data['endpoint'])],
            [
                'user_id' => $user->id,
                'device_id' => $request->session()->get('web_device_id'),
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );
        // Keep at most 5 browsers per account.
        $keep = WebPushSubscription::query()->where('user_id', $user->id)->latest('updated_at')->limit(5)->pluck('id');
        WebPushSubscription::query()->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');
        WebPushSubscription::query()->where('user_id', $request->user()->id)
            ->where('endpoint_hash', WebPushSubscription::hashOf($endpoint))->delete();

        return response()->json(['ok' => true]);
    }
}
