<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\NoteController;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Official notes for the student's category, a department or a subcategory. */
#[Layout('components.layouts.webapp')]
#[Title('Notes')]
class Notes extends Component
{
    #[Url] public ?int $department = null;
    #[Url] public ?int $subcategory = null;
    #[Url] public string $q = '';

    public function render()
    {
        $input = array_filter([
            'department_id' => $this->department,
            'subcategory_id' => $this->subcategory,
            'q' => trim($this->q) ?: null,
            'audience' => $this->department || $this->subcategory ? null : auth()->user()->audience,
            'grade' => ! $this->department && ! $this->subcategory && auth()->user()->audience === 'highschool' ? session('webapp.grade') : null,
        ]);
        $res = ApiBridge::call(NoteController::class, 'official', $input);

        return view('livewire.web.notes', ['notes' => $res['data']]);
    }
}
