<x-mail::message>
# Plattformrolle vergeben

In {{ config('app.name') }} wurde eine fachliche Plattformrolle (z. B. Moderation) ohne zweite Person vergeben. Bitte
sichten Sie die Vergabe in der Rechteverwaltung unter «Plattformbetrieb». Wer, welche Rolle und bis wann steht nur
dort.

<x-mail::button :url="$url">
Zum Plattformbetrieb
</x-mail::button>
</x-mail::message>
