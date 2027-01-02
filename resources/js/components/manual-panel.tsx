import { Search } from '@eduksx/ui/lucide';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { useScrollFocus } from '@/hooks/use-scroll-focus';
import { safeHtml } from '@/lib/safe-html';

export type Kapitel = {
    id: string;
    titel: string;
    gruppe: string;
    html: string;
};

export type Anleitung = {
    gruppen: { key: string; label: string }[];
    kapitel: Kapitel[];
};

/** Text eines Kapitels ohne HTML, für die Suche. */
function text(html: string): string {
    return html
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .toLowerCase();
}

/**
 * Anleitung (#671): Inhaltsverzeichnis nach Gruppe, Suche über Titel und Text, ein Abschnitt je Kapitel. Die
 * Kennung des Kapitels ist die Sprungmarke (/hilfe/anleitung#<kapitel>), die Hilfe-Schaltfläche im Kopf führt dorthin.
 * Der Text stammt aus hilfe/anleitung im Repository (Markdown, HTML darin entfernt, siehe App\Support\Manual).
 */
export default function ManualPanel({ anleitung }: { anleitung: Anleitung }) {
    const [suche, setSuche] = useState('');
    const index = useMemo(
        () =>
            anleitung.kapitel.map((k) => ({
                ...k,
                text: `${k.titel.toLowerCase()} ${text(k.html)}`,
            })),
        [anleitung.kapitel],
    );
    const woerter = suche.trim().toLowerCase().split(/\s+/).filter(Boolean);
    const treffer = index.filter((k) =>
        woerter.every((w) => k.text.includes(w)),
    );

    // Sprungmarke beim Öffnen anspringen (Inhalt ist erst nach dem ersten Zeichnen da)
    useEffect(() => {
        const id = decodeURIComponent(window.location.hash.slice(1));
        if (id && !id.startsWith('reiter-')) {
            document.getElementById(id)?.scrollIntoView();
        }
    }, []);

    const liste = useRef<HTMLDivElement>(null);
    useScrollFocus(liste, treffer.length);

    return (
        <div ref={liste} className="mt-4">
            <div className="relative max-w-md">
                <Search
                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    type="search"
                    value={suche}
                    onChange={(e) => setSuche(e.target.value)}
                    placeholder="In der Anleitung suchen"
                    aria-label="In der Anleitung suchen"
                    className="pl-9"
                />
            </div>

            <nav
                aria-label="Inhalt der Anleitung"
                className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
            >
                {anleitung.gruppen.map((g) => {
                    const liste = treffer.filter((k) => k.gruppe === g.key);

                    return liste.length > 0 ? (
                        <div key={g.key}>
                            <h2 className="text-sm font-semibold">{g.label}</h2>
                            <ul className="mt-1 grid gap-1 text-sm">
                                {liste.map((k) => (
                                    <li key={k.id}>
                                        <a
                                            href={`#${k.id}`}
                                            className="text-link underline underline-offset-4"
                                        >
                                            {k.titel}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null;
                })}
            </nav>

            {treffer.length === 0 ? (
                <p className="mt-6 text-muted-foreground" role="status">
                    Kein Kapitel gefunden. Versuchen Sie ein anderes Wort.
                </p>
            ) : null}

            {treffer.map((k) => (
                <section
                    key={k.id}
                    id={k.id}
                    className="mt-10 scroll-mt-[calc(var(--kopf-hoehe,4rem)+1rem)] border-t border-border pt-6"
                >
                    <h2 className="text-2xl font-semibold">
                        <a href={`#${k.id}`} className="hover:underline">
                            {k.titel}
                        </a>
                    </h2>
                    <article
                        className="markdown anleitung mt-3"
                        dangerouslySetInnerHTML={{ __html: safeHtml(k.html) }}
                    />
                </section>
            ))}
        </div>
    );
}
