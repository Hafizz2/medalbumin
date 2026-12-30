<?php

namespace App\Livewire\Web;

use App\Livewire\Web\Concerns\StartsQuiz;
use App\Models\Paper;
use App\Http\Controllers\Api\V1\StudyController;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Past exam papers (exit / qualification / block), by year. */
#[Layout('components.layouts.webapp')]
#[Title('Past questions')]
class Papers extends Component
{
    use StartsQuiz;

    #[Url] public string $category = 'exit';
    public ?string $error = null;

    /** Practice or mock exam? The paper's own time limit is used for the mock. */
    public function open(int $paperId): void
    {
        $paper = Paper::query()->published()->withCount('questions')->findOrFail($paperId);
        $this->askMode(['source' => 'paper', 'paper_id' => $paper->id], $paper->label(), (int) $paper->questions_count, $paper->time_limit_minutes);
    }

    public function render()
    {
        $category = in_array($this->category, ['exit', 'qualification', 'block'], true) ? $this->category : 'exit';
        $res = ApiBridge::call(StudyController::class, 'papers', ['category' => $category, 'audience' => auth()->user()->audience ?? 'medical']);

        return view('livewire.web.papers', ['rows' => $res['data'], 'grouped' => $category === 'block']);
    }
}
