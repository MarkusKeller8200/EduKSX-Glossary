{{-- Gemeinsame Wartungsseite aus @eduksx/ui (#908), gleich wie beim Proxy; Kopie von scripts/eduksx-icons.mjs. Fehlt die
     Datei (Frontend nicht gebaut), erscheint die einfache Fehlerseite. --}}
@php
    $wartungsseite = @file_get_contents(resource_path('wartungsseite.html'));
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
@if ($wartungsseite)
{!! $nonce ? str_replace('<style>', '<style nonce="'.e($nonce).'">', $wartungsseite) : $wartungsseite !!}
@else
@include('errors.wartung-einfach')
@endif
