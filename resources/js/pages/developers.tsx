import { Head, Link } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

// Mermaid ist gross: Diagramm erst auf dieser Seite nachladen (#170)
const ErDiagram = lazy(() => import('@/components/er-diagram'));

type Spalte = {
    name: string;
    typ: string;
    pflicht: boolean;
    vorgabe: string | null;
    schluessel: string | null;
    verweis: string | null;
};

type Tabelle = {
    name: string;
    beschreibung: string | null;
    framework: boolean;
    spalten: Spalte[];
};

type Einbindung = {
    version: string;
    datei: string;
    neueste: string;
    integrity: string;
};

const OPTIONEN: [string, string][] = [
    [
        'data-scope',
        'CSS-Selektor des Bereichs, der durchsucht wird. Vorgabe «main, article, [data-glossary]»; «none» = nur <glossary-term>.',
    ],
    [
        'data-names',
        '«true»: auch ausgeschriebene Bezeichnungen und Schreibweisen erkennen (sonst nur Abkürzungen).',
    ],
    [
        'data-first-only',
        '«true»: je Begriff nur die erste Fundstelle markieren.',
    ],
    ['data-categories', 'Nur Begriffe dieser Kategorien (Labels, mit Komma).'],
    ['data-max', 'Höchstens so viele Markierungen (Vorgabe 300).'],
    [
        'data-mode',
        'Darstellung. Vorgabe: markiert, ohne den Text Ihrer Seite zu verändern, und folgt Änderungen selbst. «wrap»: bisherige Darstellung mit einem Element je Fundstelle (nur für statische Seiten).',
    ],
    [
        'data-observe',
        'Nur mit data-mode="wrap": «true» = nachgeladene Inhalte ebenfalls durchsuchen (sonst immer aktiv).',
    ],
];

/** «Für Entwickler» (#155, DEC-026): Glossary in eigene Webseiten einbinden. */
export default function Developers({
    origin,
    einbindung,
    datenmodell,
    diagramm,
    erweiterung,
    mcp = null,
}: {
    mcp?: string | null;
    origin: string;
    einbindung: Einbindung | null;
    datenmodell: Tabelle[];
    diagramm: string;
    erweiterung: { download: string; releases: string } | null;
}) {
    const fest = einbindung
        ? `<script src="${origin}${einbindung.datei}"
        integrity="${einbindung.integrity}"
        crossorigin="anonymous" async
        data-scope="main"></script>`
        : '';
    const neueste = einbindung
        ? `<script src="${origin}${einbindung.neueste}" async data-scope="main"></script>`
        : '';

    return (
        <>
            <Head title="Für Entwickler" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Für Entwickler
            </h1>
            <p className="mt-3 max-w-prose text-muted-foreground">
                Binden Sie das Glossary in Ihre Webseite ein: Abkürzungen und
                Begriffe werden fein unterstrichen und beim Darüberfahren
                erklärt – mit Abkürzung, Bezeichnung, Kurztext und Link ins
                Glossary. Per Tastatur sind alle Erklärungen über den Knopf
                «Begriffe auf dieser Seite» erreichbar (Alt+Shift+G). Der Text
                Ihrer Seite wird dabei nicht verändert, darum funktioniert die
                Zeile auch mit React, Vue oder anderen Single-Page-Apps. Die
                Suche läuft im Browser Ihrer Besucher; es werden keine Inhalte
                Ihrer Seite an das Glossary gesendet, keine Cookies gesetzt und
                nichts aufgezeichnet.
            </p>
            <p className="mt-3 text-sm">
                <a
                    href="/embed/demo.html"
                    className="text-link underline underline-offset-4"
                >
                    Testseite ansehen
                </a>
            </p>

            <Abschnitt titel="1. Mit einer Zeile einbinden">
                {einbindung ? (
                    <>
                        <p className="text-sm text-muted-foreground">
                            Empfohlen: feste Version {einbindung.version} mit
                            Prüfsumme (SRI). Der Browser lädt das Script nur,
                            wenn es genau dieser Version entspricht.
                        </p>
                        <Code text={fest} />
                        <p className="mt-4 text-sm text-muted-foreground">
                            Oder immer die neueste 1.x (ohne Prüfsumme, nur
                            kompatible Änderungen):
                        </p>
                        <Code text={neueste} />
                    </>
                ) : (
                    <p className="text-sm">Script noch nicht gebaut.</p>
                )}
            </Abschnitt>

            <Abschnitt titel="2. Begriffe ausdrücklich markieren">
                <p className="text-sm text-muted-foreground">
                    Ohne automatische Suche (z. B. mit{' '}
                    <code>data-scope="none"</code>): Sie bestimmen, was erklärt
                    wird. Den Code zeigt jede Seite eines Begriffs unter
                    «Permalink» (<code>/g/7KQ2MX</code> → <code>7KQ2MX</code>).
                    Ohne Inhalt erscheint die Abkürzung.
                </p>
                <Code
                    text={'<glossary-term code="7KQ2MX">SL</glossary-term>'}
                />
            </Abschnitt>

            <Abschnitt titel="Optionen">
                <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                    {OPTIONEN.map(([name, text]) => (
                        <div key={name} className="contents">
                            <dt>
                                <code>{name}</code>
                            </dt>
                            <dd className="text-muted-foreground">{text}</dd>
                        </div>
                    ))}
                </dl>
                <p className="mt-3 text-sm text-muted-foreground">
                    Einzelne Bereiche schliessen Sie mit{' '}
                    <code>data-glossary-ignore</code> aus.
                </p>
            </Abschnitt>

            <Abschnitt titel="Single-Page-Apps (React, Vue, Inertia …)">
                <p className="text-sm text-muted-foreground">
                    Es braucht nur die eine Zeile, kein weiteres JavaScript. Das
                    Script markiert über die CSS Custom Highlight API, ohne
                    Elemente in Ihren Text einzufügen; Ihr Framework verwaltet
                    seine Inhalte weiter selbst. Neue oder geänderte Texte und
                    nach einem Ansichtswechsel neu gerenderte Bereiche werden
                    automatisch erneut durchsucht. Laden Sie das Script mit{' '}
                    <code>async</code>, damit Ihre App auch dann startet, wenn
                    das Glossary einmal nicht erreichbar ist.
                </p>
                <p className="mt-3 text-sm text-muted-foreground">
                    Mit <code>data-mode="wrap"</code> (bisherige Darstellung)
                    rufen Single-Page-Apps nach jedem Ansichtswechsel{' '}
                    <code>EduksxGlossary.scan(element)</code> auf, mit «nur
                    erste Fundstelle»{' '}
                    <code>
                        EduksxGlossary.scan(element, {'{'} firstOnly: true {'}'}
                        )
                    </code>{' '}
                    oder vorher <code>EduksxGlossary.reset()</code>. Ältere
                    Browser ohne Highlight API zeigen keine Unterstreichung; der
                    Knopf «Begriffe auf dieser Seite» funktioniert trotzdem.
                </p>
            </Abschnitt>

            <Abschnitt titel="Gestaltung">
                <ul className="list-disc space-y-1 pl-6 text-sm">
                    <li>
                        Farbe der Unterstreichung:{' '}
                        <code>--gls-underline-color</code> (Vorgabe Textfarbe),
                        Hintergrund der Fundstelle unter der Maus:{' '}
                        <code>--gls-active-background</code>.
                    </li>
                    <li>
                        Ganz eigener Stil:{' '}
                        <code>
                            ::highlight(gls-term) {'{'} … {'}'}
                        </code>
                        .
                    </li>
                    <li>
                        Lage des Knopfs «Begriffe auf dieser Seite» (Vorgabe
                        unten rechts):{' '}
                        <code>
                            #gls-list {'{'} bottom: 4rem {'}'}
                        </code>
                        .
                    </li>
                </ul>
            </Abschnitt>

            <Abschnitt titel="Sicherheit">
                <ul className="list-disc space-y-1 pl-6 text-sm">
                    <li>
                        Mit Content-Security-Policy:{' '}
                        <code>script-src {origin}</code> und{' '}
                        <code>connect-src {origin}</code> erlauben.
                    </li>
                    <li>
                        Die Erklärbox zeigt Inhalte nur als Text und verlinkt
                        nur auf <code>{origin}/g/…</code>.
                    </li>
                    <li>
                        Der Index wird höchstens einmal täglich geladen (ETag)
                        und im Browser zwischengespeichert.
                    </li>
                </ul>
            </Abschnitt>

            <Abschnitt titel="3. Nur die Daten">
                <p className="text-sm text-muted-foreground">
                    Eigene Darstellung? Die öffentliche API liefert alles
                    Nötige, ohne Schlüssel.
                </p>
                <ul className="mt-2 list-disc space-y-1 pl-6 text-sm">
                    <li>
                        <a
                            href="/api/v1/index"
                            className="text-link underline underline-offset-4"
                        >
                            /api/v1/index
                        </a>{' '}
                        – kompakter Index für Erkennung und Erklärbox
                    </li>
                    <li>
                        <a
                            href="/api/docs"
                            className="text-link underline underline-offset-4"
                        >
                            Dokumentation
                        </a>
                        ,{' '}
                        <a
                            href="/api/swagger"
                            className="text-link underline underline-offset-4"
                        >
                            Swagger (ausprobieren)
                        </a>{' '}
                        und{' '}
                        <a
                            href="/api/postman.json"
                            className="text-link underline underline-offset-4"
                        >
                            Postman-Sammlung
                        </a>
                    </li>
                </ul>
            </Abschnitt>

            <Abschnitt titel="4. Browsererweiterung">
                <p className="text-sm text-muted-foreground">
                    Die Erweiterung für Chrome, Edge und Firefox erklärt
                    Abkürzungen auf beliebigen Webseiten – auch dort, wo das
                    Script nicht eingebunden ist. Sie lädt nur den öffentlichen
                    Index und sucht im Browser; Inhalte der besuchten Seiten
                    verlassen den Browser nicht. Hervorgehoben wird erst, wenn
                    Sie es im Menü der Erweiterung für eine Seite oder Website
                    einschalten.
                </p>
                {erweiterung ? (
                    <p className="mt-3 text-sm">
                        <a
                            href={erweiterung.download}
                            className="text-link underline underline-offset-4"
                        >
                            Erweiterung herunterladen (ZIP)
                        </a>
                        <span className="text-muted-foreground">
                            {' '}
                            – aus dem{' '}
                            <a
                                href={erweiterung.releases}
                                className="text-link underline underline-offset-4"
                            >
                                neuesten Release
                            </a>
                        </span>
                    </p>
                ) : null}
                <h3 className="mt-4 font-semibold">Von Hand installieren</h3>
                <ol className="mt-2 list-decimal space-y-1 pl-6 text-sm">
                    <li>
                        ZIP herunterladen und in einen eigenen Ordner entpacken.
                    </li>
                    <li>
                        <strong>Chrome bzw. Edge:</strong>{' '}
                        <code>chrome://extensions</code> bzw.{' '}
                        <code>edge://extensions</code> öffnen, «Entwicklermodus»
                        einschalten, «Entpackte Erweiterung laden» und den
                        entpackten Ordner wählen.
                    </li>
                    <li>
                        <strong>Firefox:</strong>{' '}
                        <code>about:debugging#/runtime/this-firefox</code>{' '}
                        öffnen, «Temporäres Add-on laden» und die Datei{' '}
                        <code>manifest.json</code> im Ordner wählen. Firefox
                        entfernt das Add-on beim Beenden wieder; dauerhaft nur
                        signiert über addons.mozilla.org.
                    </li>
                    <li>
                        Auf einer Seite das Symbol der Erweiterung anklicken und
                        «Auf dieser Seite hervorheben» wählen.
                    </li>
                </ol>
                <p className="mt-3 text-sm text-muted-foreground">
                    Den Ordner nicht löschen: Chrome und Edge laden die
                    Erweiterung bei jedem Start von dort. Für Schulen ist die
                    Verteilung über die Geräteverwaltung vorgesehen, sobald die
                    Erweiterung in den Stores erhältlich ist.
                </p>
            </Abschnitt>

            {mcp ? (
                <Abschnitt titel="5. KI-Assistenten (MCP)">
                    <p className="text-sm text-muted-foreground">
                        Assistenten wie Claude, ChatGPT, Copilot oder Rovo lesen
                        veröffentlichte Begriffe über das Model Context Protocol
                        (Streamable HTTP, ohne Anmeldung, 60 Anfragen pro
                        Minute). Werkzeuge: <code>glossary_search_terms</code>,{' '}
                        <code>glossary_get_term</code>,{' '}
                        <code>glossary_resolve_abbreviation</code>,{' '}
                        <code>glossary_explain_text</code>,{' '}
                        <code>glossary_list_categories</code>. Texte, die ein
                        Assistent zum Erklären schickt, werden nicht
                        gespeichert.
                    </p>
                    <p className="mt-3 text-sm font-medium">Claude Code</p>
                    <Code
                        text={`claude mcp add --transport http eduksx-glossary ${mcp}`}
                    />
                    <p className="mt-3 text-sm font-medium">
                        Claude Desktop, Cursor, VS Code u. a. (JSON)
                    </p>
                    <Code
                        text={`{
  "mcpServers": {
    "eduksx-glossary": { "type": "http", "url": "${mcp}" }
  }
}`}
                    />
                    <p className="mt-3 text-sm text-muted-foreground">
                        In claude.ai bzw. ChatGPT als eigenen Konnektor mit der
                        Adresse <code>{mcp}</code> hinzufügen. Rovo (Atlassian):
                        als MCP-Server im Rovo-Studio – noch nicht mit einem
                        Integrationstest bestätigt.
                    </p>
                </Abschnitt>
            ) : null}

            <Abschnitt titel="Datenmodell">
                <p className="text-sm text-muted-foreground">
                    Struktur der Datenbank (SQLite) – ohne Daten. Öffentlich
                    sind nur veröffentlichte Revisionen über Website und API;
                    die übrigen Tabellen sind intern.{' '}
                    <a
                        href="/entwickler/datenmodell.sql"
                        className="text-link underline underline-offset-4"
                        download
                    >
                        Als SQL-Script herunterladen
                    </a>
                </p>
                <h3 className="mt-4 font-semibold">Diagramm</h3>
                <Suspense fallback={null}>
                    <ErDiagram code={diagramm} />
                </Suspense>
                <h3 className="mt-6 font-semibold">
                    Tabellen ({datenmodell.length})
                </h3>
                <div className="mt-2 grid gap-2">
                    {datenmodell.map((t) => (
                        <TabelleKarte key={t.name} t={t} />
                    ))}
                </div>
            </Abschnitt>

            <Abschnitt titel="Lizenz">
                <p className="text-sm text-muted-foreground">
                    Script unter MIT-Lizenz, Daten unter CC BY 4.0 – die
                    Erklärbox nennt die Quelle «EduKSX-Glossary». Fragen und
                    Fehler:{' '}
                    <Link
                        href="/hilfe"
                        className="text-link underline underline-offset-4"
                    >
                        Hilfe
                    </Link>
                    .
                </p>
            </Abschnitt>
        </>
    );
}

function Abschnitt({
    titel,
    children,
}: {
    titel: string;
    children: ReactNode;
}) {
    return (
        <section className="mt-8">
            <h2 className="text-xl font-semibold">{titel}</h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function TabelleKarte({ t }: { t: Tabelle }) {
    return (
        <details className="rounded-lg border border-border">
            <summary className="cursor-pointer px-3 py-2 text-sm">
                <code className="font-semibold">{t.name}</code>
                {t.beschreibung ? (
                    <span className="text-muted-foreground">
                        {' '}
                        – {t.beschreibung}
                    </span>
                ) : null}
                {t.framework ? (
                    <span className="text-muted-foreground"> (Framework)</span>
                ) : null}
            </summary>
            <div
                className="overflow-x-auto border-t border-border"
                // scrollbar → mit der Tastatur erreichbar (#708)
                tabIndex={0}
                role="region"
                aria-label={`Spalten der Tabelle ${t.name}`}
            >
                <table className="w-full text-xs">
                    <thead className="bg-muted text-left">
                        <tr>
                            <th className="px-3 py-1.5 font-medium">Spalte</th>
                            <th className="px-3 py-1.5 font-medium">Typ</th>
                            <th className="px-3 py-1.5 font-medium">Pflicht</th>
                            <th className="px-3 py-1.5 font-medium">
                                Schlüssel
                            </th>
                            <th className="px-3 py-1.5 font-medium">Verweis</th>
                            <th className="px-3 py-1.5 font-medium">Vorgabe</th>
                        </tr>
                    </thead>
                    <tbody>
                        {t.spalten.map((c) => (
                            <tr key={c.name} className="border-t border-border">
                                <td className="px-3 py-1.5 font-mono">
                                    {c.name}
                                </td>
                                <td className="px-3 py-1.5 font-mono">
                                    {c.typ}
                                </td>
                                <td className="px-3 py-1.5">
                                    {c.pflicht ? 'ja' : 'nein'}
                                </td>
                                <td className="px-3 py-1.5">
                                    {c.schluessel ?? ''}
                                </td>
                                <td className="px-3 py-1.5 font-mono">
                                    {c.verweis ?? ''}
                                </td>
                                <td className="px-3 py-1.5 font-mono">
                                    {c.vorgabe ?? ''}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

function Code({ text }: { text: string }) {
    const [kopiert, setKopiert] = useState(false);

    return (
        <div className="mt-2 rounded-lg border border-border bg-muted/40">
            {/* scrollbar → mit der Tastatur erreichbar (#708) */}
            <pre className="overflow-x-auto p-3 text-xs" tabIndex={0}>
                <code>{text}</code>
            </pre>
            {typeof navigator !== 'undefined' && navigator.clipboard ? (
                <div className="border-t border-border p-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            navigator.clipboard.writeText(text).then(() => {
                                setKopiert(true);
                                window.setTimeout(
                                    () => setKopiert(false),
                                    2000,
                                );
                            })
                        }
                    >
                        {kopiert ? 'Kopiert' : 'Kopieren'}
                    </Button>
                </div>
            ) : null}
        </div>
    );
}
