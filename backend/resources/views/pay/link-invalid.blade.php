@extends('pay.layout')
@section('title', $expired ? 'Link expired' : 'Link not valid')

@section('content')
    <div class="card">
        <h1>{{ $expired ? 'This link has expired' : 'This link is not valid' }}</h1>
        <p class="muted" style="margin:0">{{ $expired
            ? 'Payment links work for 7 days. Ask for a new one below — it only takes a moment.'
            : 'The link may be incomplete or changed. Ask for a new one below.' }}</p>
        <a class="btn" href="{{ route('pay.new-link') }}">Get a new link</a>
    </div>
@endsection
