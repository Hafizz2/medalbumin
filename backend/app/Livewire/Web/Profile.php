<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Services\AccountDeletion;
use App\Services\AuthService;
use App\Web\ApiBridge;
use App\Web\WebSession;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Plan status, devices, sign out and delete account. Buying a plan happens on /account (the website). */
#[Layout('components.layouts.webapp')]
#[Title('Profile')]
class Profile extends Component
{
    public bool $confirmDelete = false;

    public function signOutDevice(int $id, AuthService $auth): void
    {
        $device = auth()->user()->devices()->active()->findOrFail($id);
        abort_if($device->id === (int) session('web_device_id'), 422);
        $auth->revokeDevice($device);
    }

    public function signOut(WebSession $web)
    {
        $web->signOut(request());

        return $this->redirectRoute('webapp.login');
    }

    public function deleteAccount(AccountDeletion $deletion, WebSession $web)
    {
        $user = auth()->user();
        $web->signOut(request());
        $deletion->delete($user);

        return $this->redirectRoute('webapp.login');
    }

    public function render()
    {
        return view('livewire.web.profile', [
            'user' => auth()->user(),
            'plan' => ApiBridge::call(PaymentController::class, 'subscription'),
            'devices' => ApiBridge::call(MeController::class, 'devices'),
            'current' => (int) session('web_device_id'),
        ]);
    }
}
