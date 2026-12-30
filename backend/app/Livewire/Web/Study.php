<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\StudyController;
use App\Support\Audience;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Every department / subject of the student's category, with progress. */
#[Layout('components.layouts.webapp')]
#[Title('Study')]
class Study extends Component
{
    public function render()
    {
        $audience = auth()->user()->audience ?? Audience::MEDICAL;
        $res = ApiBridge::call(StudyController::class, 'departments', ['audience' => $audience]);

        return view('livewire.web.study', ['audience' => $audience, 'departments' => $res['data'], 'total' => $res['total_questions']]);
    }
}
