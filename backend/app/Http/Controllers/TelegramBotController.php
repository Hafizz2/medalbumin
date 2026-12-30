<?php

namespace App\Http\Controllers;

use App\Services\Telegram\TelegramConnect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

/** The bot's webhook, and the "Connect Telegram" link for signed-in students. */
class TelegramBotController extends Controller
{
    public function webhook(Request $request, TelegramConnect $connect): JsonResponse
    {
        if (! config('services.telegram.bot_token') || ! hash_equals(TelegramConnect::webhookSecret(), (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response()->json(['ok' => false], 401);
        }
        $connect->handle($request->json()->all());

        return response()->json(['ok' => true]); // always 200, so Telegram doesn't resend
    }

    /** Web app → opens the bot with a one-time connect token. */
    public function connect(Request $request, TelegramConnect $connect): RedirectResponse
    {
        abort_if($request->user()->is_guest, 403);
        $url = $connect->linkFor($request->user());
        abort_unless($url, 404);

        return redirect()->away($url);
    }

    /** Phone app: GET /api/v1/me/telegram-link → { url, connected } */
    public function link(Request $request, TelegramConnect $connect): JsonResponse
    {
        $user = $request->user();
        abort_if($user->is_guest, 403, 'Create a free account first.');

        return response()->json([
            'connected' => (bool) $user->telegram_id,
            'username' => $user->telegram_username,
            'url' => $connect->linkFor($user),
        ]);
    }
}
