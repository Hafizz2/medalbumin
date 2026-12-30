<?php

namespace App\Logging;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Sends errors (uncaught exceptions, failed jobs, Log::error …) to the super admin's
 * Telegram through the MedAlbumin bot. Set TELEGRAM_ERROR_CHAT_ID (send /id to the bot to get it).
 *
 * Safe by design: the same error is sent once per 10 minutes, at most 30 alerts an hour,
 * with a short timeout. It never throws and never logs, so it cannot loop or take a request down.
 * Only the path is sent (no query string, no request body); email addresses are masked.
 */
class TelegramErrorHandler extends AbstractProcessingHandler
{
    private const SAME_ERROR_SECONDS = 600;

    private const MAX_PER_HOUR = 30;

    private static bool $sending = false;

    /** @var array<string,int> per-process fallback when the cache is down (e.g. the database is) */
    private static array $seen = [];

    public function __construct(int|string|Level $level = Level::Error, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
    }

    protected function write(LogRecord $record): void
    {
        $token = config('services.telegram.bot_token');
        $chat = config('services.telegram.error_chat_id');
        if (self::$sending || ! $token || ! $chat) {
            return;
        }
        self::$sending = true;
        try {
            $e = $record->context['exception'] ?? null;
            $e = $e instanceof Throwable ? $e : null;
            $fingerprint = md5(($e ? get_class($e).$e->getFile().$e->getLine() : '').$record->message);
            if (! $this->shouldSend($fingerprint)) {
                return;
            }
            Http::timeout(4)->connectTimeout(3)->asJson()->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chat,
                'text' => $this->text($record, $e),
                'parse_mode' => 'HTML',
                'link_preview_options' => ['is_disabled' => true],
            ]);
        } catch (Throwable) {
            // Never let the alert itself fail the app.
        } finally {
            self::$sending = false;
        }
    }

    private function shouldSend(string $fingerprint): bool
    {
        try {
            if (! Cache::add('tg-error:'.$fingerprint, 1, self::SAME_ERROR_SECONDS)) {
                return false;
            }
            $hour = 'tg-error-hour:'.date('YmdH');
            Cache::add($hour, 0, 3600);

            return Cache::increment($hour) <= self::MAX_PER_HOUR;
        } catch (Throwable) {
            // Cache unavailable: still alert (this is often the outage you want to hear about), once per process.
            $last = self::$seen[$fingerprint] ?? 0;
            if (time() - $last < self::SAME_ERROR_SECONDS) {
                return false;
            }
            self::$seen[$fingerprint] = time();

            return count(self::$seen) <= self::MAX_PER_HOUR;
        }
    }

    private function text(LogRecord $record, ?Throwable $e): string
    {
        $h = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mask = fn (string $s) => (string) preg_replace('/([A-Za-z0-9._%+-]{1,2})[A-Za-z0-9._%+-]*@/', '$1•••@', $s);
        $cut = fn (string $s, int $n) => mb_strlen($s) > $n ? mb_substr($s, 0, $n).'…' : $s;

        $lines = ['🚨 <b>MedAlbumin '.$h(strtolower($record->level->getName())).'</b> · '.$h((string) config('app.env'))];
        if ($e) {
            $lines[] = '<b>'.$h(class_basename($e)).'</b>: '.$h($cut($mask($e->getMessage()), 600));
            $lines[] = '<code>'.$h(str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine()).'</code>';
        } else {
            $lines[] = $h($cut($mask($record->message), 600));
        }

        $context = array_diff_key($record->context, ['exception' => 1]);
        if ($context) {
            $json = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            $lines[] = '<code>'.$h($cut($mask((string) $json), 400)).'</code>';
        }

        try {
            if (app()->runningInConsole()) {
                $lines[] = 'Console: '.$h($cut(implode(' ', array_slice($_SERVER['argv'] ?? [], 0, 3)), 120));
            } elseif ($request = request()) {
                $user = $request->user();
                $lines[] = $h($request->method().' /'.ltrim($request->path(), '/')).($user ? ' · user #'.$user->getKey() : '');
            }
        } catch (Throwable) {
            // No request details available.
        }
        $lines[] = $h($record->datetime->format('j M Y H:i:s T'));

        return $cut(implode("\n", $lines), 3900);
    }
}
