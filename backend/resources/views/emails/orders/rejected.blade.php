<x-mail::message>
# We couldn’t confirm your payment

Hi {{ $name }},

We checked your payment for order **{{ $order->code }}** but couldn’t confirm it. Here is what our team noted:

<x-mail::panel>
{{ $order->reject_reason }}
</x-mail::panel>

You can correct the details and send them again from your payment page. If the money already left your account, just reply to this email with the receipt and we’ll sort it out.

<x-mail::button :url="$url">
Fix and resend
</x-mail::button>

Thanks for your patience,<br>
The MedAlbumin team
</x-mail::message>
