<x-mail::message>
# Neue Mitglieder

Der Organisation **{{ $organization }}** sind {{ count($names) }} Konto/Konten mit einer bestätigten Adresse
{{ '@'.$domain }} über den Vorschlag zur Domain selbst beigetreten:

@foreach ($names as $name)
- {{ $name }}
@endforeach

Die Personen können jederzeit austreten. Soll die Organisation nicht mehr vorgeschlagen werden, lösen Sie die Domain
unter «Meine Organisation → Verwaltung».

<x-mail::button :url="$url">
Organisation ansehen
</x-mail::button>
</x-mail::message>
