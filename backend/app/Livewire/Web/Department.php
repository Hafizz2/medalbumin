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

    public function render()
    {
        $d = ApiBridge::call(StudyController::class, 'department', args: ['department' => DepartmentModel::query()->findOrFail($this->departmentId)]);

        return view('livewire.web.department', ['d' => $d])->title($d['name']);
    }
}
