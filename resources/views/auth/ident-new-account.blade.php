{{-- Hinweis vor dem Anlegen eines Kontos bei der ersten Anmeldung mit EduKSX-Ident (#185, GR6). Bis zur Bestätigung ist nichts gespeichert. --}}
<x-ident-page title="Konto im Glossary anlegen">
    <p>Sie melden sich zum ersten Mal mit EduKSX-Ident an. Dafür legt das Glossary ein Konto für Sie an. Noch ist nichts gespeichert.</p>
    @if($errors->any())
        <p class="error" role="alert">{{ $errors->first() }}</p>
    @endif
    <dl>
        <dt>Diese Angaben übernimmt das Glossary aus EduKSX-Ident</dt>
        <dd>Vorname, Name, E-Mail-Adresse und die Kennung Ihres Kontos dort. Dazu merkt es sich, wann das Konto verknüpft wurde
            und an welchem Tag Sie sich zuletzt angemeldet haben. Ihre Schule und Ihre Funktion speichert es im Konto
            nicht. Das Sicherheitsprotokoll hält bei An- und Abmeldungen die Schule fest, höchstens 1 Jahr.</dd>
        <dt>Wozu</dt>
        <dd>Damit Sie unter eigenem Namen Vorschläge einreichen können. Die E-Mail-Adresse dient Mitteilungen zu Ihren
            Vorschlägen und zum Konto sowie dazu, den Zugang wiederherzustellen.</dd>
        <dt>Wer sie sieht</dt>
        <dd>Die Benutzerverwaltung des Glossary. Reichen Sie einen Vorschlag ein, sieht auch die Moderation Ihren Namen.</dd>
        <dt>Wie lange</dt>
        <dd>Solange Sie das Konto nutzen. Führt Ihre Schule Sie nicht mehr, ruht es und wird nach
            {{ \App\Access\Sso\RestingAccounts::DAYS }} Tagen gelöscht. Ohne Anmeldung löschen wir es nach
            {{ \App\Access\Sso\RestingAccounts::INACTIVE_MONTHS }} Monaten, mit Vorankündigung per E-Mail.</dd>
        <dt>Ihre Rechte</dt>
        <dd>Auskunft und Löschung finden Sie jederzeit unter «Mein Konto». Mehr dazu in der
            <a href="{{ route('privacy') }}">Datenschutzerklärung</a> und im Datenschutzhinweis Ihrer Schule.</dd>
    </dl>
    <form method="post" action="{{ route('ident.new-account.confirm') }}">
        @csrf
        <button type="submit">Konto anlegen und anmelden</button>
    </form>
    <p class="hint">Haben Sie schon ein Konto im Glossary mit einer anderen E-Mail-Adresse? Dann brechen Sie ab, melden sich damit
        an und verknüpfen es unter «Mein Konto» mit EduKSX-Ident.</p>
    <p><a href="{{ route('ident.abort') }}">Abbrechen und bei EduKSX-Ident abmelden</a></p>
</x-ident-page>
