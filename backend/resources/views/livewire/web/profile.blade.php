<div class="flex flex-col gap-5">
    <div class="flex items-center gap-4">
        <span class="w-16 h-16 rounded-full bg-sky-bg text-teal flex items-center justify-center font-display text-xl font-bold overflow-hidden">
            @if ($user->avatarUrl())<img src="{{ $user->avatarUrl() }}" alt="" class="w-full h-full object-cover">@else{{ $user->initials() }}@endif
        </span>
        <div>
            <h1 class="font-display text-2xl font-semibold">{{ $user->name ?? 'Student' }}</h1>
            <p class="text-sm text-muted">{{ $user->email }}</p>
        </div>
    </div>

    <section class="card card-pad flex flex-col gap-2">
        <h2 class="h-section">Plan</h2>
        @if ($plan['active'])
            <p class="text-sm">{{ $plan['plan'] }} · active until {{ \Illuminate\Support\Carbon::parse($plan['until'])->toFormattedDateString() }}</p>
        @else
            <p class="text-sm text-slate">Free plan.{{ $plan['pending_payment'] ? ' A payment is being checked.' : '' }}</p>
        @endif
        <a href="{{ route('pay.show') }}" class="btn btn-light btn-sm self-start no-underline">{{ $plan['active'] ? 'Extend full access' : 'Get full access' }}</a>
    </section>

    <section class="card overflow-hidden">
        <div class="px-5 pt-4 pb-2">
            <h2 class="h-section">Devices</h2>
            <p class="text-xs text-muted">Your account works on {{ $devices['limits']['mobile'] ?? 1 }} phone and {{ $devices['limits']['web'] ?? 1 }} computer.</p>
        </div>
        @foreach ($devices['devices'] as $d)
            <div class="flex items-center gap-3 px-5 min-h-[56px] border-t border-divider text-sm" wire:key="dev-{{ $d['id'] }}">
                <x-icon :name="$d['platform'] === 'web' ? 'dashboard' : 'phone'"/>
                <span class="flex-1">{{ $d['name'] ?: ucfirst($d['platform']) }} @if ($d['id'] === $current)<span class="text-xs text-teal">· this computer</span>@endif</span>
                @if ($d['id'] !== $current)<button type="button" class="text-stop text-sm font-semibold" wire:click="signOutDevice({{ $d['id'] }})" wire:confirm="Sign this device out?">Sign out</button>@endif
            </div>
        @endforeach
    </section>

    @if (! $user->is_guest && app(\App\Services\Telegram\TelegramConnect::class)->isAvailable())
        <section class="card card-pad flex items-center gap-4">
            <span class="w-11 h-11 rounded-2xl bg-sky-bg flex items-center justify-center shrink-0" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="#229ED9"><path d="M21.9 4.3 18.7 19.4c-.2 1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.4-5 9.1-8.2c.4-.4-.1-.6-.6-.2L6.2 13.1 1.4 11.6c-1-.3-1-1 .2-1.5L20.5 2.9c.9-.3 1.6.2 1.4 1.4z"/></svg>
            </span>
            <div class="flex-1 min-w-0">
                <h2 class="h-section">Telegram</h2>
                <p class="text-sm text-slate">{{ $user->telegram_id ? 'Connected'.($user->telegram_username ? ' as @'.$user->telegram_username : '').'. Your account updates also come there.' : 'Get your account updates on Telegram, too.' }}</p>
            </div>
            @unless ($user->telegram_id)
                <a href="{{ route('webapp.telegram.connect') }}" target="_blank" rel="noopener" class="btn btn-light btn-sm no-underline shrink-0">Connect</a>
            @endunless
        </section>
    @endif
    @unless ($user->is_guest)
    <section class="card card-pad flex flex-col gap-2" wire:ignore
             x-data="{ s: 'loading', busy: false, async init() { this.s = window.maPush ? await window.maPush.state() : 'unsupported' }, async go(on) { this.busy = true; try { this.s = on ? await window.maPush.enable() : await window.maPush.disable() } finally { this.busy = false } } }">
        <h2 class="h-section">Notifications on this computer</h2>
        <p class="text-sm text-slate">Get a notice here when your access changes and when new exams or papers are added.</p>
        <template x-if="s === 'off'"><button type="button" class="btn btn-primary btn-sm self-start" :disabled="busy" @click="go(true)">Turn on</button></template>
        <template x-if="s === 'on'"><div class="flex items-center gap-3"><span class="text-sm text-teal font-semibold">On</span><button type="button" class="btn btn-light btn-sm" :disabled="busy" @click="go(false)">Turn off</button></div></template>
        <template x-if="s === 'blocked'"><p class="text-sm text-warn">Notifications are blocked for this site. Allow them in your browser’s site settings, then reload.</p></template>
        <template x-if="s === 'needs-install'"><p class="text-sm text-muted">On iPhone and iPad: tap Share → Add to Home Screen, open MedAlbumin from there, then turn notifications on.</p></template>
        <template x-if="s === 'unsupported'"><p class="text-sm text-muted">This browser can’t show notifications. The phone app can.</p></template>
    </section>
    @endunless
    <section class="card overflow-hidden text-sm">
        <a href="{{ route('webapp.hub') }}" wire:navigate class="flex items-center justify-between px-5 min-h-[52px] no-underline">Study category <span class="text-muted">{{ \App\Support\Audience::ALL[$user->audience ?? ''] ?? 'Choose' }}</span></a>
        <a href="{{ route('legal.privacy') }}" class="flex px-5 min-h-[52px] items-center border-t border-divider no-underline">Privacy policy</a>
        <a href="{{ route('legal.terms') }}" class="flex px-5 min-h-[52px] items-center border-t border-divider no-underline">Terms of use</a>
        <button type="button" class="w-full text-left px-5 min-h-[52px] border-t border-divider" wire:click="signOut">Sign out</button>
    </section>

    <section class="card card-pad flex flex-col gap-2">
        @if ($confirmDelete)
            <p class="text-sm">Your profile, progress, notes and devices are permanently deleted. This cannot be undone.</p>
            <div class="flex gap-2"><button type="button" class="btn btn-light btn-sm" wire:click="$set('confirmDelete', false)">Cancel</button><button type="button" class="btn btn-danger btn-sm" wire:click="deleteAccount">Delete forever</button></div>
        @else
            <button type="button" class="btn btn-danger btn-sm self-start" wire:click="$set('confirmDelete', true)">Delete account</button>
        @endif
    </section>
</div>
