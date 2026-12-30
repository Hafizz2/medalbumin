<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\Translatable\HasTranslations;

/**
 * A card in the Home-screen announcement carousel. News for students (a new paper, an exam
 * date, a schedule change), not advertising: store rules forbid prices or buy links in the app,
 * so cards can only open study screens and their text is checked for payment wording.
 */
class Announcement extends Model
{
    use HasTranslations;

    public array $translatable = ['title', 'body', 'action_label'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    /** Screens a card can open. No plans, checkout or website links (App Store 3.1.1, Play Payments). */
    public const LINKS = [
        '' => 'Nothing (just show the card)',
        'PastPapers' => 'Past papers',
        'QuizBuilder' => 'Practice / quiz builder',
        'LiveMock' => 'Grand mock',
        'Flashcards' => 'Flashcards',
        'Notes' => 'Notes',
        'StudyPlan' => 'Study plan',
        'Progress' => 'Progress',
        'Downloads' => 'Offline downloads',
        'Invite' => 'Share the app',
    ];

    public const TONES = ['navy' => 'Navy', 'teal' => 'Teal', 'sand' => 'Sand', 'sky' => 'Sky'];

    /** Words that would turn a card into a sales pitch inside the store app. */
    public const BLOCKED_WORDS = ['price', 'birr', 'etb', 'buy', 'purchase', 'discount', 'subscribe', 'upgrade', 'premium', 'pay ', 'payment', 'special offer', '% off', 'promo code', 'medalbumin.com/pricing', 'checkout'];

    public function scopeLive(Builder $q, ?string $audience = null): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->when($audience, fn ($w) => $w->where(fn ($a) => $a->whereNull('audience')->orWhere('audience', $audience)))
            ->orderBy('sort')->orderByDesc('id');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** The first blocked word found in any language of the given texts, or null. */
    public static function blockedWordIn(array ...$texts): ?string
    {
        foreach ($texts as $values) {
            foreach ($values as $text) {
                $lower = ' '.mb_strtolower((string) $text).' ';
                foreach (self::BLOCKED_WORDS as $w) {
                    if (str_contains($lower, $w)) {
                        return trim($w);
                    }
                }
            }
        }

        return null;
    }
}
