<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\QuizController;
use App\Services\ContentAccess;
use App\Support\Audience;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Main category selection — the same three categories as the phone app's hub. */
#[Layout('components.layouts.webapp')]
#[Title('Choose your category')]
class Hub extends Component
{
    public function pick(string $audience): void
    {
        abort_unless(array_key_exists($audience, Audience::ALL), 422);
        $user = auth()->user();
        $user->forceFill(['audience' => $audience])->save();

        // Guests can try all three categories, each with its own free questions.
        // The first visit to a category opens them right away, like the phone app.
        if ($user->is_guest) {
            $access = app(ContentAccess::class);
            $access->forget($user);
            $left = $access->freeLeft($user);
            if ($left > 0 && $left === $access->allowedIds($user)?->count()) {
                $res = ApiBridge::attempt(QuizController::class, 'start', ['source' => 'builder', 'mode' => 'practice', 'size' => $left, 'pools' => ['unused'], 'title' => 'Free questions'], verb: 'POST');
                if ($res['ok']) {
                    $this->redirectRoute('webapp.quiz', ['session' => $res['data']['session']['id']], navigate: true);

                    return;
                }
            }
        }
        $this->redirectRoute('webapp.home', navigate: true);
    }

    public function render()
    {
        return view('livewire.web.hub', ['current' => auth()->user()->audience]);
    }
}
