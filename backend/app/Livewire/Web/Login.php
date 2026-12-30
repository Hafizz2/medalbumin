<?php

namespace App\Livewire\Web;

use App\Exceptions\DeviceLimitException;
use App\Models\User;
use App\Services\AuthService;
use App\Services\EmailCodeService;
use App\Services\Telegram\TelegramLogin;
use App\Web\WebSession;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Web app sign-in / sign-up: email + password (sign-up confirmed by an emailed code), or Telegram. */
#[Layout('components.layouts.webapp', ['bare' => true])]
#[Title('Sign in')]
class Login extends Component
{
    #[Url] public string $mode = 'signin';   // signin | signup

    public string $step = 'form';           // form | verify
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $code = '';
    public ?string $error = null;
    public ?string $masked = null;
    /** Another computer holds the web slot: [id, name, last_seen] */
    public ?array $limit = null;

    public function mount(): void
    {
        // Guests trying the free questions may come here to sign up or sign in.
        if (auth()->check() && session('web_device_id') && ! auth()->user()->is_guest) {
            $this->redirectRoute('webapp.home', navigate: true);
        }
    }

    public function switchMode(string $mode): void
    {
        $this->mode = $mode === 'signup' ? 'signup' : 'signin';
        $this->step = 'form';
        $this->error = null;
        $this->resetValidation();
    }

    public function signIn(WebSession $web): void
    {
        $this->validate(['email' => ['required', 'email'], 'password' => ['required', 'string', 'max:100']]);
        $key = 'web-login:'.Str::lower($this->email).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $this->error = 'Too many attempts. Try again in a few minutes.';

            return;
        }
        $user = User::query()->where('email', Str::lower(trim($this->email)))->where('is_staff', false)->first();
        if (! $user || ! $user->password || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($key, 300);
            $this->error = 'Email or password is incorrect.';

            return;
        }
        if (! $user->email_verified_at) {
            $this->error = 'Please confirm your email first (use “Create account” to get a new code).';

            return;
        }
        RateLimiter::clear($key);
        $this->finish($web, $user);
    }

    /** "Try the free questions" without an account. Progress carries over on sign-up. */
    public function tryFree(WebSession $web): void
    {
        if (! $web->startGuest(request())) {
            $this->error = 'Too many attempts. Try again later.';

            return;
        }
        $this->redirectRoute(auth()->user()->audience ? 'webapp.home' : 'webapp.hub');
    }

    public function signUp(EmailCodeService $codes): void
    {
        $key = 'web-signup:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->error = 'Too many attempts. Try again in a few minutes.';

            return;
        }
        RateLimiter::hit($key, 3600);
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'max:100', Password::min(8)->letters()->numbers()],
        ]);
        $email = Str::lower(trim($this->email));
        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->error = 'An account with this email already exists. Sign in instead.';

            return;
        }
        try {
            $sent = $codes->send($email, 'signup', ['name' => trim($this->name), 'password' => Hash::make($this->password)], trim($this->name), request()->ip());
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->error = collect($e->errors())->flatten()->first();

            return;
        }
        $this->masked = $sent['masked'] ?? $email;
        $this->step = 'verify';
        $this->error = null;
    }

    public function verify(EmailCodeService $codes, AuthService $auth, WebSession $web): void
    {
        $this->validate(['code' => ['required', 'digits:6']]);
        $email = Str::lower(trim($this->email));
        try {
            $row = $codes->verify($email, 'signup', $this->code);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->error = collect($e->errors())->flatten()->first();

            return;
        }
        $user = User::withTrashed()->where('email', $email)->first();
        if (! $user) {
            $payload = $row->payload ?? [];
            $attrs = ['name' => $payload['name'] ?? null, 'email' => $email, 'email_verified_at' => now(), 'password' => $payload['password'] ?? null];
            $guest = auth()->user();
            if ($guest instanceof User && $guest->is_guest) {
                // The guest becomes the account: answers, sessions and the score stay.
                $guest->forceFill($attrs + ['is_guest' => false])->save();
                $user = $guest;
            } else {
                $user = User::query()->forceCreate($attrs);
            }
        }
        $codes->consume($row);
        app(\App\Services\Payments\PaymentEmails::class)->afterSignup($user);
        $this->finish($web, $user);
    }

    /** Sign the other computer out and continue here. */
    public function replace(WebSession $web): void
    {
        $user = User::query()->find($this->limit['user_id'] ?? 0);
        $user && $this->finish($web, $user, (int) $this->limit['device_id']);
    }

    private function finish(WebSession $web, User $user, ?int $replace = null): void
    {
        try {
            $web->signIn($user, request(), $replace);
        } catch (DeviceLimitException $e) {
            $d = $e->devices()->first();
            $this->limit = ['user_id' => $user->id, 'device_id' => $d?->id, 'name' => $d?->name ?: 'another computer', 'last_seen' => $d?->last_seen_at?->diffForHumans()];

            return;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->error = collect($e->errors())->flatten()->first();

            return;
        }
        $this->redirectRoute($user->audience ? 'webapp.home' : 'webapp.hub');
    }

    public function render(TelegramLogin $telegram)
    {
        return view('livewire.web.login', ['telegram' => $telegram->isConfigured()]);
    }
}
