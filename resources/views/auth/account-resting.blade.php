{{-- Ruhendes Konto aus EduKSX-Ident übernehmen oder löschen (#186, GR8). Erreichbar nur mit dem Link aus der Mitteilung. --}}
<x-ident-page title="Ihr Konto ruht">
    <p>Ihre Schule führt Sie in EduKSX-Ident nicht mehr. Das Glossary löscht dieses Konto am <strong>{{ $deleteOn }}</strong>.
        Arbeiten Sie an einer anderen Schule, genügt bis dahin eine Anmeldung mit EduKSX-Ident.</p>
    @if($errors->any())
        <p id="resting-error" class="error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if($adoptable)
        <h2>Als eigenes Konto übernehmen</h2>
        <p>Danach gehört das Konto Ihnen, ohne EduKSX-Ident. Sie melden sich mit einer eigenen E-Mail-Adresse und einem eigenen
            Passwort an. Das Glossary meldet die Übernahme Ihrer Schule nicht. Im Sicherheitsprotokoll steht die Schule Ihrer
            früheren Anmeldungen noch höchstens 1 Jahr.</p>
        @if($email === null)
        <form method="post" action="{{ $adoptUrl }}">
            @csrf
            <label for="email">Ihre eigene E-Mail-Adresse</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="190" required aria-describedby="email-hint">
            <p id="email-hint" class="hint">Nicht die Adresse Ihrer Schule. Wir schicken Ihnen dorthin einen Link; damit schliessen Sie die Übernahme ab.</p>
            <button type="submit">Link schicken</button>
        </form>
        @else
        <p>Bestätigte Adresse: <strong>{{ $email }}</strong></p>
        <form method="post" action="{{ $adoptUrl }}">
            @csrf
            <label for="first_name">Vorname</label>
            <input id="first_name" name="first_name" autocomplete="given-name" maxlength="80" required value="{{ old('first_name', $user->first_name) }}">
            <label for="last_name">Name</label>
            <input id="last_name" name="last_name" autocomplete="family-name" maxlength="80" required value="{{ old('last_name', $user->last_name) }}">
            <label for="password">Neues Passwort</label>
            <input id="password" name="password" type="password" autocomplete="new-password" maxlength="1000" required>
            <label for="password_confirmation">Passwort wiederholen</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" maxlength="1000" required>
            <label class="check"><input type="checkbox" name="beitraege" value="1" @checked(old('beitraege'))>
                <span>Meine bisherigen Vorschläge sollen bei meinem Konto bleiben. Ohne Häkchen bleiben sie ohne Angaben zu meiner Person erhalten.</span></label>
            <label class="check"><input type="checkbox" name="datenschutz" value="1" required>
                <span>Ich habe die <a href="{{ route('privacy') }}">Datenschutzerklärung</a> zur Kenntnis genommen.</span></label>
            <button type="submit">Konto übernehmen</button>
        </form>
        @endif
    @endif
    @if($email === null)
    <h2>Sofort löschen</h2>
    <p>Das lässt sich nicht rückgängig machen. Ihre Vorschläge bleiben ohne Angaben zu Ihrer Person erhalten.</p>
    <form method="post" action="{{ $deleteUrl }}">
        @csrf
        <button type="submit" class="quiet">Konto jetzt löschen</button>
    </form>
    @endif
</x-ident-page>
