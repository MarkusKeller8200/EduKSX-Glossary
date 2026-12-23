{{-- Eigenständige Seite ohne Vite wie die Fehlerseiten, für Schritte rund um EduKSX-Ident ohne Anmeldung (#185, #186). --}}
@props(['title'])
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} – EduKSX-Glossary</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style @if($nonce) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1f2933;background:#fff}
        main{width:100%;max-width:32rem;padding:2rem 1.5rem}h1{font-size:1.6rem;margin:0 0 .5rem}h2{font-size:1.15rem;margin:2rem 0 .25rem}p{margin:.5rem 0}
        dt{font-weight:600;margin-top:.75rem}dd{margin:0}
        label{display:block;margin:1rem 0 .25rem;font-weight:600}label.check{display:flex;gap:.6rem;align-items:flex-start;font-weight:400}
        input{width:100%;font:inherit;padding:.6rem .75rem;border:1px solid #6b7785;border-radius:.375rem;color:inherit;background:transparent}
        label.check input{width:1.2rem;height:1.2rem;flex:none;margin:.15rem 0 0}
        button{width:100%;min-height:2.75rem;margin-top:1.5rem;font:inherit;font-weight:600;border:1px solid #0272ad;border-radius:.375rem;color:#fff;background:#0272ad;cursor:pointer}
        button.quiet{color:#b42318;background:transparent;border-color:#b42318}
        button.plain{margin-top:.75rem;color:#0272ad;background:transparent}.account{overflow-wrap:anywhere}
        a{color:#0272ad}:focus-visible{outline:3px solid #0272ad;outline-offset:2px}
        .hint{font-size:.9rem}.error{padding:.6rem .75rem;border-left:4px solid #b42318;color:#b42318}
        @media (prefers-color-scheme:dark){body{color:#f2f5f8;background:#151b24}a,button.plain{color:#32b8f2;border-color:#32b8f2}:focus-visible{outline-color:#32b8f2}.error,button.quiet{color:#ffb4ab;border-color:#ffb4ab}}
    </style>
</head>
<body>
<main>
    <h1>{{ $title }}</h1>
    {{ $slot }}
</main>
</body>
</html>
