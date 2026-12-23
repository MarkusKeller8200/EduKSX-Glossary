<x-mail::message>
# Konto übernehmen

Jemand möchte ein stillgelegtes Konto bei {{ config('app.name') }} mit dieser Adresse als eigenes weiterführen. Waren Sie das?
Dann schliessen Sie die Übernahme innerhalb von 60 Minuten ab.

<x-mail::button :url="$url">
Übernahme abschliessen
</x-mail::button>

Haben Sie das nicht angefragt? Dann ignorieren Sie diese Mail und öffnen den Link nicht. Es ändert sich nichts.
</x-mail::message>
