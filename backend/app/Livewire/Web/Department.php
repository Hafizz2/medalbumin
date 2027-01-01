<?php

namespace App\Livewire\Web;

use App\Livewire\Web\Concerns\StartsQuiz;
use App\Http\Controllers\Api\V1\StudyController;
use App\Models\Department as DepartmentModel;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Department / subject → subcategories (and topics) → start practice. */
#[Layout('components.layouts.webapp')]
class Department extends Component
{
    use StartsQuiz;

    public int $departmentId;
    public ?string $error = null;

    public function mount(DepartmentModel $department): void
    {
        abort_unless($department->is_active, 404);
        $this->departmentId = $department->id;
    }

    public function practise(int $subcategoryId, ?int $topicId = null, ?string $title = null, int $available = 20): void
    {
        $this->askMode(array_filter(['source' => 'subcategory', 'subcategory_ids' => [$subcategoryId], 'topic_id' => $topicId, 'size' => 20, 'title' => $title]), (string) $title, max(1, min(20, $available)));
    }

    public function practiseAll(string $title, int $available = 20): void
    {
        $this->askMode(['source' => 'builder', 'department_ids' => [$this->departmentId], 'pools' => ['all'], 'size' => 20, 'title' => $title], $title, max(1, min(20, $available)));
    }

    /** The department page's two choices: study mode (20, answers as you go) or exam mode (50, timed). */
    public function startMode(string $mode): void
    {
        $timed = $mode === 'timed';
        $res = ApiBridge::attempt(\App\Http\Controllers\Api\V1\QuizController::class, 'start', [
            'source' => 'builder', 'department_ids' => [$this->departmentId], 'pools' => ['all'],
            'size' => $timed ? 50 : 20, 'mode' => $timed ? 'timed' : 'practice',
            'title' => DepartmentModel::query()->findOrFail($this->departmentId)->name,
        ], verb: 'POST');
        $res['ok']
            ? $this->redirectRoute('webapp.quiz', ['session' => $res['data']['session']['id']], navigate: true)
            : $this->error = $res['message'];
    }

    public function render()
    {
        $d = ApiBridge::call(StudyController::class, 'department', args: ['department' => DepartmentModel::query()->findOrFail($this->departmentId)]);

        return view('livewire.web.department', ['d' => $d])->title($d['name']);
    }
}
