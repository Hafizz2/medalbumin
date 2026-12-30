@extends('pay.layout')
@section('title', 'Open your payment page')

@section('content')
    @if (session('status'))<div class="note ok" role="status">{{ session('status') }}</div>@endif
    @error('telegram')<div class="note err" role="alert">{{ $message }}</div>@enderror
    <div class="card">
        <h1>Open your payment page</h1>
        @if ($telegram)
            <p class="muted" style="margin:0 0 4px">Signed up with Telegram? Continue with Telegram and your payment page opens right away.</p>
            <a class="btn" href="{{ route('auth.telegram.redirect', ['intent' => 'pay']) }}">Continue with Telegram</a>
            <p class="muted" style="margin:14px 0 0">Signed up with email? We email you a personal link. It works for 7 days.</p>
        @else
            <p class="muted" style="margin:0">Enter the email of your MedAlbumin account. We will email you a personal link to your payment page. It works for 7 days.</p>
        @endif
        <form method="post" action="{{ route('pay.new-link.send') }}">
            @csrf
            <label class="f" for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" inputmode="email">
            @error('email')<p class="note err" style="margin-top:8px">{{ $message }}</p>@enderror
            <button class="btn {{ $telegram ? 'light' : '' }}" type="submit">Email me a link</button>
        </form>
    </div>
    <div class="card">
        <h2>No account yet?</h2>
        <p class="muted" style="margin:0 0 4px">Create a free account in the MedAlbumin app or on the website. We send your payment link right after.</p>
        <a class="btn light" href="{{ route('webapp.login', ['mode' => 'signup']) }}">Create a free account</a>
    </div>
@endsection
