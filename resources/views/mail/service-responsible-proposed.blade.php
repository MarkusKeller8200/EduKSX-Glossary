<x-mail::message>
# Verantwortung für ein Servicekonto

Sie sind in {{ config('app.name') }} als neue verantwortliche Person für ein Servicekonto vorgeschlagen. Der Vorschlag gilt
{{ $days }} Tage. Es ändert sich nichts, solange Sie ihn nicht annehmen.

<x-mail::button :url="$url">
Vorschlag ansehen
</x-mail::button>
</x-mail::message>
