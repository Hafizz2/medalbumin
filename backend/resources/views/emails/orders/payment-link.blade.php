<x-mail::message>
@if ($purpose === 'reminder')
# You finished your free questions 🎉

Hi {{ $name }},

Well done, you answered all {{ $free }} free questions. Keep the momentum going: full access opens every question, past paper, note and video, on your phone and your computer.
@elseif ($purpose === 'new_link')
# Your payment link

Hi {{ $name }},

Here is a fresh link to your MedAlbumin payment page.
@else
# Welcome to MedAlbumin

Hi {{ $name }},

Your free account is ready. You have **{{ $free }} free questions** to start with:

- Exam-style questions with an explanation for every answer
- Practice mode, or a timed mock exam like the real one
- Your progress and weak topics, on your phone and computer

When you want everything, get full access on our website.
@endif

<x-mail::button :url="$url" color="success">
{{ $purpose === 'welcome' ? 'Get full access' : 'Open my payment page' }}
</x-mail::button>

<p class="muted">This link is just for you and works for {{ $days }} days. It only opens your payment page. If it has expired, you can ask for a new one there.</p>

Happy studying,<br>
The MedAlbumin team

<x-mail::subcopy>
You are getting this email because a MedAlbumin account was created with this address.
</x-mail::subcopy>
</x-mail::message>
