<x-mail::message>
# {{ $title }}

{{ $text }} ({{ now()->setTimezone('Europe/Zurich')->format('d.m.Y H:i') }} Uhr)

<x-mail::button :url="$url">
Konto ansehen
</x-mail::button>

Haben Sie das nicht veranlasst? Dann setzen Sie bitte sofort über «Passwort vergessen» ein neues Passwort und melden
Sie sich bei der Administration.
</x-mail::message>
