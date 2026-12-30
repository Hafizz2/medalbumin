<x-mail::message>
# Your full access is active ✅

Hi {{ $name }},

We confirmed your payment for order **{{ $order->code }}**. Every question, past paper, note and video is now open{{ $until ? ' until **'.$until.'**' : '' }}.

<x-mail::panel>
**On your phone:** close and reopen MedAlbumin, or pull down on Home to refresh.<br>
**On your computer:** open the web app below.
</x-mail::panel>

<x-mail::button :url="$webUrl">
Start studying
</x-mail::button>

Good luck with your exam,<br>
The MedAlbumin team
</x-mail::message>
