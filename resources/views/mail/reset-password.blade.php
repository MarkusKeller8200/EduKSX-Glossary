<x-mail::message>
# {{ $title }}

Für dieses Konto bei {{ config('app.name') }} wurde ein neues Passwort angefordert. Der Link gilt 60 Minuten und
lässt sich einmal verwenden.

<x-mail::button :url="$url">
Neues Passwort setzen
</x-mail::button>

Haben Sie nichts angefordert? Dann ignorieren Sie diese Nachricht; an Ihrem Konto ändert sich nichts.
</x-mail::message>
