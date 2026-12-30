<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\ExpoPushChannel;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * One notification shape for the whole app. It is stored for the in-app list
 * and sent as a push. `type` picks the icon and category in the app,
 * `route`/`params` say which screen to open when tapped, and `vars` let the
 * app (and the push) show the text in the student's language.
 */
class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Category of each type. Students can switch categories off, except "account". */
    public const CATEGORIES = [
        'reminder' => 'reminders',
        'streak' => 'reminders',
        'exam_countdown' => 'reminders',
        'cards_due' => 'reminders',
        'weekly_summary' => 'reminders',
        'new_exam' => 'exams',
        'exam_reminder' => 'exams',
        'exam_results' => 'exams',
        'new_content' => 'content',
        'faculty_answer' => 'community',
        'reply' => 'community',
        'announcement' => 'updates',
        'promo' => 'promos',
        'access_active' => 'account',
        'access_ending' => 'account',
        'payment_approved' => 'account',
        'payment_rejected' => 'account',
        'plan_expiring' => 'account',
        'referral' => 'account',
        'report_fixed' => 'account',
        'verification' => 'account',
        'warning' => 'account',
        'test' => 'account',
    ];

    /** Categories a student can turn off in the app. */
    public const OPTIONAL = ['reminders', 'exams', 'content', 'community', 'updates', 'promos'];

    public function __construct(
        public string $type,
        public string $title,
        public string $body,
        public ?string $route = null,
        public array $params = [],
        public bool $push = true,
        public array $vars = [],
        public ?string $image = null,
        public ?string $action = null,
    ) {}

    public static function category(string $type): string
    {
        return self::CATEGORIES[$type] ?? 'updates';
    }

    public function via(object $notifiable): array
    {
        $on = ! $notifiable instanceof User || $notifiable->wantsNotifications(self::category($this->type));
        if (! $on && self::category($this->type) === 'promos') {
            return []; // promotions switched off: don't even store them
        }

        if (! $this->push || ! $on) {
            return ['database'];
        }

        // Phones (Expo → APNs / FCM) and, when set up, browsers that use the web app.
        return app(\App\Services\WebPushService::class)->isConfigured()
            ? ['database', ExpoPushChannel::class, WebPushChannel::class]
            : ['database', ExpoPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return array_filter([
            'type' => $this->type,
            'category' => self::category($this->type),
            'title' => $this->title,
            'body' => $this->body,
            'route' => $this->route,
            'params' => $this->params ?: null,
            'vars' => $this->vars ?: null,
            'image' => $this->image,
            'action' => $this->action,
        ], fn ($v) => $v !== null);
    }

    // ---- Named constructors. English text here; the app shows each in the student's language. ----

    /*
     * Account notifications are shown inside the apps, so they never mention payments,
     * prices or where to pay (App Store 3.1.1 / 3.1.3, Google Play Payments).
     * Payment details (rejections, links) go by email only.
     */

    /** Sent when an admin approves a website payment. The app refreshes access when it arrives. */
    public static function accessActive(string $until): self
    {
        return new self('access_active', 'Your full access is active', "Every question, past paper and note is now open, until {$until}.", 'Plans', vars: ['date' => $until]);
    }

    /** @deprecated kept for older callers; sends the same message as accessActive(). */
    public static function paymentApproved(string $planName, string $until): self
    {
        return self::accessActive($until);
    }

    public static function planExpiring(string $until, int $days): self
    {
        return new self('access_ending', 'Your full access ends soon', "Full access ends on {$until} ({$days} days).", 'Plans', vars: ['date' => $until, 'days' => $days]);
    }

    public static function facultyAnswered(int $questionId, string $excerpt): self
    {
        $excerpt = mb_strimwidth($excerpt, 0, 80, '…');

        return new self('faculty_answer', 'Faculty answered your doubt', "“{$excerpt}”", 'Discussion', ['questionId' => $questionId], vars: ['excerpt' => $excerpt]);
    }

    public static function replied(int $questionId, string $name, string $excerpt): self
    {
        $excerpt = mb_strimwidth($excerpt, 0, 80, '…');

        return new self('reply', "{$name} replied to you", "“{$excerpt}”", 'Discussion', ['questionId' => $questionId], vars: ['name' => $name, 'excerpt' => $excerpt]);
    }

    public static function newExam(int $examId, string $title, string $when): self
    {
        return new self('new_exam', 'New mock exam: '.$title, "Starts {$when}. Take it under real exam timing and see where you stand.", 'LiveMock', ['examId' => $examId], vars: ['title' => $title, 'when' => $when], action: 'register');
    }

    public static function examReminder(int $examId, string $title, string $when): self
    {
        return new self('exam_reminder', $title.' '.$when, 'You are registered. Good luck!', 'LiveMock', ['examId' => $examId], vars: ['title' => $title, 'when' => $when]);
    }

    public static function examResults(int $examId, string $title, int $sessionId, ?int $rank, int $score): self
    {
        // No national rank while leaderboards are off (v1).
        $rank = \App\Support\Features::on('leaderboard') ? $rank : null;
        $body = $rank ? "You scored {$score}% and ranked #{$rank}. See your full report." : "You scored {$score}%. See your answers and explanations.";

        return new self('exam_results', 'Results are out: '.$title, $body, 'Result', ['sessionId' => $sessionId], vars: ['title' => $title, 'rank' => $rank, 'score' => $score]);
    }

    public static function newPaper(int $paperId, string $title): self
    {
        return new self('new_content', 'New past paper: '.$title, 'Practise it now with full explanations.', 'PastPapers', ['paperId' => $paperId], vars: ['title' => $title]);
    }

    public static function referralReward(string $friend): self
    {
        return new self('referral', 'You earned a free month', "{$friend} joined with your invite. 1 month of full access was added for you.", 'Plans', vars: ['name' => $friend]);
    }

    public static function streakAtRisk(int $days): self
    {
        return new self('streak', 'Keep your streak alive 🔥', "10 questions before midnight keeps your {$days}-day streak going.", 'QuizBuilder', vars: ['days' => $days]);
    }

    public static function studyReminder(): self
    {
        return new self('reminder', 'Time to study', 'Your plan for today is ready. A few questions now go a long way.', 'StudyPlan');
    }

    public static function examCountdown(string $exam, int $days): self
    {
        return new self('exam_countdown', "{$days} days to your {$exam}", 'Stay on plan: a timed mock this week shows where you stand.', 'StudyPlan', vars: ['exam' => $exam, 'days' => $days]);
    }

    public static function weeklySummary(int $answered, int $accuracy, int $streak): self
    {
        return new self('weekly_summary', 'Your week in MedAlbumin', "{$answered} questions · {$accuracy}% correct · {$streak}-day streak. Keep it going!", 'Progress', vars: ['answered' => $answered, 'accuracy' => $accuracy, 'streak' => $streak]);
    }

    public static function cardsDue(int $count): self
    {
        return new self('cards_due', "{$count} flashcards are due", 'A 5-minute review now helps you remember them for the exam.', 'Flashcards', vars: ['count' => $count]);
    }

    public static function test(): self
    {
        return new self('test', 'Notifications are working', 'This is a test from MedAlbumin. You’ll get reminders and exam news like this.', 'Notifications');
    }
}
