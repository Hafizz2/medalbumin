<?php

namespace App\Services\Telegram;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Log In With Telegram", in one of two ways:
 *
 *  - widget (needs only the bot): @BotFather → /setdomain medalbumin.com, then
 *    TELEGRAM_BOT_TOKEN + TELEGRAM_BOT_USERNAME in .env. The Telegram Login Widget sends
 *    the student to /auth/telegram/callback with fields signed by the bot token
 *    (https://core.telegram.org/widgets/login-legacy). "Request access" lets the bot
 *    message the student afterwards.
 *  - oidc (OpenID Connect, Authorization Code + PKCE, https://core.telegram.org/bots/telegram-login):
 *    BotFather → Login Widget → Allowed URLs, then TELEGRAM_CLIENT_ID + TELEGRAM_CLIENT_SECRET.
 *    Used whenever those two are set.
 */
class TelegramLogin
{
    private const ISSUER = 'https://oauth.telegram.org';

    public function isConfigured(): bool
    {
        return $this->mode() !== null;
    }

    /** "oidc" when the Client ID and Secret are set, "widget" when only the bot is, else null. */
    public function mode(): ?string
    {
        if (config('services.telegram.client_id') && config('services.telegram.client_secret')) {
            return 'oidc';
        }
        if (config('services.telegram.bot_token') && config('services.telegram.bot_username')) {
            return 'widget';
        }

        return null;
    }

    public function botUsername(): string
    {
        return ltrim((string) config('services.telegram.bot_username'), '@');
    }

    /** Widget mode: remembers the context and returns the state that goes in the widget's return URL. */
    public function startWidget(array $context): string
    {
        $state = Str::random(40);
        Cache::put('tg-login:'.$state, ['verifier' => null, 'context' => $context], now()->addMinutes(15));

        return $state;
    }

    /**
     * Widget mode: checks the fields Telegram added to the return URL (signed with the
     * bot token, at most 1 day old) and returns [identity, context].
     */
    public function completeWidget(array $query): array
    {
        $pending = Cache::pull('tg-login:'.(string) ($query['state'] ?? ''));
        if (! $pending) {
            throw ValidationException::withMessages(['telegram' => 'This Telegram login expired. Please try again.']);
        }

        return [$this->verifyWidget($query), $pending['context']];
    }

    /** Login Widget data: HMAC-SHA256 over the sorted "key=value" lines, keyed with SHA256(bot token). */
    public function verifyWidget(array $data): array
    {
        $fields = array_intersect_key($data, array_flip(['id', 'first_name', 'last_name', 'username', 'photo_url', 'auth_date']));
        ksort($fields);
        $check = implode("\n", array_map(fn ($k, $v) => $k.'='.$v, array_keys($fields), $fields));
        $expected = hash_hmac('sha256', $check, hash('sha256', (string) config('services.telegram.bot_token'), true));

        if (! isset($fields['id'], $fields['auth_date']) || ! hash_equals($expected, (string) ($data['hash'] ?? ''))) {
            throw ValidationException::withMessages(['telegram' => 'Telegram login could not be verified.']);
        }
        if ((int) $fields['auth_date'] < now()->subDay()->getTimestamp()) {
            throw ValidationException::withMessages(['telegram' => 'This Telegram login expired. Please try again.']);
        }

        return [
            'sub' => (string) $fields['id'],
            'telegram_id' => (string) $fields['id'],
            'name' => trim(($fields['first_name'] ?? '').' '.($fields['last_name'] ?? '')) ?: null,
            'username' => $fields['username'] ?? null,
            'photo' => $fields['photo_url'] ?? null,
            'phone' => null, // the widget never shares the phone number
        ];
    }

    public function redirectUri(): string
    {
        return route('auth.telegram.callback');
    }

    /**
     * Starts a login. $context is remembered until the callback (intent, device info…).
     */
    public function authorizationUrl(array $context): string
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        Cache::put('tg-login:'.$state, ['verifier' => $verifier, 'context' => $context], now()->addMinutes(10));

        return self::ISSUER.'/auth?'.http_build_query([
            'client_id' => config('services.telegram.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            // telegram:bot_access lets the bot send the student their payment link and order updates.
            'scope' => 'openid profile phone'.(config('services.telegram.bot_token') ? ' telegram:bot_access' : ''),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * Completes the login from the callback. Returns [identity, context].
     *
     * @return array{0: array{sub:string, telegram_id:?string, name:?string, username:?string, photo:?string, phone:?string}, 1: array}
     */
    public function complete(string $code, string $state): array
    {
        $pending = Cache::pull('tg-login:'.$state);
        if (! $pending) {
            throw ValidationException::withMessages(['telegram' => 'This Telegram login expired. Please try again.']);
        }

        $response = Http::asForm()->acceptJson()->timeout(15)
            ->withBasicAuth((string) config('services.telegram.client_id'), (string) config('services.telegram.client_secret'))
            ->post(self::ISSUER.'/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri(),
                'client_id' => config('services.telegram.client_id'),
                'code_verifier' => $pending['verifier'],
            ]);

        $idToken = $response->json('id_token');
        if (! $response->successful() || ! $idToken) {
            throw ValidationException::withMessages(['telegram' => 'Telegram did not confirm the login. Please try again.']);
        }

        return [$this->verifyIdToken($idToken), $pending['context']];
    }

    /**
     * Verifies a Telegram id_token (signature, issuer, audience, expiry) and returns the identity.
     */
    public function verifyIdToken(string $idToken): array
    {
        try {
            $keys = Cache::remember('jwks.telegram', now()->addHours(6), fn () => Http::timeout(10)->get(self::ISSUER.'/.well-known/jwks.json')->throw()->json());
            JWT::$leeway = 30;
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($keys, 'RS256'));
        } catch (Throwable) {
            Cache::forget('jwks.telegram'); // keys may have rotated
            throw ValidationException::withMessages(['telegram' => 'Telegram login could not be verified.']);
        }

        $aud = array_map('strval', (array) ($claims['aud'] ?? []));
        if (($claims['iss'] ?? null) !== self::ISSUER || ! in_array((string) config('services.telegram.client_id'), $aud, true)) {
            throw ValidationException::withMessages(['telegram' => 'This Telegram login was not issued for MedAlbumin.']);
        }

        $phone = isset($claims['phone_number']) ? '+'.ltrim((string) $claims['phone_number'], '+') : null;

        return [
            'sub' => (string) $claims['sub'],
            'telegram_id' => isset($claims['id']) ? (string) $claims['id'] : (string) $claims['sub'],
            'name' => $claims['name'] ?? trim(($claims['given_name'] ?? '').' '.($claims['family_name'] ?? '')) ?: null,
            'username' => $claims['preferred_username'] ?? null,
            'photo' => $claims['picture'] ?? null,
            'phone' => $phone,
        ];
    }

    /** Forgets a login that was cancelled and returns what it was started with. */
    public function abandon(string $state): array
    {
        return $state !== '' ? (Cache::pull('tg-login:'.$state)['context'] ?? []) : [];
    }

    /** One-time ticket handed to the mobile app through a deep link (valid 5 minutes, single use). */
    public function issueTicket(array $identity, array $context): string
    {
        $ticket = Str::random(48);
        Cache::put('tg-ticket:'.hash('sha256', $ticket), ['identity' => $identity, 'context' => $context], now()->addMinutes(5));

        return $ticket;
    }

    /** Reads a ticket; pass $consume=false to check it first (e.g. before the device-limit check). */
    public function redeemTicket(string $ticket, bool $consume = true): array
    {
        $key = 'tg-ticket:'.hash('sha256', $ticket);
        $data = $consume ? Cache::pull($key) : Cache::get($key);
        if (! $data) {
            throw ValidationException::withMessages(['ticket' => 'This Telegram login expired. Please try again.']);
        }

        return $data;
    }
}
