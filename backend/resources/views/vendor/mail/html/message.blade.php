<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer: who we are, how to reach us, and the legal links --}}
<x-slot:footer>
<x-mail::footer>
**MedAlbumin** · Connect knowledge. Master medicine.

Questions? Reply to this email, write to [{{ config('services.support.email') }}](mailto:{{ config('services.support.email') }}) or message us on [Telegram]({{ config('services.support.telegram') }}).

[Privacy]({{ route('legal.privacy') }}) · [Terms]({{ route('legal.terms') }}) · © {{ date('Y') }} MedAlbumin
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
