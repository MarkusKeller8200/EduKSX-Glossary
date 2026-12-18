<x-mail::message>
# Beitrittsanfrage

**{{ $name }}** möchte der Organisation **{{ $organization }}** beitreten. Die Person hat eine bestätigte Adresse mit
der Domain der Organisation und hat den Vorschlag dazu angenommen.

Bestätigen oder ablehnen Sie die Anfrage unter «Meine Organisation». Erst nach der Bestätigung wird die Person
Mitglied. Ohne Entscheid verfällt die Anfrage nach {{ $days }} Tagen.

<x-mail::button :url="$url">
Anfrage ansehen
</x-mail::button>
</x-mail::message>
