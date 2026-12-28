<x-mail::message>
# Überprüfung überfällig

In {{ config('app.name') }} ist die Bearbeitung eines Kontos eingeschränkt. Die Überprüfung war am {{ $reviewOn }} fällig und fehlt noch.

Geschäftsnummer: {{ $caseRef }}

Bitte sorgen Sie dafür, dass das Geschäft überprüft wird. Danach verlängert der Betrieb die Einschränkung oder hebt sie auf.
</x-mail::message>
