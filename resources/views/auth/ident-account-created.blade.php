{{-- Übernommene Angaben nach dem Anlegen eines Kontos aus EduKSX-Ident (#826, GR6), aus dem Konto gelesen. --}}
<x-ident-page title="Ihr Konto ist angelegt">
    <p>Willkommen im Glossary. Diese Angaben haben wir aus EduKSX-Ident übernommen:</p>
    <dl>
        @foreach($profile as $claim => $value)
            <dt>{{ __('eduksx::auth.federation_account_claim_'.$claim) }}</dt>
            <dd class="account">{{ $value ?? __('eduksx::auth.federation_account_none') }}</dd>
        @endforeach
    </dl>
    <h2>Stimmt etwas nicht?</h2>
    <p>{{ $correction }}</p>
    <p>Hatten Sie schon ein Konto mit einer anderen E-Mail-Adresse? Dann löschen Sie dieses neue Konto, melden sich mit dem bisherigen
        an und verknüpfen es dort mit EduKSX-Ident.</p>
    <p><a href="{{ $continue }}">Weiter zu «Mein Konto»</a></p>
    <p id="wrong" class="hint">Gehören die Angaben jemand anderem, melden Sie sich ab. Dann war an diesem Gerät noch eine fremde Anmeldung offen.</p>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="plain" aria-describedby="wrong">Nicht meine Angaben: abmelden</button>
    </form>
</x-ident-page>
