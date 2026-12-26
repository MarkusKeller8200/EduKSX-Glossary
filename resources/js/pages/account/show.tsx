import {
    RightsOverview,
    type RightsOverviewData,
} from '@eduksx/ui/experimental';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import HistoryPanel, { type VerlaufEintrag } from '@/components/history-panel';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { NativeSelect } from '@/components/ui/native-select';
import { confirmAction } from '@/components/confirm-dialog';
import ExportMenu from '@/components/export-menu';
import NoticesPanel, { type KontoHinweise } from '@/components/notices-panel';

type Konto = {
    first_name: string;
    last_name: string;
    email: string;
    community_name: string;
    function: string;
    institution_kind: string;
    is_unified_municipality: boolean;
    institution_name: string;
    zweiter_faktor: boolean;
    zweiter_faktor_pflicht: boolean;
    passwort_gesetzt: boolean;
    identitaeten: Identitaet[];
    rollen: string[];
    /** wirksame Rollen dieser Sitzung (#838); null: Rollen des Glossary gelten */
    rollen_wirksam: WirksameRolle[] | null;
    news: boolean;
    news_seit: string | null;
};

type WirksameRolle = { name: string; ident: boolean; bis: string | null };

/** «Moderation (aus EduKSX-Ident, bis 23.3.2027)» */
const rolleText = (r: WirksameRolle) =>
    `${r.name} (${r.ident ? 'aus EduKSX-Ident' : 'im Glossary vergeben'}, ${
        r.bis
            ? `bis ${new Date(r.bis).toLocaleDateString('de-CH')}`
            : 'unbefristet'
    })`;

type Identitaet = {
    id: number;
    anbieter: string;
    art: string;
    seit: string | null;
    zuletzt: string | null;
};

type IdentProps = {
    moeglich: boolean;
    verknuepfungen: {
        id: string;
        anbieter: string;
        seit: string;
        /** false: frühere Verknüpfung, lässt sich nur noch lösen */
        aktuell: boolean;
    }[];
    /** Benutzerverwaltung hat gelöst: Eine neue Verknüpfung braucht ihre Freigabe */
    sperre: { freigegeben_bis: string | null } | null;
    /** nur auf test: Erprobung des zweiten Faktors von Ident */
    erprobung: {
        faktor: boolean;
        bestaetigt: string | null;
        moeglich: boolean;
    } | null;
    /** Rollen kommen aus Ident (#186) */
    rollen: boolean;
    /** Warum sich das Konto jetzt nicht verknüpfen lässt */
    hindernis: string | null;
};

/** Mein Konto (#39): Angaben, Passwort, zweiter Faktor, Konto löschen. */
export default function AccountShow({
    konto,
    rechte,
    einrichtungen,
    schularten,
    microsoft,
    ident,
    emailAenderbar,
    verlauf,
    verlaufOhneIdent,
    moderation,
    hinweise,
}: {
    konto: Konto;
    einrichtungen: Record<string, string>;
    schularten: string[];
    microsoft: boolean;
    ident: IdentProps;
    /** eigene Rollen und Rechte (#892); null: gerade nicht verfügbar */
    rechte: RightsOverviewData | null;
    emailAenderbar: boolean;
    verlauf: VerlaufEintrag[];
    verlaufOhneIdent: boolean;
    moderation: Moderation;
    hinweise: KontoHinweise;
}) {
    return (
        <>
            <Head title="Mein Konto" />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Mein Konto
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {konto.email} ·{' '}
                        {konto.rollen_wirksam?.map(rolleText).join(', ') ||
                            konto.rollen.join(', ') ||
                            (konto.rollen_wirksam
                                ? 'keine besondere Rolle'
                                : 'ohne Rolle')}
                    </p>
                </div>
                <Button
                    variant="outline"
                    onClick={() => router.post('/abmelden')}
                >
                    Abmelden
                </Button>
            </div>

            <Angaben
                konto={konto}
                einrichtungen={einrichtungen}
                schularten={schularten}
            />
            <EmailAendern
                email={konto.email}
                aenderbar={emailAenderbar}
                passwortGesetzt={konto.passwort_gesetzt}
            />
            {/* «Meine Organisation» direkt nach den Angaben (#418) */}
            <MeineOrganisation />
            <section
                id="rechte"
                className="mt-8 max-w-2xl scroll-mt-[var(--kopf-hoehe,4rem)] border-t border-border pt-6"
            >
                {rechte ? (
                    <RightsOverview
                        data={rechte}
                        identLoginHref={
                            ident.moeglich
                                ? '/anmelden/extern/ident'
                                : undefined
                        }
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Die Übersicht Ihrer Rollen und Rechte ist zurzeit nicht
                        verfügbar. Bitte laden Sie die Seite später neu.
                    </p>
                )}
            </section>
            {konto.passwort_gesetzt ? (
                <Passwort />
            ) : (
                <PasswortSetzen mailversand={emailAenderbar} />
            )}
            <Anmeldedienste konto={konto} microsoft={microsoft} />
            <EduksxIdent konto={konto} ident={ident} />
            <Export />
            <MeineVorschlaege />
            <News aktiv={konto.news} seit={konto.news_seit} />

            <Bewerben moderation={moderation} />

            <Abschnitt titel="Zweiter Faktor">
                <p className="text-sm text-muted-foreground">
                    {konto.zweiter_faktor
                        ? 'Eingerichtet.'
                        : konto.zweiter_faktor_pflicht
                          ? 'Für Ihre Rechte nötig – bitte einrichten.'
                          : 'Freiwillig – schützt das Konto zusätzlich mit einem Code aus einer Authenticator-App.'}
                </p>
                <div className="mt-3">
                    <Button asChild variant="outline">
                        <Link href="/konto/zwei-faktor">
                            {konto.zweiter_faktor ? 'Verwalten' : 'Einrichten'}
                        </Link>
                    </Button>
                </div>
            </Abschnitt>

            <NoticesPanel hinweise={hinweise} />

            <Loeschen
                passwortGesetzt={konto.passwort_gesetzt}
                zweiterFaktor={konto.zweiter_faktor}
            />
            <HistoryPanel
                eintraege={verlauf}
                hinweis={
                    verlaufOhneIdent
                        ? 'Ihr Konto ist nicht mit EduKSX-Ident verknüpft. Einträge aus einer früheren, gelösten Verknüpfung können hier fehlen.'
                        : undefined
                }
            />
        </>
    );
}

/** Link zu den eigenen Vorschlägen (#113), nur mit Recht «propose». */
function MeineVorschlaege() {
    const { auth } = usePage().props;
    if (!auth.can.propose) {
        return null;
    }

    return (
        <Abschnitt titel="Meine Vorschläge">
            <p className="text-sm text-muted-foreground">
                Eingereichte Begriffe und Korrekturen mit ihrem Stand,
                Rückfragen der Redaktion beantworten.
            </p>
            <div className="mt-3 flex flex-wrap gap-2">
                <Button asChild variant="outline">
                    <Link href="/vorschlaege">Meine Vorschläge</Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href="/vorschlaege/neu">Begriff vorschlagen</Link>
                </Button>
            </div>
        </Abschnitt>
    );
}

/** News zum Glossary (#169): freiwillig, keine Werbung. */
function News({ aktiv, seit }: { aktiv: boolean; seit: string | null }) {
    return (
        <Abschnitt titel="News">
            <p className="text-sm text-muted-foreground">
                Gelegentlich News zum Glossary per E-Mail (neue Funktionen,
                wichtige Änderungen) – keine Werbung.{' '}
                {aktiv
                    ? `Sie erhalten News${seit ? ` (seit ${seit})` : ''}.`
                    : 'Sie erhalten keine News.'}
            </p>
            <div className="mt-3">
                <Button
                    variant="outline"
                    onClick={() =>
                        router.post(
                            '/konto/news',
                            { news: !aktiv },
                            { preserveScroll: true },
                        )
                    }
                >
                    {aktiv ? 'News abbestellen' : 'News erhalten'}
                </Button>
            </div>
        </Abschnitt>
    );
}

/** Organisation (#148): gründen, Mitglieder, Einladungen – für alle angemeldeten Konten. */
function MeineOrganisation() {
    return (
        <Abschnitt titel="Meine Organisation">
            <p className="text-sm text-muted-foreground">
                Gemeinsame Darstellung der Begriffe für eine Schule, Gemeinde
                oder ein Team: gründen, Mitglieder einladen, Einladungen
                annehmen.
            </p>
            <div className="mt-3">
                <Button asChild variant="outline">
                    <Link href="/organisation">Meine Organisation</Link>
                </Button>
            </div>
        </Abschnitt>
    );
}

/** Export veröffentlichter Begriffe (#111), nur mit Recht «export». */
function Export() {
    const { auth } = usePage().props;
    if (!auth.can.export) {
        return null;
    }

    return (
        <Abschnitt titel="Export">
            <p className="text-sm text-muted-foreground">
                Alle veröffentlichten Begriffe mit den öffentlichen Feldern –
                ohne Entwürfe und redaktionelle Notizen. Die Daten stehen unter
                CC BY 4.0 (Quelle «EduKSX-Glossary» angeben).
            </p>
            <div className="mt-3">
                {/* gleiches Menü wie auf der Startseite (#138), hier mit allen Begriffen */}
                <ExportMenu endpoint="/export" allowed />
            </div>
        </Abschnitt>
    );
}

function Abschnitt({
    titel,
    id,
    children,
}: {
    titel: string;
    /** Sprungmarke; die fixierte Kopfzeile verdeckt den Titel nicht */
    id?: string;
    children: ReactNode;
}) {
    return (
        <section
            id={id}
            className="mt-8 max-w-2xl scroll-mt-[var(--kopf-hoehe,4rem)] border-t border-border pt-6"
        >
            <h2 className="text-lg font-semibold">{titel}</h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function Feld({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function Angaben({
    konto,
    einrichtungen,
    schularten,
}: {
    konto: Konto;
    einrichtungen: Record<string, string>;
    schularten: string[];
}) {
    const form = useForm({
        first_name: konto.first_name,
        last_name: konto.last_name,
        community_name: konto.community_name,
        function: konto.function,
        institution_kind: konto.institution_kind,
        is_unified_municipality: konto.is_unified_municipality,
        institution_name: konto.institution_name,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/konto', { preserveScroll: true });
    };

    return (
        <Abschnitt titel="Angaben">
            <form onSubmit={submit} className="grid gap-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Feld
                        id="first_name"
                        label="Vorname *"
                        error={form.errors.first_name}
                    >
                        <Input
                            id="first_name"
                            autoComplete="given-name"
                            value={form.data.first_name}
                            onChange={(e) =>
                                form.setData('first_name', e.target.value)
                            }
                            required
                        />
                    </Feld>
                    <Feld
                        id="last_name"
                        label="Nachname *"
                        error={form.errors.last_name}
                    >
                        <Input
                            id="last_name"
                            autoComplete="family-name"
                            value={form.data.last_name}
                            onChange={(e) =>
                                form.setData('last_name', e.target.value)
                            }
                            required
                        />
                    </Feld>
                </div>
                <Feld
                    id="community_name"
                    label="Community-Name (freiwillig, öffentlich bei Vorschlägen)"
                    error={form.errors.community_name}
                >
                    <Input
                        id="community_name"
                        value={form.data.community_name}
                        onChange={(e) =>
                            form.setData('community_name', e.target.value)
                        }
                    />
                </Feld>
                <Feld
                    id="function"
                    label="Funktion"
                    error={form.errors.function}
                >
                    <Input
                        id="function"
                        placeholder="z. B. Schulleitung"
                        value={form.data.function}
                        onChange={(e) =>
                            form.setData('function', e.target.value)
                        }
                    />
                </Feld>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Feld
                        id="institution_kind"
                        label="Art der Einrichtung"
                        error={form.errors.institution_kind}
                    >
                        <NativeSelect
                            id="institution_kind"
                            value={form.data.institution_kind}
                            onChange={(e) =>
                                form.setData('institution_kind', e.target.value)
                            }
                        >
                            <option value="">–</option>
                            {Object.entries(einrichtungen).map(
                                ([wert, text]) => (
                                    <option key={wert} value={wert}>
                                        {text}
                                    </option>
                                ),
                            )}
                        </NativeSelect>
                    </Feld>
                    <Feld
                        id="institution_name"
                        label="Schule / Gemeinde / Organisation / Behörde"
                        error={form.errors.institution_name}
                    >
                        <Input
                            id="institution_name"
                            value={form.data.institution_name}
                            onChange={(e) =>
                                form.setData('institution_name', e.target.value)
                            }
                        />
                    </Feld>
                </div>
                {schularten.includes(form.data.institution_kind) ? (
                    <Checkbox
                        label={
                            <>
                                Einheitsgemeinde (Schule und politische Gemeinde
                                vereint)
                            </>
                        }
                        id="is_unified_municipality"
                        checked={form.data.is_unified_municipality}
                        onCheckedChange={(v) =>
                            form.setData('is_unified_municipality', v === true)
                        }
                    />
                ) : null}
                <p className="text-sm text-muted-foreground">
                    Nur Moderation und Administration sehen Name, E-Mail,
                    Funktion und Einrichtung.
                </p>
                <div>
                    <Button
                        type="submit"
                        disabled={form.processing || !form.isDirty}
                    >
                        Angaben speichern
                    </Button>
                </div>
            </form>
        </Abschnitt>
    );
}

/** Verweis auf den Abschnitt, der den Weg zum eigenen Passwort nennt (#837) */
const PasswortVerweis = () => (
    <a
        href="#passwort"
        className="text-link underline-offset-4 hover:underline"
    >
        «Passwort»
    </a>
);

/** Konto aus einem Anmeldedienst ohne eigenes Passwort (#837): Link zum Setzen an die eigene Adresse. */
function PasswortSetzen({ mailversand }: { mailversand: boolean }) {
    const form = useForm({});
    const fehler = (form.errors as Record<string, string | undefined>)
        .passwort_link;

    return (
        <Abschnitt titel="Passwort" id="passwort">
            <p className="text-sm text-muted-foreground">
                Ihr Konto hat kein eigenes Passwort, Sie melden sich über einen
                Anmeldedienst an.{' '}
                {mailversand
                    ? 'Möchten Sie eines setzen, schicken wir einen Link an die E-Mail-Adresse Ihres Kontos. Nach dem Setzen enden alle Sitzungen im Glossary, und Sie melden sich neu an. Bei EduKSX-Ident oder Microsoft können Sie angemeldet bleiben.'
                    : 'Möchten Sie eines setzen, wenden Sie sich bitte an die Administration. Der Mailversand ist nicht eingerichtet.'}
            </p>
            {mailversand ? (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        // die Bestätigung steht zuoberst auf der Seite, ein Fehler beim Knopf
                        form.post('/konto/passwort-link', {
                            preserveScroll: 'errors',
                        });
                    }}
                    className="mt-3 grid gap-2"
                >
                    <div>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Link zum Setzen eines Passworts senden
                        </Button>
                    </div>
                    <InputError role="alert" message={fehler} />
                </form>
            ) : null}
        </Abschnitt>
    );
}

function Passwort() {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/konto/passwort', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <Abschnitt titel="Passwort">
            <form onSubmit={submit} className="grid gap-4">
                <Feld
                    id="current_password"
                    label="Bisheriges Passwort"
                    error={form.errors.current_password}
                >
                    <Input
                        id="current_password"
                        type="password"
                        autoComplete="current-password"
                        value={form.data.current_password}
                        onChange={(e) =>
                            form.setData('current_password', e.target.value)
                        }
                        required
                    />
                </Feld>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Feld
                        id="password"
                        label="Neues Passwort (mind. 15 Zeichen, mit zweitem Faktor 12)"
                        error={form.errors.password}
                    >
                        <Input
                            id="password"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            required
                        />
                    </Feld>
                    <Feld id="password_confirmation" label="Wiederholen">
                        <Input
                            id="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(e) =>
                                form.setData(
                                    'password_confirmation',
                                    e.target.value,
                                )
                            }
                            required
                        />
                    </Feld>
                </div>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Passwort ändern
                    </Button>
                </div>
            </form>
        </Abschnitt>
    );
}

function Anmeldedienste({
    konto,
    microsoft,
}: {
    konto: Konto;
    microsoft: boolean;
}) {
    const form = useForm({ password: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const hatMicrosoft = konto.identitaeten.some(
        (i) => i.anbieter === 'Microsoft',
    );
    const verknuepfen = (e: FormEvent) => {
        e.preventDefault();
        // nach der Passwortbestätigung leitet der Server zu Microsoft weiter
        form.post('/konto/anmeldedienste/microsoft', {
            onFinish: () => form.reset('password'),
        });
    };
    // Lösen mit Passwortfeld statt window.prompt (Klartext, #59)
    const [loesenId, setLoesenId] = useState<number | null>(null);
    const loesenForm = useForm({ password: '' });
    const loesen = (e: FormEvent) => {
        e.preventDefault();
        if (loesenId === null) {
            return;
        }
        loesenForm.delete(`/konto/anmeldedienste/${loesenId}`, {
            preserveScroll: true,
            onSuccess: () => setLoesenId(null),
            onFinish: () => loesenForm.reset('password'),
        });
    };

    if (!microsoft && konto.identitaeten.length === 0) {
        return null;
    }

    return (
        <Abschnitt titel="Anmeldedienste">
            {konto.identitaeten.length > 0 ? (
                <ul className="grid gap-2 text-sm">
                    {konto.identitaeten.map((i) => (
                        <li
                            key={i.id}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border p-3"
                        >
                            <span>
                                <span className="font-medium">
                                    {i.anbieter}
                                </span>{' '}
                                ({i.art}) · seit {i.seit ?? '–'} · zuletzt{' '}
                                {i.zuletzt ?? '–'}
                            </span>
                            {!konto.passwort_gesetzt ? (
                                <span className="text-muted-foreground">
                                    Lösen geht erst mit einem eigenen Passwort,
                                    siehe <PasswortVerweis />.
                                </span>
                            ) : loesenId === i.id ? null : (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => {
                                        loesenForm.clearErrors();
                                        setLoesenId(i.id);
                                    }}
                                >
                                    Lösen
                                </Button>
                            )}
                            {loesenId === i.id ? (
                                <form
                                    onSubmit={loesen}
                                    className="grid w-full gap-2 sm:grid-cols-[1fr_auto_auto] sm:items-end"
                                >
                                    <Feld
                                        id={`unlink_password_${i.id}`}
                                        label={`${i.anbieter} lösen – Passwort bestätigen`}
                                    >
                                        <Input
                                            id={`unlink_password_${i.id}`}
                                            type="password"
                                            autoComplete="current-password"
                                            value={loesenForm.data.password}
                                            onChange={(e) =>
                                                loesenForm.setData(
                                                    'password',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                (
                                                    loesenForm.errors as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                ).identitaet
                                            }
                                        />
                                    </Feld>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={loesenForm.processing}
                                    >
                                        Verknüpfung lösen
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            setLoesenId(null);
                                            loesenForm.reset('password');
                                        }}
                                    >
                                        Abbrechen
                                    </Button>
                                </form>
                            ) : null}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Microsoft ist nicht verknüpft.
                </p>
            )}
            <InputError className="mt-2" message={errors.identitaet} />
            {microsoft && !hatMicrosoft && konto.passwort_gesetzt ? (
                <form onSubmit={verknuepfen} className="mt-4 grid gap-3">
                    <Feld
                        id="link_password"
                        label="Microsoft verknüpfen – Passwort bestätigen"
                    >
                        <Input
                            id="link_password"
                            type="password"
                            autoComplete="current-password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            required
                        />
                    </Feld>
                    <div>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Mit Microsoft verknüpfen
                        </Button>
                    </div>
                </form>
            ) : null}
        </Abschnitt>
    );
}

/** EduKSX-Ident verknüpfen und lösen (#185). Alle Verknüpfungen stehen einzeln da, keine bleibt unbemerkt. */
function EduksxIdent({ konto, ident }: { konto: Konto; ident: IdentProps }) {
    const seitenfehler = (
        usePage().props.errors as Record<string, string | undefined>
    ).ident;
    const verknuepft = ident.verknuepfungen.length > 0;
    const aktuell = ident.verknuepfungen.some((v) => v.aktuell);
    if (!ident.moeglich && !verknuepft) {
        return null;
    }

    return (
        <Abschnitt titel="EduKSX-Ident">
            <p className="text-sm text-muted-foreground">
                {!ident.moeglich
                    ? !konto.passwort_gesetzt
                        ? 'Die Anmeldung mit EduKSX-Ident ist ausgeschaltet. Die bestehende Verknüpfung bleibt gespeichert.'
                        : 'Die Anmeldung mit EduKSX-Ident ist ausgeschaltet. Sie können die bestehende Verknüpfung lösen; danach melden Sie sich neu an.'
                    : aktuell && !konto.passwort_gesetzt
                      ? 'Sie melden sich mit EduKSX-Ident an. Ein eigenes Passwort für das Glossary hat Ihr Konto nicht.'
                      : aktuell
                        ? 'Sie können sich mit EduKSX-Ident oder mit E-Mail und Passwort anmelden. Ein Konto ist mit höchstens einem Konto bei EduKSX-Ident verknüpft. Nach dem Lösen enden Ihre Sitzungen über EduKSX-Ident.'
                        : ident.rollen
                          ? 'Nach dem Verknüpfen können Sie sich auch mit EduKSX-Ident anmelden. Gespeichert werden Ihre Kennung bei EduKSX-Ident und der Zeitpunkt, für die Dauer einer Anmeldung zudem verschlüsselt Ihre Rollen, der Nachweis des zweiten Faktors und die Token. Dafür melden Sie sich bei EduKSX-Ident neu an.'
                          : 'Nach dem Verknüpfen können Sie sich auch mit EduKSX-Ident anmelden. Gespeichert werden nur Ihre Kennung bei EduKSX-Ident und der Zeitpunkt. Dafür melden Sie sich bei EduKSX-Ident neu an.'}
            </p>
            {ident.moeglich && ident.rollen ? (
                <p className="mt-2 text-sm">
                    {aktuell && !konto.passwort_gesetzt
                        ? 'Ihre Rollen kommen von EduKSX-Ident.'
                        : aktuell
                          ? 'Ihre Rollen kommen von EduKSX-Ident und gelten nur nach einer Anmeldung dort. Rechte, die Sie vor dem Verknüpfen im Glossary hatten, ruhen.'
                          : 'Nach dem Verknüpfen kommen Ihre Rollen nur noch von EduKSX-Ident. Rechte, die Sie heute im Glossary haben, ruhen und kommen nach dem Lösen nicht von selbst zurück.'}
                </p>
            ) : null}
            {!konto.passwort_gesetzt ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    {aktuell || !ident.moeglich
                        ? 'Zum Lösen der Verknüpfung'
                        : verknuepft
                          ? 'Zum Verknüpfen und zum Lösen der früheren Verknüpfung'
                          : 'Zum Verknüpfen'}{' '}
                    braucht Ihr Konto zuerst ein eigenes Passwort. Wie Sie dazu
                    kommen, steht oben im Abschnitt <PasswortVerweis />.
                </p>
            ) : (
                ident.verknuepfungen.map((v) => (
                    <IdentFormular
                        key={v.id}
                        loesen={v}
                        mitCode={konto.zweiter_faktor}
                    />
                ))
            )}
            {!konto.passwort_gesetzt ||
            aktuell ||
            !ident.moeglich ? null : ident.hindernis ? (
                <p className="mt-2 text-sm">{ident.hindernis}</p>
            ) : ident.sperre && !ident.sperre.freigegeben_bis ? (
                <p className="mt-2 text-sm">
                    Die Benutzerverwaltung hat die bisherige Verknüpfung gelöst.
                    Bitte lassen Sie dort zuerst eine neue Verknüpfung
                    freigeben.
                </p>
            ) : (
                <IdentFormular mitCode={konto.zweiter_faktor} />
            )}
            <InputError className="mt-2" message={seitenfehler} />
            {ident.erprobung ? (
                <IdentErprobung stand={ident.erprobung} />
            ) : null}
        </Abschnitt>
    );
}

/** Nur auf test: zeigt, was EduKSX-Ident belegt, und löst eine frische Bestätigung aus. */
function IdentErprobung({
    stand,
}: {
    stand: NonNullable<IdentProps['erprobung']>;
}) {
    const form = useForm({});

    return (
        <div className="mt-6 grid gap-3 border-t pt-4">
            <h3 className="text-sm font-semibold">Erprobung (nur auf test)</h3>
            <p className="text-sm">
                Zweiter Faktor von EduKSX-Ident bei der Anmeldung:{' '}
                <strong>{stand.faktor ? 'belegt' : 'nicht belegt'}</strong>
            </p>
            {stand.bestaetigt ? (
                <p className="text-sm">
                    Zuletzt bestätigt um {stand.bestaetigt} Uhr
                </p>
            ) : null}
            {stand.moeglich ? (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/konto/anmeldedienste/ident/bestaetigen');
                    }}
                >
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        Bei EduKSX-Ident bestätigen
                    </Button>
                </form>
            ) : null}
        </div>
    );
}

function IdentFormular({
    loesen,
    mitCode,
}: {
    loesen?: IdentProps['verknuepfungen'][number];
    mitCode: boolean;
}) {
    const form = useForm({ password: '', code: '' });
    const id = `ident_${loesen?.id ?? 'neu'}`;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const optionen = { preserveScroll: true, onFinish: () => form.reset() };
        if (loesen) {
            form.delete(`/konto/anmeldedienste/ident/${loesen.id}`, optionen);
        } else {
            form.post('/konto/anmeldedienste/ident', optionen);
        }
    };

    return (
        <form onSubmit={submit} className="mt-4 grid gap-3">
            {loesen ? (
                <p className="text-sm font-medium">
                    {loesen.aktuell ? 'Verknüpft' : 'Frühere Verknüpfung'} seit{' '}
                    {loesen.seit}
                </p>
            ) : null}
            <Feld
                id={`${id}_password`}
                label="Passwort vom Glossary bestätigen"
            >
                <Input
                    id={`${id}_password`}
                    type="password"
                    autoComplete="current-password"
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    required
                />
            </Feld>
            {mitCode ? (
                <Feld id={`${id}_code`} label="Code des zweiten Faktors">
                    <Input
                        id={`${id}_code`}
                        autoComplete="one-time-code"
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                        required
                    />
                </Feld>
            ) : null}
            <div>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    {loesen
                        ? 'Verknüpfung lösen'
                        : 'Mit EduKSX-Ident verknüpfen'}
                </Button>
            </div>
        </form>
    );
}

function Loeschen({
    passwortGesetzt,
    zweiterFaktor,
}: {
    passwortGesetzt: boolean;
    zweiterFaktor: boolean;
}) {
    const form = useForm({ password: '' });
    // ohne Passwort und ohne zweiten Faktor: Link per Mail statt sofort löschen (#445)
    const perLink = !passwortGesetzt && !zweiterFaktor;
    const submit = async (e: FormEvent) => {
        e.preventDefault();
        if (
            perLink ||
            (await confirmAction(
                'Konto endgültig löschen? Die Anmeldung ist danach nicht mehr möglich.',
            ))
        ) {
            form.post('/konto/loeschen', {
                preserveScroll: true,
                onSuccess: () => form.reset('password'),
            });
        }
    };

    return (
        <Abschnitt titel="Konto löschen">
            <form onSubmit={submit} className="grid gap-4">
                <p className="text-sm text-muted-foreground">
                    Löscht Ihre Angaben und beendet alle Sitzungen. Einträge im
                    Sicherheitsprotokoll bleiben nach dem Löschkonzept erhalten.
                </p>
                <p className="text-sm text-muted-foreground">
                    Vorher alle Daten zu Ihrem Konto ansehen:{' '}
                    <a href="/konto/meine-daten" className="underline">
                        Meine Daten herunterladen (JSON)
                    </a>
                    .
                </p>
                {perLink ? (
                    <p className="text-sm text-muted-foreground">
                        Ihr Konto hat kein eigenes Passwort. Nach der Eingabe
                        schicken wir einen Link an Ihre E-Mail-Adresse; erst
                        damit wird das Konto gelöscht.
                    </p>
                ) : null}
                <Feld
                    id="delete_password"
                    label={
                        passwortGesetzt
                            ? 'Passwort bestätigen'
                            : zweiterFaktor
                              ? 'Code aus der Authenticator-App'
                              : 'Zur Bestätigung «LÖSCHEN» eingeben'
                    }
                    error={form.errors.password}
                >
                    <Input
                        id="delete_password"
                        type={passwortGesetzt ? 'password' : 'text'}
                        inputMode={
                            !passwortGesetzt && zweiterFaktor
                                ? 'numeric'
                                : undefined
                        }
                        autoComplete={
                            passwortGesetzt
                                ? 'current-password'
                                : zweiterFaktor
                                  ? 'one-time-code'
                                  : 'off'
                        }
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        required
                    />
                </Feld>
                <div>
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={form.processing}
                    >
                        {perLink ? 'Link zum Löschen senden' : 'Konto löschen'}
                    </Button>
                </div>
            </form>
        </Abschnitt>
    );
}

/** E-Mail-Adresse ändern (#416): Link an die neue Adresse, Hinweis an die alte; gilt erst nach der Bestätigung. */
function EmailAendern({
    email,
    aenderbar,
    passwortGesetzt,
}: {
    email: string;
    aenderbar: boolean;
    passwortGesetzt: boolean;
}) {
    const form = useForm({ email: '', current_password: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/konto/email', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onFinish: () => form.reset('current_password'),
        });
    };

    return (
        <Abschnitt titel="E-Mail-Adresse">
            <p className="text-sm">
                Heute: <span className="font-medium">{email}</span>
            </p>
            {aenderbar ? (
                <form onSubmit={submit} className="mt-3 grid max-w-xl gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Feld
                            id="neue_email"
                            label="Neue E-Mail-Adresse"
                            error={form.errors.email}
                        >
                            <Input
                                id="neue_email"
                                type="email"
                                autoComplete="email"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                required
                            />
                        </Feld>
                        {passwortGesetzt ? (
                            <Feld
                                id="email_passwort"
                                label="Aktuelles Passwort"
                                error={form.errors.current_password}
                            >
                                <Input
                                    id="email_passwort"
                                    type="password"
                                    autoComplete="current-password"
                                    value={form.data.current_password}
                                    onChange={(e) =>
                                        form.setData(
                                            'current_password',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </Feld>
                        ) : null}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Wir schicken einen Link an die neue Adresse; erst nach
                        dem Klick gilt sie. Die bisherige Adresse erhält einen
                        Hinweis.
                    </p>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            Link senden
                        </Button>
                    </div>
                </form>
            ) : (
                <p className="mt-2 text-sm text-muted-foreground">
                    Die Adresse lässt sich ändern, sobald der Mailversand
                    eingerichtet ist.
                </p>
            )}
        </Abschnitt>
    );
}

type Moderation = {
    /** Rollen kommen aus Ident, hier keine Bewerbung */
    ident: boolean;
    moderator: boolean;
    fehlt: string[];
    offen: { id: number; am: string | null; begruendung: string } | null;
    abgelehnt: { am: string | null; hinweis: string | null } | null;
};

/** Als Moderator/in bewerben (#460): Voraussetzung zweiter Faktor und bestätigte Adresse; entscheiden nur Admins. */
function Bewerben({ moderation: m }: { moderation: Moderation }) {
    const form = useForm({ begruendung: '' });
    if (m.moderator || (m.ident && !m.offen)) {
        return null;
    }
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/konto/moderation', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <section
            id="moderation"
            className="mt-8 max-w-2xl scroll-mt-24 border-t border-border pt-6"
        >
            <h2 className="text-lg font-semibold">
                Als Moderator/in mithelfen
            </h2>
            <p className="mt-3 text-sm text-muted-foreground">
                Moderatorinnen und Moderatoren prüfen Vorschläge der Community
                und pflegen Begriffe. Über Bewerbungen entscheidet die
                Administration; Sie erhalten eine Mail.
            </p>
            {m.offen ? (
                <div className="mt-3 rounded-lg border border-border bg-muted px-3 py-2 text-sm">
                    <p>Ihre Bewerbung vom {m.offen.am} ist in Prüfung.</p>
                    <p className="mt-1 whitespace-pre-line text-muted-foreground">
                        {m.offen.begruendung}
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        className="mt-2"
                        onClick={async () => {
                            if (
                                await confirmAction('Bewerbung zurückziehen?')
                            ) {
                                router.delete(
                                    `/konto/moderation/${m.offen?.id}`,
                                    { preserveScroll: true },
                                );
                            }
                        }}
                    >
                        Zurückziehen
                    </Button>
                </div>
            ) : m.fehlt.length > 0 ? (
                <p className="mt-3 text-sm">
                    Zum Bewerben fehlt noch: {m.fehlt.join(', ')}.{' '}
                    {m.fehlt.includes('zweiter Faktor') ? (
                        <Link
                            href="/konto/zwei-faktor"
                            className="text-link underline underline-offset-4"
                        >
                            Zweiten Faktor einrichten
                        </Link>
                    ) : null}
                </p>
            ) : (
                <form onSubmit={submit} className="mt-3 grid gap-2">
                    {m.abgelehnt ? (
                        <p className="text-sm text-muted-foreground">
                            Ihre letzte Bewerbung ({m.abgelehnt.am}) wurde nicht
                            angenommen
                            {m.abgelehnt.hinweis
                                ? `: ${m.abgelehnt.hinweis}`
                                : '.'}
                        </p>
                    ) : null}
                    <Label htmlFor="bewerbung">
                        Warum möchten Sie mithelfen? (kurz)
                    </Label>
                    <Textarea
                        id="bewerbung"
                        maxLength={1000}
                        rows={4}
                        value={form.data.begruendung}
                        onChange={(e) =>
                            form.setData('begruendung', e.target.value)
                        }
                        required
                    />
                    <InputError message={form.errors.begruendung} />
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            Bewerben
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}
