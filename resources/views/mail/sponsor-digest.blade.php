<x-mail::message>
# Prüfbedarf in Ihren Kategorien

Sie sind Patin oder Pate für: **{{ implode(', ', $categories) }}**. Diese Begriffe sind zur Prüfung fällig
({{ $total }} insgesamt{{ $total > count($items) ? ', hier die ersten '.count($items) : '' }}):

@foreach ($items as $item)
- [{{ $item['title'] }}]({{ $item['url'] }}) – {{ $item['reason'] }}
@endforeach

<x-mail::button :url="$url">
Einsammeln und prüfen
</x-mail::button>

Ist ein Begriff noch richtig, genügt «Geprüft, unverändert». Diesen Hinweis erhalten Sie einmal im Monat, solange
etwas fällig ist. Die Patenschaft ändert die Redaktion unter Listen › Kategorien.
</x-mail::message>
