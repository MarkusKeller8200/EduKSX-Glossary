<x-mail::message>
# Ihr Konto ruht

Ihr Konto bei {{ config('app.name') }} ist mit der Anmeldung über EduKSX-Ident entstanden. Ihre Schule führt Sie dort nicht
mehr. Darum ist das Konto stillgelegt. Wir löschen es am **{{ $deleteOn }}**.

- **Arbeiten Sie an einer anderen Schule?** Melden Sie sich bis dahin einmal mit EduKSX-Ident an. Hat diese Schule Ihnen
  eine Rolle gegeben, gilt das Konto weiter.
@if($adoptable)
- **Möchten Sie es privat behalten?** Sie können es als eigenes Konto mit eigenem Passwort übernehmen.
@endif
- **Brauchen Sie es nicht mehr?** Sie müssen nichts tun oder löschen es sofort.

<x-mail::button :url="$url">
{{ $adoptable ? 'Konto übernehmen oder löschen' : 'Konto jetzt löschen' }}
</x-mail::button>

Nach der Löschung bleiben Ihre Vorschläge ohne Angaben zu Ihrer Person erhalten. Geben Sie den Link nicht weiter.

Auskunft und Kontakt finden Sie in der [Datenschutzerklärung]({{ route('privacy') }}).
</x-mail::message>
