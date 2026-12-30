<?php

namespace App\Services;

use App\Models\Note;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Decides what each student may open. Enforced on the server for every endpoint
 * that returns questions; the app and web only mirror it.
 *
 *  - full access (active plan): everything
 *  - free account: the category's free set — the first `free_question_count`
 *    published questions marked "free", oldest first
 *  - guest: the first `guest_question_count` of that same set
 *
 * Each category (resident / medical / high school) has its own free set. The guest
 * set is the start of the free set, so a guest who signs up keeps every answer and
 * simply gets the next questions.
 */
class ContentAccess
{
    public const DEFAULT_GUEST = 10;

    public const DEFAULT_FREE = 20;

    /**
     * Keyed by the User object and kept a few seconds at most, so an answer never
     * outlives its request (controllers, services and queue workers can live longer).
     *
     * @var \WeakMap<User, array{0: int, 1: bool}>
     */
    private \WeakMap $premiumCache;

    /** @var array<string, array{0: int, 1: Collection<int, int>}> */
    private array $setCache = [];

    public function __construct()
    {
        $this->premiumCache = new \WeakMap;
    }

    public function isPremium(User $user): bool
    {
        $hit = $this->premiumCache[$user] ?? null;
        if (! $hit || $hit[0] < now()->getTimestamp() - 5 || $hit[0] > now()->getTimestamp()) {
            $hit = $this->premiumCache[$user] = [now()->getTimestamp(), $user->isPremium()];
        }

        return $hit[1];
    }

    public function forget(User $user): void
    {
        unset($this->premiumCache[$user]);
    }

    public function guestQuestionLimit(): int
    {
        return max(0, (int) Setting::get('guest_question_count', self::DEFAULT_GUEST));
    }

    public function freeQuestionLimit(): int
    {
        return max($this->guestQuestionLimit(), (int) Setting::get('free_question_count', self::DEFAULT_FREE));
    }

    public function tier(User $user): string
    {
        return match (true) {
            $this->isPremium($user) => 'full',
            (bool) $user->is_guest => 'guest',
            default => 'free',
        };
    }

    public static function audienceOf(User $user): string
    {
        return array_key_exists((string) $user->audience, Audience::ALL) ? $user->audience : Audience::MEDICAL;
    }

    /**
     * The category's free questions, in order: the ones marked "free" in Admin first,
     * then the category's other published questions, so every category that has
     * content always offers the full free count (guests in all three categories).
     */
    public function freeSet(string $audience): Collection
    {
        $limit = $this->freeQuestionLimit();

        $key = $audience.':'.$limit;
        if (! isset($this->setCache[$key]) || $this->setCache[$key][0] < now()->getTimestamp() - 60) {
            $this->setCache[$key] = [now()->getTimestamp(), Question::query()->published()
                ->whereHas('department', fn ($d) => $d->where('audience', $audience))
                ->orderByDesc('is_free')->orderBy('id')->limit($limit)->pluck('id')];
        }

        return $this->setCache[$key][1];
    }

    public function guestSet(string $audience): Collection
    {
        return $this->freeSet($audience)->take($this->guestQuestionLimit())->values();
    }

    /** Question ids this student may open, or null for "everything". */
    public function allowedIds(User $user): ?Collection
    {
        return match ($this->tier($user)) {
            'full' => null,
            'guest' => $this->guestSet(self::audienceOf($user)),
            default => $this->freeSet(self::audienceOf($user)),
        };
    }

    /** Restricts a question query to what this student may practise. */
    public function scopeQuestions(Builder $query, User $user): Builder
    {
        $ids = $this->allowedIds($user);

        return $ids === null ? $query : $query->whereIn('questions.id', $ids->all() ?: [0]);
    }

    public function canOpenQuestion(User $user, Question $q): bool
    {
        $ids = $this->allowedIds($user);

        return $ids === null || $ids->contains($q->id);
    }

    /** @param  iterable<int>  $questionIds */
    public function canOpenAll(User $user, iterable $questionIds): bool
    {
        $ids = $this->allowedIds($user);

        return $ids === null || collect($questionIds)->diff($ids)->isEmpty();
    }

    public function canOpenPaper(User $user, Paper $paper): bool
    {
        return ! $paper->is_premium || $this->isPremium($user);
    }

    public function canOpenNote(User $user, Note $note): bool
    {
        return $note->visibility === 'all' || $this->isPremium($user);
    }

    public function canWatch(User $user, Video $video): bool
    {
        return $video->access === 'free' || $this->isPremium($user);
    }

    /** How many of the student's free questions are still unanswered (null with full access). */
    public function freeLeft(User $user): ?int
    {
        $ids = $this->allowedIds($user);
        if ($ids === null) {
            return null;
        }
        $done = $ids->isEmpty() ? 0 : \Illuminate\Support\Facades\DB::table('user_question_stats')
            ->where('user_id', $user->id)->whereIn('question_id', $ids)->count();

        return max(0, $ids->count() - $done);
    }

    /** Kept for older app versions: guests' remaining free questions. */
    public function guestQuotaLeft(User $user): ?int
    {
        return $user->is_guest ? $this->freeLeft($user) : null;
    }
}
