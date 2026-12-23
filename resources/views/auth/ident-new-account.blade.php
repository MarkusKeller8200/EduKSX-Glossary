{{-- Hinweis vor dem Anlegen eines Kontos bei der ersten Anmeldung mit EduKSX-Ident (#185, #826, GR6): Seite des Core im Kleid des
     Glossary. Erst die Bestätigung holt Name und Adresse bei Ident; bis dahin gibt es kein Konto. --}}
<x-ident-page title="Konto im Glossary anlegen">
    <p>Sie melden sich zum ersten Mal mit EduKSX-Ident an. Dafür legt das Glossary ein Konto für Sie an. Noch ist kein Konto angelegt.</p>
    <p>Hat sich an diesem Gerät zuletzt jemand anderes bei EduKSX-Ident angemeldet? Dann brechen Sie ab.</p>
    <dl>
        <dt>Diese Angaben übernimmt das Glossary aus EduKSX-Ident</dt>
        <dd>{{ collect($claims)->map(fn (string $claim): string => __('eduksx::auth.federation_account_claim_'.$claim))->join(', ') }} und die
            Kennung Ihres Kontos dort. Dazu merkt es sich, wann das Konto verknüpft wurde
            und an welchem Tag Sie sich zuletzt angemeldet haben. Ihre Schule und Ihre Funktion speichert es im Konto
            nicht. Das Sicherheitsprotokoll hält bei An- und Abmeldungen die Schule fest, höchstens 1 Jahr.</dd>
        <dt>Wozu</dt>
        <dd>{{ $notice->purpose }}</dd>
        <dt>Wer sie sieht</dt>
        <dd>{{ $notice->visibleTo }}</dd>
        <dt>Wie lange</dt>
        <dd>{{ $notice->retention }}</dd>
        <dt>Ihre Rechte</dt>
        <dd>{{ $notice->rights }} Mehr dazu in der <a href="{{ $notice->privacyUrl }}" target="_blank" rel="noopener noreferrer">Datenschutzerklärung
            (neues Fenster)</a> und im Datenschutzhinweis Ihrer Schule.</dd>
    </dl>
    <p class="hint">Bitte entscheiden Sie innert 10 Minuten. Danach melden Sie sich neu an. Ein Konto entsteht nur, wenn
        Ihre E-Mail-Adresse in EduKSX-Ident bestätigt ist. Ist sie das nicht, wenden Sie sich an die Stelle Ihrer Schule, die Ihr Konto
        dort führt. Besteht hier schon ein Konto mit dieser Adresse, melden Sie sich nochmals an und verknüpfen es.</p>
    <form method="post" action="{{ $action }}">
        @csrf
        <button type="submit">Konto anlegen und anmelden</button>
    </form>
    <p id="existing" class="hint">Haben Sie schon ein Konto im Glossary? Dann verknüpfen Sie es. Dazu melden Sie sich bei EduKSX-Ident nochmals an.</p>
    <form method="post" action="{{ $link }}">
        @csrf
        <button type="submit" class="plain" aria-describedby="existing">Bestehendes Konto verknüpfen</button>
    </form>
    <p><a href="{{ route('ident.abort') }}">Abbrechen und bei EduKSX-Ident abmelden</a></p>
</x-ident-page>
