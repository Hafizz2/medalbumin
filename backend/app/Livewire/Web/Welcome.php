<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\CatalogController;
use App\Services\ContentAccess;
use App\Web\ApiBridge;
use App\Web\WebSession;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The web app's first screen, the same as the phone app's welcome:
 * "Try N free questions" (no account), "Create a free account", "Log in".
 */
#[Layout('components.layouts.webapp', ['bare' => true])]
#[Title('Welcome')]
class Welcome extends Component
{
    public ?string $error = null;

    public function mount(): void
    {
        if (auth()->check() && session('web_device_id')) {
            $this->redirectRoute(auth()->user()->audience ? 'webapp.home' : 'webapp.hub', navigate: true);
        }
    }

    public function tryFree(WebSession $web): void
    {
        if (! $web->startGuest(request())) {
            $this->error = 'Too many attempts from this network. Try again later, or create a free account.';

            return;
        }
        // Pick a category first; each of the three has its own free questions.
        $this->redirectRoute(auth()->user()->audience ? 'webapp.home' : 'webapp.hub');
    }

    public function render(ContentAccess $access)
    {
        // The same numbers as the phone app's welcome (GET /config → counts).
        $counts = ApiBridge::call(CatalogController::class, 'config')['counts'] ?? [];

        return view('livewire.web.welcome', ['free' => $access->guestQuestionLimit(), 'counts' => $counts]);
    }
}
