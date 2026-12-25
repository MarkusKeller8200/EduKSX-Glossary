{{-- Einmalige Bestätigung nach der ersten Anmeldung mit EduKSX-Ident (#185): bestehendes Konto verknüpfen. Eigenständig
     ohne Vite wie die Fehlerseiten; die Adresse der Seite gehört eduksx/core (/anmelden/extern/verknuepfen). --}}
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Konto verknüpfen – EduKSX-Glossary</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style @if($nonce) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1f2933;background:#fff}
        main{width:100%;max-width:28rem;padding:2rem 1.5rem}h1{font-size:1.6rem;margin:0 0 .5rem}p{margin:.5rem 0}
        label{display:block;margin:1rem 0 .25rem;font-weight:600}
        input{width:100%;font:inherit;padding:.6rem .75rem;border:1px solid #6b7785;border-radius:.375rem;color:inherit;background:transparent}
        button{width:100%;min-height:2.75rem;margin-top:1.5rem;font:inherit;font-weight:600;border:0;border-radius:.375rem;color:#fff;background:#0272ad;cursor:pointer}
        a{color:#0272ad}:focus-visible{outline:3px solid #0272ad;outline-offset:2px}
        .request{margin-top:2rem;border-top:1px solid #6b7785;padding-top:1rem}h2{font-size:1.15rem;margin:0}.code{font:600 1.5rem/1.4 ui-monospace,monospace;letter-spacing:.08em}
        .second{margin-top:.75rem;color:inherit;background:transparent;border:1px solid #6b7785}
        .hint{font-size:.9rem}.error{padding:.6rem .75rem;border-left:4px solid #b42318;color:#b42318}.other{margin-top:2rem}.account{overflow-wrap:anywhere}
        @media (prefers-color-scheme:dark){body{color:#f2f5f8;background:#151b24}a{color:#32b8f2}:focus-visible{outline-color:#32b8f2}.error{color:#ffb4ab;border-color:#ffb4ab}}
    </style>
</head>
<body>
<main>
    <h1>Konto verknüpfen</h1>
    @if(($label = \EduKSX\Core\Federation\FederatedLogin::pendingLabel(request())) !== null)
        <p class="account">Bei EduKSX-Ident angemeldet als <strong>{{ $label }}</strong>. Nicht Ihr Konto? Dann <a href="{{ route('ident.abort') }}">brechen Sie ab</a>
            und melden sich mit dem richtigen an.</p>
    @endif
    <p>Sie sind bei EduKSX-Ident angemeldet, aber noch mit keinem Konto im Glossary verknüpft. Bestätigen Sie einmal Ihr
        bestehendes Konto mit der E-Mail-Adresse und dem Passwort vom Glossary. Danach genügt die Anmeldung bei EduKSX-Ident.</p>
    @if(\App\Access\Sso\IdentRoles::enabled())
        <p>Danach gelten bei der Anmeldung mit EduKSX-Ident nur die Rollen von dort. Rechte, die Sie heute im Glossary haben,
            ruhen und kommen nach dem Lösen nicht von selbst zurück. Sind Sie der einzige Organisations-Admin Ihrer
            Organisation, melden Sie sich zuerst mit E-Mail und Passwort an und ernennen ein anderes Mitglied.</p>
    @endif
    <form method="post" action="{{ $action }}">
        @csrf
        @if($errors->any())
            <p id="login-error" class="error" role="alert">{{ $errors->first() }}</p>
        @endif
        <label for="login">E-Mail im Glossary</label>
        <input id="login" name="login" type="email" autocomplete="username" maxlength="255" required autofocus value="{{ old('login') }}" @if($errors->any()) aria-invalid="true" aria-describedby="login-error" @endif>
        <label for="password">Passwort vom Glossary</label>
        <input id="password" name="password" type="password" autocomplete="current-password" maxlength="1000" required aria-describedby="password-hint">
        <p id="password-hint" class="hint">Nicht das Passwort von EduKSX-Ident.</p>
        <label for="code">Code des zweiten Faktors</label>
        <input id="code" name="code" type="text" autocomplete="one-time-code" maxlength="20" aria-describedby="code-hint">
        <p id="code-hint" class="hint">Nur nötig, wenn für Ihr Konto ein zweiter Faktor eingerichtet ist. Mit
            Verwaltungsrechten ist er Pflicht.</p>
        <button type="submit">Verknüpfen und anmelden</button>
    </form>
    @if(($requestCode ?? null) !== null)
        <section class="request" aria-labelledby="request-title">
            <h2 id="request-title">Ihr Code für die Benutzerverwaltung</h2>
            <p class="code">{{ $requestCode }}</p>
            <p>Er erscheint nur jetzt und gilt höchstens 7 Tage. Nennen Sie ihn der Benutzerverwaltung des Glossary, am besten persönlich oder
                am Telefon. Sie prüft, wer Sie sind. Danach melden Sie sich nochmals mit EduKSX-Ident an.</p>
        </section>
    @elseif(($request ?? null) !== null)
        <form method="post" action="{{ $request }}" class="request">
            @csrf
            <h2>Kein Zugang mehr zum bisherigen Konto?</h2>
            <p id="request-hint">Hat die Benutzerverwaltung die Verknüpfung Ihres Kontos gelöst und können Sie es nicht selbst bestätigen,
                fordern Sie einen Code an. Damit entscheidet die Benutzerverwaltung, wie Sie wieder Zugang erhalten.</p>
            <button type="submit" class="second" aria-describedby="request-hint">Code anfordern</button>
        </form>
    @endif
    @if(\App\Access\Sso\IdentRoles::enabled())
        <p class="other">Noch kein Konto im Glossary? Brechen Sie ab und melden Sie sich neu an. Das Glossary bietet Ihnen dann ein Konto an, sobald Ihre Schule Ihnen in
            EduKSX-Ident eine passende Rolle gegeben hat, Ihre E-Mail-Adresse dort bestätigt ist und im Glossary noch kein
            Konto mit dieser Adresse besteht. Sonst wenden Sie sich an
            Ihre Schule. Es wurde nichts gespeichert.</p>
    @else
        <p class="other">Noch kein Konto im Glossary? Über EduKSX-Ident entsteht zurzeit kein neues Konto. Es wurde nichts
            gespeichert.</p>
    @endif
    <p><a href="{{ route('ident.abort') }}">Abbrechen und bei EduKSX-Ident abmelden</a></p>
</main>
</body>
</html>
