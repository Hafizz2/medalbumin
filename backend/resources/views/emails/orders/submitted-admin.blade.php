<x-mail::message>
# New payment to review

<x-mail::table>
| | |
|:--|:--|
| Order | **{{ $order->code }}** |
| Student | {{ $order->user->name }} · {{ $order->user->email ?? $order->user->phone }} |
| Amount | {{ $order->currency }} {{ number_format((float) $order->amount, 2) }} |
| Method | {{ $order->method?->name }} |
| Transaction | {{ $order->transaction_number ?? '—' }} |
| Screenshot | {{ $order->screenshot_path ? 'Yes' : 'No' }} |
| Sent | {{ $order->submitted_at?->format('j M Y, H:i') }} |
</x-mail::table>

Confirm the money is in the account before you approve.

<x-mail::button :url="$url">
Review it
</x-mail::button>
</x-mail::message>
