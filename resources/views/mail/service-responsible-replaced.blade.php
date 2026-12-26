<x-mail::message>
# Verantwortung für ein Servicekonto übergeben

Eine andere Person hat in {{ config('app.name') }} die Verantwortung für ein Servicekonto übernommen, für das bisher Sie zuständig
waren. Alle bisherigen Token dieses Servicekontos sind widerrufen. Haben Sie die Übergabe nicht erwartet, wenden Sie sich bitte an die
Administration.

<x-mail::button :url="$url">
Servicekonten ansehen
</x-mail::button>
</x-mail::message>
