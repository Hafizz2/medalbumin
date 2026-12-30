<div class="min-h-screen grid md:grid-cols-2">
    {{-- Left: who we are (the same message as the phone app's welcome screen) --}}
    <section class="hidden md:flex flex-col justify-between bg-navy text-white p-10">
        <a href="{{ route('home') }}" class="flex items-center gap-2.5 no-underline">
            <span class="w-11 h-11 rounded-xl bg-white flex items-center justify-center"><img src="{{ asset('images/medalbumin-mark.png') }}" alt="" class="w-8 h-9 object-contain"></span>
            <span class="font-display text-2xl font-bold"><span class="text-white">Med</span><span class="text-accent">Albumin</span></span>
        </a>
        <div class="flex flex-col gap-5 max-w-md">
            <h1 class="font-display text-5xl leading-[1.05] tracking-tight">Study with focus.<br><span class="text-accent">Pass with confidence.</span></h1>
            <p class="text-haze text-lg">Questions, notes and past exams for residents, medical students and high school students in Ethiopia.</p>
            <div class="flex flex-wrap gap-2 text-sm">
                @foreach (['Every answer explained', 'Find your weak areas', 'Same account as the phone app'] as $chip)
                    <span class="rounded-full bg-navy-2 px-3 py-1.5 text-haze-3">✓ {{ $chip }}</span>
                @endforeach
            </div>
        </div>
        <p class="text-xs text-haze-2">One account works on 1 phone and 1 computer.</p>
    </section>

    {{-- Right: the form --}}
    <section class="flex items-center justify-center p-6">
        <div class="w-full max-w-sm flex flex-col gap-5">
            <x-brand class="md:hidden" :href="route('webapp.welcome')" />

            @if (session('status'))
                <div class="rounded-2xl bg-warn-bg text-warn text-sm p-3">{{ session('status') }}</div>
            @endif

            @if ($limit)
                <div class="card card-pad flex flex-col gap-3">
                    <h2 class="font-display text-xl font-semibold">Your account is open on another computer</h2>
                    <p class="text-sm text-slate">One account works on 1 phone and 1 computer. Sign out <strong>{{ $limit['name'] }}</strong>{{ $limit['last_seen'] ? ' (last used '.$limit['last_seen'].')' : '' }} to continue here. Your progress is kept.</p>
                    <div class="flex gap-2 justify-end">
                        <button type="button" class="btn btn-light" wire:click="$set('limit', null)">Cancel</button>
                        <button type="button" class="btn btn-primary" wire:click="replace" wire:loading.attr="disabled">Sign it out</button>
                    </div>
                </div>
            @elseif ($step === 'verify')
                <form wire:submit="verify" class="flex flex-col gap-4">
                    <div>
                        <h2 class="font-display text-3xl font-semibold">Check your email</h2>
                        <p class="text-sm text-muted mt-1">Enter the 6-digit code we sent to {{ $masked }}.</p>
                    </div>
                    <label class="label">Code<input class="field mono tracking-[0.4em] text-lg" inputmode="numeric" maxlength="6" autocomplete="one-time-code" wire:model="code" autofocus>@error('code')<span class="error">{{ $message }}</span>@enderror</label>
                    @if ($error)<span class="error">{{ $error }}</span>@endif
                    <button class="btn btn-primary" wire:loading.attr="disabled">Create my account</button>
                    <button type="button" class="text-sm text-teal" wire:click="$set('step', 'form')">Back</button>
                </form>
            @else
                <div>
                    <h2 class="font-display text-3xl font-semibold">{{ $mode === 'signup' ? 'Create your free account' : 'Welcome back' }}</h2>
                    <p class="text-sm text-muted mt-1">{{ $mode === 'signup' ? 'Takes a minute. We’ll email you a code to confirm it’s you.' : 'Sign in to continue where you left off — on any computer.' }}</p>
                </div>
                <div class="flex rounded-2xl bg-chip p-1" role="tablist">
                    @foreach (['signin' => 'Sign in', 'signup' => 'Create account'] as $m => $label)
                        <button type="button" role="tab" aria-selected="{{ $mode === $m ? 'true' : 'false' }}" wire:click="switchMode('{{ $m }}')"
                                class="flex-1 h-10 rounded-xl text-sm {{ $mode === $m ? 'bg-white font-semibold' : 'text-slate' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <form wire:submit="{{ $mode === 'signup' ? 'signUp' : 'signIn' }}" class="flex flex-col gap-3">
                    @if ($mode === 'signup')
                        <label class="label">Full name<input class="field" autocomplete="name" wire:model="name">@error('name')<span class="error">{{ $message }}</span>@enderror</label>
                    @endif
                    <label class="label">Email<input type="email" class="field" autocomplete="email" wire:model="email">@error('email')<span class="error">{{ $message }}</span>@enderror</label>
                    <label class="label">Password<input type="password" class="field" autocomplete="{{ $mode === 'signup' ? 'new-password' : 'current-password' }}" wire:model="password">@error('password')<span class="error">{{ $message }}</span>@enderror</label>
                    @if ($error)<span class="error">{{ $error }}</span>@endif
                    <button class="btn btn-primary mt-1" wire:loading.attr="disabled">{{ $mode === 'signup' ? 'Continue' : 'Sign in' }}</button>
                </form>
                @if ($telegram)
                    <a href="{{ route('auth.telegram.redirect', ['intent' => 'webapp']) }}" class="btn btn-light no-underline">Continue with Telegram</a>
                @endif
                @unless (auth()->user()?->is_guest)
                    <div class="flex items-center gap-3 text-xs text-muted"><span class="h-px flex-1 bg-line"></span>or<span class="h-px flex-1 bg-line"></span></div>
                    <button type="button" wire:click="tryFree" class="btn btn-light">Try {{ app(\App\Services\ContentAccess::class)->guestQuestionLimit() }} free questions — no account</button>
                @endunless
                <p class="text-xs text-muted text-center">Forgot your password? Reset it in the MedAlbumin phone app. · <a href="{{ route('legal.privacy') }}">Privacy</a> · <a href="{{ route('legal.terms') }}">Terms</a></p>
            @endif
        </div>
    </section>
</div>
