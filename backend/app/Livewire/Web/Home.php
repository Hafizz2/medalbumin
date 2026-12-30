<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\QuizController;
use App\Http\Controllers\Api\V1\StudyController;
use App\Support\Audience;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Category home: residents → departments; medical → readiness + shortcuts; high school → grade → subjects. */
#[Layout('components.layouts.webapp')]
#[Title('Home')]
class Home extends Component
{
    use \App\Livewire\Web\Concerns\StartsQuiz;

    #[Url] public ?int $grade = null;
    #[Url] public string $mode = 'questions';   // high school: questions | notes
    public ?string $error = null;

    public function mount(): void
    {
        if (! auth()->user()->audience) {
            $this->redirectRoute('webapp.hub', navigate: true);
        }
        $this->grade ??= session('webapp.grade');
    }

    public function setGrade(int $grade): void
    {
        abort_unless(in_array($grade, Audience::GRADES, true), 422);
        $this->grade = $grade;
        session(['webapp.grade' => $grade]);
    }

    /** Medical home: open a past paper from the library. */
    public function openPaper(int $paperId): void
    {
        $paper = \App\Models\Paper::query()->published()->withCount('questions')->findOrFail($paperId);
        $this->askMode(['source' => 'paper', 'paper_id' => $paper->id], $paper->label(), (int) $paper->questions_count, $paper->time_limit_minutes);
    }

    /** Daily challenge: 20 new or previously-missed questions from this category. */
    public function challenge(): void
    {
        $ids = collect(ApiBridge::call(StudyController::class, 'departments', ['audience' => auth()->user()->audience ?? Audience::MEDICAL])['data'])->pluck('id')->all();
        $this->start(['source' => 'builder', 'mode' => 'practice', 'size' => 20, 'pools' => ['unused', 'wrong'], 'department_ids' => $ids, 'title' => 'Daily challenge']);
    }

    /** Guests and free accounts: practise the free questions not answered yet. */
    public function startFree(): void
    {
        $res = ApiBridge::attempt(QuizController::class, 'start', ['source' => 'builder', 'mode' => 'practice', 'size' => 60, 'pools' => ['unused'], 'title' => 'Free questions'], verb: 'POST');
        if (! $res['ok']) {
            $res = ApiBridge::attempt(QuizController::class, 'start', ['source' => 'builder', 'mode' => 'practice', 'size' => 60, 'pools' => ['all'], 'title' => 'Free questions'], verb: 'POST');
        }
        $res['ok'] ? $this->redirectRoute('webapp.quiz', ['session' => $res['data']['session']['id']], navigate: true) : $this->error = $res['message'];
    }

    private function start(array $body): void
    {
        $res = ApiBridge::attempt(QuizController::class, 'start', $body, verb: 'POST');
        $res['ok'] ? $this->redirectRoute('webapp.quiz', ['session' => $res['data']['session']['id']], navigate: true) : $this->error = $res['message'];
    }

    public function render()
    {
        $audience = auth()->user()->audience ?? Audience::MEDICAL;
        $home = ApiBridge::call(HomeController::class, '__invoke');
        $departments = ($audience !== Audience::HIGHSCHOOL || $this->grade)
            ? ApiBridge::call(StudyController::class, 'departments', array_filter(['audience' => $audience, 'grade' => $audience === Audience::HIGHSCHOOL ? $this->grade : null]))['data']
            : [];

        $announcements = ApiBridge::call(AnnouncementController::class, 'index', ['audience' => $audience])['data'];

        $papers = $audience === Audience::MEDICAL
            ? ApiBridge::call(StudyController::class, 'papers', ['category' => 'exit', 'audience' => $audience])['data']
            : [];

        $access = app(\App\Services\ContentAccess::class);
        $user = auth()->user();
        $plan = [
            'tier' => $access->tier($user),
            'left' => $access->freeLeft($user),
            'total' => $access->allowedIds($user)?->count(),
            'more' => max(0, $access->freeQuestionLimit() - $access->guestQuestionLimit()),
        ];

        return view('livewire.web.home', compact('audience', 'home', 'departments', 'announcements', 'papers', 'plan'));
    }
}
