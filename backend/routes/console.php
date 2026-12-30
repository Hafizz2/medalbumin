<?php

use App\Jobs\SendPushCampaign;
use App\Models\Exam;
use App\Models\OtpCode;
use App\Models\PushCampaign;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\AnalyticsService;
use App\Services\NotificationScheduler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
| Run the scheduler every minute on the server:
|   * * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
| and a queue worker:  php artisan queue:work --tries=1 --timeout=3600
*/

// Scheduled push notifications from Admin → Push notifications.
Schedule::call(function () {
    PushCampaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
        ->each(fn ($c) => SendPushCampaign::dispatch($c->id));
})->name('push:scheduled')->everyMinute()->withoutOverlapping();

// Grand mocks: go live at start, results out when the window ends, reminders before.
Schedule::call(function () {
    Exam::query()->where('status', 'scheduled')->where('starts_at', '<=', now())->update(['status' => 'live']);
    Exam::query()->where('status', 'live')->get()
        ->filter(fn ($e) => now()->greaterThan($e->ends_at ?? $e->starts_at->copy()->addMinutes($e->duration_minutes + 60)))
        ->each(fn ($e) => $e->update(['status' => 'results_out']));

    foreach (['day' => [now()->addDay()->subMinutes(5), now()->addDay(), 'tomorrow'], 'hour' => [now()->addHour()->subMinutes(5), now()->addHour(), 'in 1 hour']] as $kind => [$from, $to, $when]) {
        Exam::query()->where('status', 'scheduled')->whereBetween('starts_at', [$from, $to])->get()->each(function (Exam $exam) use ($kind, $when) {
            $col = 'reminded_'.$kind.'_at';
            $userIds = DB::table('exam_registrations')->where('exam_id', $exam->id)->whereNull($col)->pluck('user_id');
            User::query()->whereIn('id', $userIds)->each(fn ($u) => $u->notify(AppNotification::examReminder($exam->id, $exam->title, $when)));
            DB::table('exam_registrations')->where('exam_id', $exam->id)->whereIn('user_id', $userIds)->update([$col => now()]);
        });
    }
})->name('exams:tick')->everyFiveMinutes()->withoutOverlapping();

// Daily study reminders, streak-at-risk and exam countdown are planned by the app on each phone
// (mobile/src/lib/reminders.ts), so the server no longer pushes them.

// Automatic notifications (see App\Services\NotificationScheduler).
Schedule::call(function (NotificationScheduler $n) {
    $n->announceExams();
    $n->examResults();
    $n->announcePapers();
})->name('notify:content')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn (NotificationScheduler $n) => $n->planExpiring())->name('notify:plan-expiring')->dailyAt('10:00');
Schedule::call(fn (NotificationScheduler $n) => $n->cardsDue())->name('notify:cards-due')->dailyAt('17:00');
Schedule::call(fn (NotificationScheduler $n) => $n->weeklySummary())->name('notify:weekly')->weeklyOn(0, '18:00');

Schedule::call(fn (AnalyticsService $a) => $a->refreshQuestionQuality())->name('questions:quality')->dailyAt('02:30');

Schedule::call(fn () => OtpCode::query()->where('created_at', '<', now()->subDay())->delete())->name('otp:prune')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
