<x-mail::message>
# {{ $title }}

@if ($kind === 'eingeschaltet')
In {{ config('app.name') }} gilt seit {{ $at }} (UTC) das Rollenmodell aus Core. Rechte vergeben und entziehen Sie
neu unter «Rechte». Bitte prüfen Sie, ob das Umschalten beabsichtigt war.
@elseif ($kind === 'wieder_eingeschaltet')
In {{ config('app.name') }} wurde der Schalter für das Rollenmodell aus Core am {{ $at }} (UTC) wieder eingeschaltet.
Bitte prüfen Sie, ob das beabsichtigt war.
@elseif ($kind === 'ausgeschaltet')
In {{ config('app.name') }} wurde der Schalter für das Rollenmodell aus Core am {{ $at }} (UTC) ausgeschaltet. Das
Rollenmodell aus Core gilt weiter, bis der Rückweg ausgeführt wird. Bitte prüfen Sie, ob das beabsichtigt war.
@else
In {{ config('app.name') }} wurden am {{ $at }} (UTC) die bisherigen Rollen wiederhergestellt; das Rollenmodell aus
Core gilt nicht mehr. Bitte prüfen Sie, ob das beabsichtigt war.
@endif

Einzelheiten stehen nur im Sicherheitsprotokoll.
</x-mail::message>
