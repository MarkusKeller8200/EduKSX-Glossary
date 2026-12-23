<x-mail::message>
# {{ $suspended ? 'Servicekonto gesperrt' : 'Servicekonto ohne verantwortliche Person' }}

@if ($suspended)
Ein Servicekonto in {{ config('app.name') }} ist gesperrt, weil ihm eine verantwortliche Person mit Zugang fehlt.
Bestimmen Sie zuerst eine neue verantwortliche Person und entsperren Sie es danach.
@else
Die verantwortliche Person eines Servicekontos in {{ config('app.name') }} hat keinen Zugang mehr. Bestimmen Sie bis zum
{{ $deadline }} eine neue verantwortliche Person, sonst wird das Servicekonto gesperrt.
@endif

Kennung des Servicekontos: {{ $id }}
</x-mail::message>
