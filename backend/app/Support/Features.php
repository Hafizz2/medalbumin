<?php

namespace App\Support;

/**
 * Switches for features that are built but not shipped in version 1.
 * They live in the server .env (FEATURE_*), not in the admin, so staff can't turn a
 * feature on for live users without a reviewed app version (App Store 2.3.1).
 * The app reads them from /api/v1/config. After changing .env run `php artisan config:cache`.
 */
final class Features
{
    public const DEFAULTS = [
        'discussions' => false,      // student comments under questions (needs block/report tools first, Apple 1.2)
        'leaderboard' => false,      // national rank on grand mocks
        'lab_values' => false,       // lab-values reference tool
        'search' => false,           // global search + image bank
        'referral_rewards' => false, // free days for invites (the invite link itself stays)
        'widget' => true,            // home-screen widget (iOS + Android), built into v1
        'quick_actions' => false,    // "Quick actions" shortcut grid on Home
        'match' => true,             // residency match predictor (residents + medical students)
    ];

    /** @return array<string,bool> */
    public static function all(): array
    {
        $env = (array) config('medalbumin.features', []);

        return collect(self::DEFAULTS)->map(fn ($default, $key) => (bool) ($env[$key] ?? $default))->all();
    }

    public static function on(string $feature): bool
    {
        return self::all()[$feature] ?? false;
    }
}
