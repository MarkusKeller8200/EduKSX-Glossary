<x-mail::message>
# Organisation gemeldet

Die Organisation **{{ $organization }}** bei {{ config('app.name') }} wurde gemeldet. Grund: «{{ $reason }}».

Prüfen Sie die Organisation in der Administration. Dort können Sie sie umbenennen, sperren oder als verifiziert
markieren.

<x-mail::button :url="$url">
Organisation ansehen
</x-mail::button>
</x-mail::message>
