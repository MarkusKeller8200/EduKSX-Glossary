<x-mail::message>
# Ihr Konto wird gelöscht

Die Bearbeitung Ihres Kontos bei {{ config('app.name') }} ist nicht mehr eingeschränkt. Die Löschfrist ist inzwischen
abgelaufen. Wir löschen das Konto nach dem **{{ $deleteOn }}**.

@if ($keepable)
Möchten Sie es behalten? Dann melden Sie sich bis dahin einmal an.

<x-mail::button :url="$url">
Anmelden
</x-mail::button>
@else
Möchten Sie vorher noch eine Auskunft, eine Kopie Ihrer Daten oder eine Berichtigung? Dann melden Sie sich bis dahin
bei uns.
@endif

Ihre Vorschläge bleiben nach der Löschung ohne Angaben zu Ihrer Person erhalten.
</x-mail::message>
