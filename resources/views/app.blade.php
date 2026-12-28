<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="content-language" content="de-CH">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Glossary – Begriffe und Abkürzungen für Schweizer Volksschulen, Schulgemeinden und Gemeinden.">

        {{-- Hell/dunkel vor dem ersten Zeichnen (EduKSX-UI DS16, #622): nur localStorage, kein Cookie, liest weder
             location noch location.hash. Das zweite Skript ist der feste Text von colorSchemeInitScript() aus
             @eduksx/ui 0.18.0 (auch Kontrast, Stil, Modul-Symbole, Theme, Dichte, Bewegung, Transparenz); das erste übernimmt einmalig die bisherige Wahl aus «appearance», damit sie schon
             beim ersten Laden nach dem Update ohne Aufblitzen gilt (use-appearance.tsx löscht den alten Schlüssel). --}}
        <script nonce="{{ Vite::cspNonce() }}">(function(){try{var a=localStorage.getItem('appearance');if(a&&localStorage.getItem('eduksx:farbschema')===null&&(a==='light'||a==='dark'||a==='system'))localStorage.setItem('eduksx:farbschema',a);}catch(e){}})();</script>
        <script nonce="{{ Vite::cspNonce() }}">(function(){try{var s=localStorage.getItem('eduksx:farbschema');if(s!=='light'&&s!=='dark')s='system';var d=s==='dark'||(s==='system'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);var r=document.documentElement;r.classList.toggle('dark',d);r.style.colorScheme=d?'dark':'light';if(localStorage.getItem('eduksx:kontrast')==='an')r.setAttribute('data-kontrast','an');var t=localStorage.getItem('eduksx:theme');if(t==='eduksx')r.removeAttribute('data-theme');else if(t&&/^[a-z0-9-]{1,40}$/.test(t))r.setAttribute('data-theme',t);var f=localStorage.getItem('eduksx:stil');if(f==='klassisch')r.removeAttribute('data-stil');else if(f==='campus'||f==='buehne'||f==='clay')r.setAttribute('data-stil',f);var y=localStorage.getItem('eduksx:modul-symbole');if(y==='campus-3d')y='campus-2d';if(y==='stil')r.removeAttribute('data-symbole');else if(y==='klar'||y==='campus-2d'||y==='buehne-flach'||y==='clay')r.setAttribute('data-symbole',y);var k=localStorage.getItem('eduksx:dichte');if(k==='normal')r.removeAttribute('data-dichte');else if(k==='kompakt'||k==='komfortabel')r.setAttribute('data-dichte',k);if(localStorage.getItem('eduksx:bewegung')==='aus')r.setAttribute('data-bewegung','aus');if(localStorage.getItem('eduksx:transparenz')==='aus')r.setAttribute('data-transparenz','aus');}catch(e){}})();</script>

        {{-- Hintergrund passend zu resources/css/app.css (CI: surface hell/dunkel) --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html { background-color: #ffffff; }
            html.dark { background-color: #151b24; }
        </style>

        {{-- Icons und WebApp (#239, #240) --}}
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="apple-mobile-web-app-title" content="Glossary">
        <meta name="theme-color" content="#ff8a00">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'EduKSX-Glossary') }}</title>
        </x-inertia::head>
    </head>
    {{-- Die Browser-Erweiterung bzw. Einbindung markiert im Glossary selbst nichts (#505): fremde Änderungen am DOM
         bringen React beim Neuzeichnen zum Absturz (removeChild) – auf jeder Instanz, nicht nur glossary.eduksx.ch --}}
    <body class="font-sans antialiased" data-glossary-ignore>
        <x-inertia::app />
    </body>
</html>
