<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\ProgressController;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.webapp')]
#[Title('Progress')]
class Progress extends Component
{
    public function render()
    {
        return view('livewire.web.progress', [
            'overview' => ApiBridge::call(ProgressController::class, 'overview'),
            'subjects' => ApiBridge::call(ProgressController::class, 'subjects')['data'] ?? [],
        ]);
    }
}
