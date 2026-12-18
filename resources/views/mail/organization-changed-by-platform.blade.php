<x-mail::message>
# Änderung an Ihrer Organisation

Die Verwaltung der Plattform {{ config('app.name') }} hat Ihre Organisation **{{ $organization }}** {{ $text }}.

Sie erhalten diese Mail als Organisations-Admin. Bei Fragen wenden Sie sich an die Verwaltung der Plattform.

<x-mail::button :url="$url">
Organisation ansehen
</x-mail::button>
</x-mail::message>
