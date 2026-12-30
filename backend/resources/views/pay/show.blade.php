@extends('pay.layout')
@section('title', 'Get full access')

@section('top')
    @if ($fromLink)
        <form method="post" action="{{ route('pay.leave') }}">@csrf<button class="copy" type="submit">Not {{ $user->shortName() }}?</button></form>
    @endif
@endsection

@section('content')
    @php $money = fn ($v, $c = 'ETB') => $c.' '.number_format((float) $v, 2); @endphp

    @if (session('status'))<div class="note ok" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="note err" role="alert">{{ $errors->first() }}</div>@endif

    @if ($until)
        <div class="note ok"><strong>Your full access is active</strong> until {{ $until->format('j F Y') }}. Paying again adds the new plan after that date.</div>
    @endif

    <h1>Hi {{ $user->shortName() }}</h1>
    <p class="muted" style="margin:0 0 16px">Full access opens every question, past paper and note, in the app and on the web.</p>

    @if (! $order)
        <div class="card"><h2>No plans available right now</h2><p class="muted" style="margin:0">Please check back later, or contact us on Telegram.</p></div>

    @elseif ($order->status === \App\Models\Order::PENDING)
        <div class="card">
            <span class="badge info">Pending review</span>
            <h2 style="margin-top:10px">We are checking your payment</h2>
            <p style="margin:0 0 6px">{{ $reviewHours }}</p>
            <p class="muted" style="margin:0">You will get an email and a notification in the app as soon as it is approved.</p>
            <div style="margin-top:12px">
                <div class="row"><span class="k">Order</span><span class="v mono">{{ $order->code }}</span></div>
                <div class="row"><span class="k">Plan</span><span class="v">{{ $order->plan?->name }}</span></div>
                <div class="row"><span class="k">Amount</span><span class="v">{{ $money($order->amount, $order->currency) }}</span></div>
                <div class="row"><span class="k">Paid with</span><span class="v">{{ $order->method?->name }}</span></div>
                @if ($order->transaction_number)<div class="row"><span class="k">Transaction</span><span class="v mono">{{ $order->transaction_number }}</span></div>@endif
                @if ($order->screenshot_path)<div class="row"><span class="k">Screenshot</span><span class="v"><a href="{{ route('pay.screenshot', $order) }}" target="_blank" rel="noopener">View</a></span></div>@endif
                <div class="row"><span class="k">Sent</span><span class="v">{{ $order->submitted_at?->format('j M Y, H:i') }}</span></div>
            </div>
        </div>

    @else
        @if ($order->status === \App\Models\Order::REJECTED)
            <div class="note warn" role="alert"><strong>We could not confirm your last payment.</strong><br>{{ $order->reject_reason }}<br>Fix the details below and send them again.</div>
        @endif

        @if ($plans->count() > 1)
            <div class="plans" role="radiogroup" aria-label="Plan">
                @foreach ($plans as $p)
                    <a class="plan {{ $order->plan_id === $p->id ? 'on' : '' }}" href="{{ route('pay.show', ['plan' => $p->id]) }}" role="radio" aria-checked="{{ $order->plan_id === $p->id ? 'true' : 'false' }}">
                        <span class="pname">{{ $p->name }}</span>
                        <span class="pprice">{{ $money($p->price, $p->currency) }}</span>
                        <span class="muted">{{ $p->durationLabel() }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        {{-- What to send: the amount and the order code, each with Copy. --}}
        <div class="card pay">
            <span class="step">1</span>
            <div class="grow">
                <h2>Send exactly</h2>
                <div class="amount"><span class="big">{{ $money($order->amount, $order->currency) }}</span><button type="button" class="copy" data-copy="{{ number_format((float) $order->amount, 2, '.', '') }}">Copy</button></div>
                <div class="code"><span class="k">Write this code in the payment reason</span><span class="chip mono">{{ $order->code }}</span><button type="button" class="copy" data-copy="{{ $order->code }}">Copy</button></div>
            </div>
        </div>

        <form class="card pay" method="post" action="{{ route('pay.submit') }}" enctype="multipart/form-data" id="payform">
            @csrf
            <input type="hidden" name="order" value="{{ $order->code }}">
            <span class="step">2</span>
            <div class="grow">
                <h2>To this account</h2>
                @forelse ($methods as $m)
                    <label class="opt">
                        <input type="radio" name="payment_method_id" value="{{ $m->id }}" required @checked((int) old('payment_method_id', $order->payment_method_id ?? ($loop->first ? $m->id : 0)) === $m->id)>
                        <span class="oname">{{ $m->name }}</span>
                        <div class="details">
                            @if ($m->account_number)<div class="acct"><span class="big mono">{{ $m->account_number }}</span><button type="button" class="copy" data-copy="{{ $m->account_number }}">Copy</button></div>@endif
                            @if ($m->account_name)<div class="muted">{{ $m->account_name }}</div>@endif
                            @if ($m->instructions)<p class="muted" style="margin:6px 0 0;white-space:pre-line">{{ $m->instructions }}</p>@endif
                        </div>
                    </label>
                @empty
                    <p class="note warn">Payment methods are being set up. Please check back soon or contact us on Telegram.</p>
                @endforelse
            </div>

            <span class="step">3</span>
            <div class="grow">
                <h2>Then show us the payment</h2>
                <label class="f" for="tx">Transaction number</label>
                <input id="tx" type="text" name="transaction_number" value="{{ old('transaction_number') }}" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="100" placeholder="From the SMS or receipt, e.g. FT24123ABC9">

                <div class="or"><span>and / or</span></div>

                {{-- Photo uploader: tap to choose, or drop a picture; shows a preview before sending. --}}
                <label class="drop" id="drop" for="shot">
                    <input id="shot" type="file" name="screenshot" accept="image/jpeg,image/png,image/webp">
                    <span class="empty">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="9" cy="9" r="2"/><path d="m21 15-4.5-4.5L5 21"/></svg>
                        <strong>Add a screenshot</strong>
                        <span class="muted">Tap to choose a photo, or drop it here · JPG, PNG or WebP, up to 5 MB</span>
                    </span>
                    <span class="filled" hidden>
                        <img id="preview" alt="Your screenshot">
                        <span class="meta"><strong id="fname"></strong><span class="muted" id="fsize"></span></span>
                        <button type="button" class="copy" id="remove">Remove</button>
                    </span>
                </label>
                <p class="note err" id="ferr" role="alert" hidden></p>
                @if ($order->status === \App\Models\Order::REJECTED && $order->screenshot_path)<p class="muted" style="margin:8px 0 0">Your earlier screenshot is kept unless you add a new one.</p>@endif

                <button class="btn" type="submit" @disabled($methods->isEmpty())>Send for review</button>
                <p class="muted center" style="margin:10px 0 0">{{ $reviewHours }}</p>
            </div>
        </form>
    @endif
    @if ($lastApproved && ! $until)
        <p class="muted">Your last plan ({{ $lastApproved->plan?->name }}) has ended.</p>
    @endif
@endsection
