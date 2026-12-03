{{-- Fehlerseiten (#586): eigenständig ohne Vite, mit Fehlernummer (request_id aus eduksx/core) für den Support --}}
@php
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
    try {
        $fehlernummer = \EduKSX\Core\Http\Middleware\AssignRequestId::forRequest(request());
    } catch (\Throwable) {
        $fehlernummer = null;
    }
@endphp
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') – EduKSX-Glossary</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style @if($nonce) nonce="{{ $nonce }}" @endif>
        body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1f2933;background:#fff}
        @media (prefers-color-scheme:dark){body{color:#f2f5f8;background:#151b24}a{color:#32b8f2}code{background:#222b38}}
        main{max-width:34rem;padding:2rem 1.5rem}h1{font-size:1.6rem;margin:0 0 .5rem}p{margin:.5rem 0}
        a{color:#0272ad}code{background:#f4f6f8;padding:.1rem .35rem;border-radius:.25rem;user-select:all}
        .nr{margin-top:1.5rem;font-size:.9rem;opacity:.8}.top{margin:0 0 .5rem}
    </style>
</head>
<body>
<main>
    <p class="nr top">Fehler @yield('code')</p>
    <h1>@yield('title')</h1>
    <p>@yield('message')</p>
    <p><a href="/">Zur Startseite</a></p>
    @if($fehlernummer)
        <p class="nr">Fehlernummer: <code>{{ $fehlernummer }}</code><br>Bitte bei einer Rückfrage angeben – damit finden wir den Fehler im Protokoll.</p>
    @endif
</main>
</body>
</html>
