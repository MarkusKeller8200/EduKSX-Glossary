{{-- Nach dem Abmelden, wenn die Sitzung bei EduKSX-Ident offen sein kann (Core #456, KONZEPT-ANMELDUNG AB7). Eigenständig ohne
     Vite wie die Bestätigungsseite. --}}
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Abgemeldet – EduKSX-Glossary</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style @if($nonce) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1f2933;background:#fff}
        main{width:100%;max-width:28rem;padding:2rem 1.5rem}h1{font-size:1.6rem;margin:0 0 .5rem}p{margin:.5rem 0}
        label{display:block;margin:1rem 0 .25rem;font-weight:600}
        input{width:100%;font:inherit;padding:.6rem .75rem;border:1px solid #6b7785;border-radius:.375rem;color:inherit;background:transparent}
        a{color:#0272ad}.button{display:block;padding:.6rem .75rem;margin-top:1.5rem;font-weight:600;text-align:center;text-decoration:none;border-radius:.375rem;color:#fff;background:#0272ad}:focus-visible{outline:3px solid #0272ad;outline-offset:2px}
        .hint{font-size:.9rem}.error{padding:.6rem .75rem;border-left:4px solid #b42318;color:#b42318}.other{margin-top:2rem}
        @media (prefers-color-scheme:dark){body{color:#f2f5f8;background:#151b24}a:not(.button){color:#32b8f2}:focus-visible{outline-color:#32b8f2}.error{color:#ffb4ab;border-color:#ffb4ab}}
    </style>
</head>
<body>
<main>
    <h1>Abgemeldet</h1>
    <p role="alert">Sie sind im Glossary abgemeldet. Bei EduKSX-Ident können Sie noch angemeldet sein. Melden Sie sich auch dort ab,
        besonders auf einem geteilten Gerät.</p>
    <p><a class="button" href="{{ $continue }}">Bei EduKSX-Ident abmelden</a></p>
    <p class="other"><a href="{{ $home }}">Zurück zur Startseite</a></p>
</main>
</body>
</html>
