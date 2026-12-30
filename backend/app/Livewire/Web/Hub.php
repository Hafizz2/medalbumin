<?php

namespace App\Livewire\Web;

use App\Services\ContentAccess;
use App\Support\Audience;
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

        // Guests can try all three categories, each with its own free questions. Picking one always
        // opens that category's Home; its free-questions row has the Start button.
        if ($user->is_guest) {
            app(ContentAccess::class)->forget($user);
        }
        $this->redirectRoute('webapp.home', navigate: true);
    }

    public function render()
    {
        return view('livewire.web.hub', ['current' => auth()->user()->audience]);
    }
}
