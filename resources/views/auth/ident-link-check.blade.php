{{-- Vor dem Verknüpfen aus «Mein Konto»: mit welchem Konto von EduKSX-Ident (#808, VK13)? Bis zur Bestätigung ist nichts verknüpft. --}}
<x-ident-page title="Konto verknüpfen">
    @if($errors->any())
        <p class="error" role="alert">{{ $errors->first() }}</p>
    @endif
    <p>Sie haben sich bei EduKSX-Ident angemeldet als:</p>
    <p class="account"><strong>{{ $label }}</strong></p>
    <p>Ist das Ihr Konto? Dann verknüpfen Sie es mit Ihrem Konto im Glossary. Noch ist nichts verknüpft.</p>
    <form method="post" action="{{ route('ident.link-check.confirm') }}">
        @csrf
        <button type="submit">Mit diesem Konto verknüpfen</button>
    </form>
    <form method="post" action="{{ route('ident.link-check.other') }}">
        @csrf
        <button type="submit" class="plain">Anderes Konto verwenden</button>
    </form>
    <form method="post" action="{{ route('ident.link-check.cancel') }}">
        @csrf
        <button type="submit" class="plain">Abbrechen</button>
    </form>
    <p class="hint">Die Adresse dient nur dieser Kontrolle. Das Glossary übernimmt sie nicht in Ihr Konto. Bei EduKSX-Ident sind Sie angemeldet, bis Sie sich
        im Glossary abmelden.</p>
</x-ident-page>
