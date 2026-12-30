<x-mail::message>
# {{ match ($purpose) { 'reset' => 'Reset your password', 'delete' => 'Delete your account', default => 'Confirm your email' } }}

Hi{{ $name ? ' '.$name : '' }},

{{ match ($purpose) {
    'reset' => 'Enter this code in MedAlbumin to choose a new password.',
    'delete' => 'Enter this code on the MedAlbumin website to permanently delete your account and personal data.',
    default => 'Enter this code in MedAlbumin to finish creating your account.',
} }}

<x-mail::code>{{ $code }}</x-mail::code>

<p class="muted">The code works for {{ $minutes }} minutes. {{ $purpose === 'delete' ? 'Didn’t ask for it? Ignore this email and your account stays as it is.' : 'Didn’t ask for it? You can ignore this email. Nobody can sign in without the code.' }}</p>

Thanks,<br>
The MedAlbumin team
</x-mail::message>
