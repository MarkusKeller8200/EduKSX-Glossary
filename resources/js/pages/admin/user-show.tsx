import { Head, Link, router, useForm } from '@inertiajs/react';
import HistoryPanel, { type VerlaufEintrag } from '@/components/history-panel';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Alert, Badge } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmAction } from '@/components/confirm-dialog';
import CoreRightsNotice, {
    type CoreRights,
} from '@/components/core-rights-notice';

type Benutzer = {
    id: string;
    name: string;
    email: string;
    community_name: string | null;
    funktion: string | null;
    einrichtung: string;
    letzte_anmeldung: string | null;
    status: string;
    gesperrt_am: string | null;
    sperrgrund: string | null;
    ident_gesperrt_am: string | null;
    /** Die Sperre aus EduKSX-Ident gilt noch; aufheben kann sie nur eine Anmeldung dort */
    ident_sperrt: boolean;
    /** Konto aus EduKSX-Ident ohne Schule (#186) */
    ruht_bis: string | null;
    /** zum Löschen vorgemerkt (#626) */
    geloescht_am: string | null;
    loeschen_am: string | null;
    darf_wiederherstellen: boolean;
    zweiter_faktor: boolean;
    angelegt: string | null;
    angaben: {
        vorname: string;
        nachname: string;
        art_einrichtung: string | null;
        einrichtung_name: string | null;
        einheitsgemeinde: boolean;
        organisation: { id: string; name: string; rolle: string } | null;
        passwort_gesetzt: boolean;
        zweiter_faktor_seit: string | null;
        anmeldedienste: {
            anbieter: string;
            seit: string | null;
            zuletzt: string | null;
        }[];
        datenschutz_version: string | null;
        datenschutz_am: string | null;
        news: boolean;
        news_am: string | null;
        hinweis_inaktiv_am: string | null;
    };
    rechte: string[];
    selbst: boolean;
};

/** Verknüpfung mit EduKSX-Ident; die Kennung dort erscheint nie */
type IdentStand = {
    verknuepft: boolean;
    /** Organisation der eigenen Sitzung über Ident; nur für sie lässt sich ein anderes Konto freigeben (VK4 e) */
    organisation: string | null;
    sperre: {
        freigegeben_bis: string | null;
        /** Freigabe gilt für ein anderes Konto (irrtümlich verknüpft) */
        anderes_konto: boolean;
        /** Entscheid liegt vor, wirkt mit der nächsten Anmeldung der Person */
        entschieden: boolean;
    } | null;
    moeglich: boolean;
    /** Sitzung über EduKSX-Ident: Bestätigung dort statt mit eigenem Code */
    bei_ident: boolean;
    /** Eigene Bestätigung ist noch frisch genug für den nächsten Schritt */
    bestaetigt: boolean;
    /** Ergebnis der eben geprüften Anfrage */
    anfrage: IdentAnfrage | null;
    /** Darf die angemeldete Person über eine Anfrage entscheiden? Null, solange das nicht feststeht */
    entscheid: 'moeglich' | 'beteiligt' | 'unbekannt' | null;
};

type IdentAnfrage = {
    bisherige: boolean;
    passwort: boolean;
    microsoft: boolean;
    /** Anmeldung möglich: weder gesperrt noch ruhend */
    nutzbar: boolean;
    /** Ein neues Konto darf dieses ersetzen */
    ersetzbar: boolean;
    gueltig_bis: string;
    /** Die eigene Sitzung gilt für die Organisation des anderen Kontos (VK4 e) */
    zustimmbar: boolean;
    ziel: { id: string; name: string; email: string } | null;
};

/** Sperren und zweiter Faktor nach den Regeln des Core (#894); fehlt, wenn die eigenen Rechte dafür nicht reichen */
type Sicherheit = {
    gruende: Record<string, string>;
    /** Eigene Bestätigung ist noch frisch genug */
    bestaetigt: boolean;
    /** Sitzung über EduKSX-Ident: Bestätigung dort statt mit eigenem Code */
    bei_ident: boolean;
    /** Zurücksetzen löst die Verknüpfung mit EduKSX-Ident (#828) */
    loest_ident: boolean;
    war_ident: boolean;
    /** Zurückgesetzt, die Person hat den neuen Faktor noch nicht eingerichtet */
    wartet_auf_person: boolean;
    zweite_person: boolean;
    /** Wie die Anfrage geprüft wurde; Pflicht bei Konten, die eine zweite Person brauchen (#961) */
    pruefwege: { wert: string; text: string }[];
    antrag: {
        id: string;
        am: string | null;
        bis: string;
        eigener: boolean;
    } | null;
    /** Nur in der Antwort nach dem Zurücksetzen, bei der Person, die es ausgelöst bzw. bestätigt hat */
    code: string | null;
};

type Rolle = {
    key: string;
    name: string;
    beschreibung: string | null;
    zugewiesen: boolean;
    aenderbar: boolean;
};

function datum(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString('de-CH', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '–';
}

/** Detail eines Kontos (#38): Angaben, Rollen, Sperren, zweiter Faktor, Verlauf (#417). */
export default function UserShow({
    benutzer: b,
    rollen,
    verlauf,
    ident_verknuepfung: ident = null,
    rechte_core: rechteCore = null,
    sicherheit = null,
}: {
    benutzer: Benutzer;
    rollen: Rolle[];
    verlauf: VerlaufEintrag[];
    ident_verknuepfung?: IdentStand | null;
    rechte_core?: CoreRights | null;
    sicherheit?: Sicherheit | null;
}) {
    const form = useForm<{ rollen: string[] }>({
        rollen: rollen.filter((r) => r.zugewiesen).map((r) => r.key),
    });
    const [sending, setSending] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;
    const umschalten = (key: string, an: boolean) =>
        form.setData(
            'rollen',
            an
                ? [...form.data.rollen, key]
                : form.data.rollen.filter((k) => k !== key),
        );
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/admin/benutzer/${b.id}/rollen`, { preserveScroll: true });
    };
    const aktion = async (pfad: string, frage: string) => {
        if (!(await confirmAction(frage))) {
            return;
        }
        setSending(true);
        router.post(
            `/admin/benutzer/${b.id}/${pfad}`,
            {},
            { preserveScroll: true, onFinish: () => setSending(false) },
        );
    };

    return (
        <>
            <Head title={b.name} />
            <p className="text-sm">
                <Link
                    href="/admin/benutzer"
                    className="text-link underline-offset-4 hover:underline"
                >
                    ← Benutzer
                </Link>
            </p>
            <div className="mt-2 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        {b.name}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {b.email} · angelegt {datum(b.angelegt)} · letzte
                        Anmeldung {b.letzte_anmeldung ?? '–'}
                    </p>
                    {b.community_name || b.funktion || b.einrichtung ? (
                        <p className="mt-1 text-sm">
                            {[
                                b.community_name
                                    ? `Community-Name «${b.community_name}»`
                                    : null,
                                b.funktion,
                                b.einrichtung,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    ) : null}
                    <p className="mt-2 flex flex-wrap gap-2 text-sm">
                        {b.geloescht_am ? (
                            <Badge variant="destructive">
                                gelöscht am {datum(b.geloescht_am)}, endgültig
                                am{' '}
                                {b.loeschen_am
                                    ? new Date(
                                          b.loeschen_am,
                                      ).toLocaleDateString('de-CH')
                                    : '–'}
                            </Badge>
                        ) : b.ruht_bis ? (
                            <Badge variant="secondary">
                                ruht, gelöscht am {datum(b.ruht_bis)}
                            </Badge>
                        ) : b.status === 'blocked' ? (
                            <>
                                {b.gesperrt_am || !b.ident_gesperrt_am ? (
                                    <Badge variant="secondary">
                                        gesperrt seit {datum(b.gesperrt_am)}
                                        {b.sperrgrund
                                            ? `, Grund: ${b.sperrgrund}`
                                            : null}
                                    </Badge>
                                ) : null}
                                {b.ident_gesperrt_am ? (
                                    <Badge variant="secondary">
                                        gesperrt durch EduKSX-Ident seit{' '}
                                        {datum(b.ident_gesperrt_am)}
                                    </Badge>
                                ) : null}
                            </>
                        ) : (
                            <Badge>aktiv</Badge>
                        )}
                        <Badge variant="outline">
                            {b.zweiter_faktor
                                ? 'zweiter Faktor eingerichtet'
                                : 'ohne zweiten Faktor'}
                        </Badge>
                    </p>
                </div>
                {b.selbst ? null : b.geloescht_am ? (
                    <div className="flex flex-wrap gap-2">
                        {b.darf_wiederherstellen ? (
                            <Button
                                variant="outline"
                                disabled={sending}
                                onClick={() =>
                                    aktion(
                                        'wiederherstellen',
                                        'Konto wiederherstellen? Es bleibt gesperrt, bis es entsperrt wird.',
                                    )
                                }
                            >
                                Wiederherstellen
                            </Button>
                        ) : null}
                        <Button variant="outline" asChild>
                            <a href={`/admin/benutzer/${b.id}/daten`}>
                                Daten exportieren
                            </a>
                        </Button>
                    </div>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {/* braucht das Konto eine zweite Person, steht der Link unter «Sperren und zweiter Faktor» */}
                        {b.status !== 'blocked' &&
                        !sicherheit?.zweite_person ? (
                            <Button
                                variant="outline"
                                disabled={sending}
                                onClick={() =>
                                    aktion(
                                        'passwort-link',
                                        'Link zum Zurücksetzen des Passworts an die E-Mail-Adresse des Kontos senden? Das bisherige Passwort bleibt gültig, bis ein neues gesetzt ist.',
                                    )
                                }
                            >
                                Passwort-Link senden
                            </Button>
                        ) : null}
                        <Button variant="outline" asChild>
                            <a href={`/admin/benutzer/${b.id}/daten`}>
                                Daten exportieren
                            </a>
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={sending}
                            onClick={() =>
                                aktion(
                                    'loeschen',
                                    'Konto löschen? Es wird sofort gesperrt und nach Ablauf der Frist endgültig gelöscht; bis dahin können Super-Admins es wiederherstellen. Danach werden auch die Angaben im Verlauf ersetzt.',
                                )
                            }
                        >
                            Konto löschen
                        </Button>
                    </div>
                )}
            </div>

            {errors.konto ? (
                <Alert variant="destructive" className="mt-6" announce>
                    {errors.konto}
                </Alert>
            ) : null}

            <AlleAngaben b={b} />
            {ident?.moeglich && (ident.verknuepft || ident.sperre) ? (
                <IdentVerwaltung id={b.id} ident={ident} />
            ) : null}

            {sicherheit && !b.selbst && !b.geloescht_am && !b.ruht_bis ? (
                <KontoSicherheit b={b} s={sicherheit} />
            ) : null}

            <h2 className="mt-8 text-lg font-semibold">Rollen</h2>
            <CoreRightsNotice rechte={rechteCore} />
            <p className="mt-1 text-sm text-muted-foreground">
                Ohne Rolle kann das Konto nur lesen (wie Gast). Grau: ausserhalb
                der eigenen Befugnis (Developer nur durch Developer oder den
                Serverbefehl).
            </p>
            <form onSubmit={submit} className="mt-3 grid max-w-2xl gap-3">
                {rollen.map((r) => (
                    <Checkbox
                        key={r.key}
                        className="rounded-md border border-border p-3"
                        label={
                            <span>
                                <span className="font-medium">{r.name}</span>
                                {r.beschreibung ? (
                                    <span className="block text-sm text-muted-foreground">
                                        {r.beschreibung}
                                    </span>
                                ) : null}
                            </span>
                        }
                        checked={form.data.rollen.includes(r.key)}
                        disabled={!r.aenderbar}
                        onCheckedChange={(v) => umschalten(r.key, v === true)}
                    />
                ))}
                <InputError message={errors.rollen} />
                <div>
                    <Button
                        type="submit"
                        disabled={form.processing || !form.isDirty}
                    >
                        Rollen speichern
                    </Button>
                </div>
            </form>

            <h2 className="mt-8 text-lg font-semibold">Effektive Rechte</h2>
            <p className="mt-2 flex flex-wrap gap-1">
                {b.rechte.map((r) => (
                    <Badge key={r} variant="outline">
                        {r}
                    </Badge>
                ))}
            </p>

            {/* Verlauf (#417): Änderungen an den Angaben und Aktionen, auch durch Admin und Org-Admin */}
            <HistoryPanel eintraege={verlauf} />
        </>
    );
}

/** Sperren, Entsperren und Zurücksetzen des zweiten Faktors (#894), bestätigt mit dem eigenen zweiten Faktor. */
function KontoSicherheit({ b, s }: { b: Benutzer; s: Sicherheit }) {
    const form = useForm({
        grund: '',
        mit_code: false,
        code: '',
        pruefweg: '',
    });
    const fehler = form.errors as Record<string, string | undefined>;
    const entsperrbar =
        b.status === 'blocked' && (b.gesperrt_am !== null || !b.ident_sperrt);
    const antrag = s.antrag;
    // Endet eine Verknüpfung mit EduKSX-Ident, genügt eine frühere Bestätigung nicht (VK14)
    const codeNoetig = !s.bei_ident && (!s.bestaetigt || s.war_ident);
    const senden = async (pfad: string, frage: string) => {
        if (await confirmAction(frage)) {
            form.post(`/admin/benutzer/${b.id}/${pfad}`, {
                preserveScroll: true,
                onSuccess: () => form.reset(),
                onError: () => form.setData('code', ''),
            });
        }
    };
    const FRAGE_FAKTOR =
        'Zweiten Faktor zurücksetzen? Nur nach überprüfter Identität (z. B. Handy verloren). Alle Sitzungen enden' +
        (s.loest_ident ? ', die Verknüpfung mit EduKSX-Ident auch.' : '.');

    return (
        <section className="mt-8 max-w-2xl">
            <h2 className="text-lg font-semibold">
                Sperren und zweiter Faktor
            </h2>
            {s.code ? (
                <Alert
                    variant="warning"
                    className="mt-3"
                    announce
                    title="Code für die Person"
                >
                    <p>
                        Geben Sie diesen Code der Person persönlich, nicht per
                        E-Mail. Sie braucht ihn auf der Seite hinter dem Link.
                        Er wird nur jetzt angezeigt.
                    </p>
                    <p
                        className="mt-2 font-mono text-base tracking-wider"
                        translate="no"
                    >
                        {s.code}
                    </p>
                </Alert>
            ) : null}
            {s.wartet_auf_person ? (
                <p className="mt-2 text-sm">
                    Der zweite Faktor ist zurückgesetzt. Bis die Person über den
                    Link in der E-Mail einen neuen eingerichtet hat, ist keine
                    Anmeldung möglich. Ist der Link abgelaufen, setzen Sie den
                    zweiten Faktor nochmals zurück.
                </p>
            ) : null}
            {s.bei_ident ? (
                <p className="mt-2 text-sm">
                    Ist Ihre letzte Bestätigung älter als 10 Minuten, bestätigen
                    Sie sich zuerst bei EduKSX-Ident. Danach wählen Sie die
                    Aktion nochmals.
                </p>
            ) : codeNoetig ? (
                <div className="mt-3 grid max-w-md gap-2">
                    <Label htmlFor="eigener_code">
                        Code Ihres eigenen zweiten Faktors
                    </Label>
                    <Input
                        id="eigener_code"
                        autoComplete="one-time-code"
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                        aria-invalid={fehler.code ? true : undefined}
                        aria-describedby={
                            fehler.code
                                ? 'eigener_code_fehler'
                                : 'eigener_code_hinweis'
                        }
                    />
                    <p
                        id="eigener_code_hinweis"
                        className="text-sm text-muted-foreground"
                    >
                        Nötig für jede Aktion in diesem Abschnitt.
                    </p>
                    <InputError
                        id="eigener_code_fehler"
                        message={fehler.code}
                    />
                </div>
            ) : null}

            {s.zweite_person ? (
                <div className="mt-3 grid max-w-md gap-2">
                    <Label htmlFor="pruefweg">
                        Wie haben Sie die Anfrage der Person geprüft?
                    </Label>
                    <select
                        id="pruefweg"
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        value={form.data.pruefweg}
                        onChange={(e) =>
                            form.setData('pruefweg', e.target.value)
                        }
                        aria-invalid={fehler.pruefweg ? true : undefined}
                        aria-describedby={
                            fehler.pruefweg
                                ? 'pruefweg_fehler'
                                : 'pruefweg_hinweis'
                        }
                    >
                        <option value="">Bitte wählen</option>
                        {s.pruefwege.map((p) => (
                            <option key={p.wert} value={p.wert}>
                                {p.text}
                            </option>
                        ))}
                    </select>
                    <p
                        id="pruefweg_hinweis"
                        className="text-sm text-muted-foreground"
                    >
                        Das Konto ist besonders geschützt. Nötig zum Entsperren,
                        für den Passwort-Link und für das Zurücksetzen des
                        zweiten Faktors; die Angabe steht im
                        Sicherheitsprotokoll.
                    </p>
                    <InputError
                        id="pruefweg_fehler"
                        message={fehler.pruefweg}
                    />
                </div>
            ) : null}

            <h3 className="mt-5 font-medium">Zugang</h3>
            {entsperrbar ? (
                <Button
                    className="mt-2"
                    variant="outline"
                    disabled={form.processing}
                    onClick={() =>
                        senden('entsperren', 'Konto wieder freigeben?')
                    }
                >
                    Entsperren
                </Button>
            ) : (
                <div className="mt-2 grid max-w-md gap-2">
                    <Label htmlFor="sperrgrund">Grund der Sperre</Label>
                    <select
                        id="sperrgrund"
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        value={form.data.grund}
                        onChange={(e) => form.setData('grund', e.target.value)}
                        aria-invalid={fehler.grund ? true : undefined}
                        aria-describedby={
                            fehler.grund ? 'sperrgrund_fehler' : undefined
                        }
                    >
                        <option value="">Bitte wählen</option>
                        {Object.entries(s.gruende).map(([k, text]) => (
                            <option key={k} value={k}>
                                {text}
                            </option>
                        ))}
                    </select>
                    <InputError id="sperrgrund_fehler" message={fehler.grund} />
                    <div>
                        <Button
                            variant="outline"
                            disabled={form.processing || !form.data.grund}
                            onClick={() =>
                                senden(
                                    'sperren',
                                    'Konto sperren? Laufende Sitzungen werden sofort beendet.',
                                )
                            }
                        >
                            Sperren
                        </Button>
                    </div>
                </div>
            )}

            {s.zweite_person && b.status !== 'blocked' ? (
                <>
                    <h3 className="mt-5 font-medium">Passwort</h3>
                    <Button
                        className="mt-2"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() =>
                            senden(
                                'passwort-link',
                                'Link zum Zurücksetzen des Passworts an die E-Mail-Adresse des Kontos senden? Das bisherige Passwort bleibt gültig, bis ein neues gesetzt ist.',
                            )
                        }
                    >
                        Passwort-Link senden
                    </Button>
                </>
            ) : null}

            {b.zweiter_faktor || s.wartet_auf_person || antrag ? (
                <>
                    <h3 className="mt-5 font-medium">
                        Zweiten Faktor zurücksetzen
                    </h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Die Person erhält einen Link per E-Mail und richtet den
                        neuen Faktor selbst ein.
                        {s.war_ident
                            ? ` ${
                                  s.loest_ident
                                      ? 'Das löst auch die Verknüpfung mit EduKSX-Ident.'
                                      : 'Die Verknüpfung mit EduKSX-Ident ist schon gelöst; eine bereits erteilte Freigabe gilt danach nicht mehr.'
                              } Eine neue Verknüpfung gibt eine andere Person der Benutzerverwaltung frei als jene, die das Zurücksetzen bestätigt.`
                            : null}
                        {s.zweite_person && !antrag
                            ? ' Bei erhöhten Rechten (auch bis 7 Tage nach deren Ende) und bei Konten mit EduKSX-Ident muss eine zweite Person der Benutzerverwaltung bestätigen. Sie erhält danach einen Code, den sie der Person persönlich gibt.'
                            : null}
                    </p>
                    {antrag ? (
                        <p className="mt-2 text-sm">
                            {antrag.eigener
                                ? 'Sie haben das Zurücksetzen beantragt'
                                : 'Eine andere Person hat das Zurücksetzen beantragt'}{' '}
                            ({datum(antrag.am)}). Der Antrag verfällt am{' '}
                            {datum(antrag.bis)}.
                            {antrag.eigener
                                ? ' Bestätigen muss ihn eine zweite Person.'
                                : ' Bestätigen Sie nur, wenn Sie die Identität selbst überprüft haben. Danach erscheint ein Code, den Sie der Person persönlich geben.'}
                        </p>
                    ) : null}
                    {antrag || s.zweite_person ? null : (
                        <Checkbox
                            className="mt-3"
                            label="Die Person kennt ihr Passwort nicht oder hat es eben zurückgesetzt: Code anzeigen, den ich ihr persönlich gebe"
                            checked={form.data.mit_code}
                            onCheckedChange={(v) =>
                                form.setData('mit_code', v === true)
                            }
                        />
                    )}
                    <div className="mt-3 flex flex-wrap gap-2">
                        {antrag ? (
                            <>
                                {antrag.eigener ? null : (
                                    <Button
                                        variant="outline"
                                        disabled={form.processing}
                                        onClick={() =>
                                            senden(
                                                `zwei-faktor/${antrag.id}/bestaetigen`,
                                                FRAGE_FAKTOR,
                                            )
                                        }
                                    >
                                        Zurücksetzen bestätigen
                                    </Button>
                                )}
                                <Button
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() =>
                                        senden(
                                            `zwei-faktor/${antrag.id}/ablehnen`,
                                            antrag.eigener
                                                ? 'Antrag zurückziehen?'
                                                : 'Antrag ablehnen? Der zweite Faktor bleibt, wie er ist.',
                                        )
                                    }
                                >
                                    {antrag.eigener
                                        ? 'Antrag zurückziehen'
                                        : 'Antrag ablehnen'}
                                </Button>
                            </>
                        ) : (
                            <Button
                                variant="outline"
                                disabled={form.processing}
                                onClick={() =>
                                    senden('zwei-faktor', FRAGE_FAKTOR)
                                }
                            >
                                {s.zweite_person
                                    ? 'Zurücksetzen beantragen'
                                    : 'Zweiten Faktor zurücksetzen'}
                            </Button>
                        )}
                    </div>
                </>
            ) : null}
        </section>
    );
}

/** Verknüpfung mit EduKSX-Ident lösen oder eine neue freigeben, bestätigt mit dem eigenen zweiten Faktor. */
function IdentVerwaltung({ id, ident }: { id: string; ident: IdentStand }) {
    const form = useForm({ code: '', ziel_email: '' });
    const [anderes, setAnderes] = useState(false);
    const frei = ident.sperre?.freigegeben_bis ?? null;
    const senden = async (e: FormEvent) => {
        e.preventDefault();
        if (
            await confirmAction(
                ident.verknuepft
                    ? 'Verknüpfung mit EduKSX-Ident lösen? Sitzungen darüber enden sofort. Eine neue Verknüpfung braucht danach Ihre Freigabe.'
                    : anderes
                      ? 'Verknüpfung für das andere Konto freigeben? Nur wenn die gelöste Verknüpfung irrtümlich bei diesem Konto war. Eine zweite Person muss zustimmen.'
                      : 'Neue Verknüpfung mit EduKSX-Ident für 7 Tage freigeben? Nur nach überprüfter Identität der Person.',
            )
        ) {
            form.post(
                `/admin/benutzer/${id}/ident/${ident.verknuepft ? 'loesen' : 'freigeben'}`,
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        setAnderes(false);
                    },
                    onFinish: () => form.setData('code', ''),
                },
            );
        }
    };

    return (
        <>
            <h2 className="mt-8 text-lg font-semibold">EduKSX-Ident</h2>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                {ident.verknuepft
                    ? 'Das Konto ist mit EduKSX-Ident verknüpft. Lösen, wenn die Person es nicht selbst kann oder die falsche Person verknüpft ist. Sie erhält eine Mail.'
                    : ident.sperre?.entschieden
                      ? 'Über die Anfrage ist entschieden. Der Entscheid wirkt, sobald sich die Person mit EduKSX-Ident anmeldet. Eine neue Freigabe hebt ihn auf.'
                      : frei
                        ? `Eine neue Verknüpfung ist freigegeben bis ${datum(frei)}${ident.sperre?.anderes_konto ? ', aber nur für ein anderes Konto' : ''}.`
                        : 'Die Verknüpfung wurde gelöst. Eine neue ist erst nach der Freigabe möglich. Die Person erhält eine Mail.'}
            </p>
            <form onSubmit={senden} className="mt-3 grid max-w-sm gap-3">
                {ident.verknuepft || ident.organisation ? null : (
                    <p className="text-sm text-muted-foreground">
                        War die Verknüpfung irrtümlich bei diesem Konto? Für ein
                        anderes freigeben kann nur, wer über EduKSX-Ident für
                        dessen Organisation angemeldet ist.
                    </p>
                )}
                {ident.verknuepft || !ident.organisation ? null : (
                    <div className="grid gap-2">
                        <Checkbox
                            label={
                                <>
                                    Die Verknüpfung gehörte zu einem anderen
                                    Konto der Organisation «{ident.organisation}
                                    »
                                </>
                            }
                            checked={anderes}
                            onCheckedChange={(v) => {
                                setAnderes(v === true);
                                form.setData('ziel_email', '');
                            }}
                        />
                        {anderes ? (
                            <>
                                <Label htmlFor="ident_ziel">
                                    E-Mail-Adresse des richtigen Kontos
                                </Label>
                                <Input
                                    id="ident_ziel"
                                    type="email"
                                    maxLength={190}
                                    autoComplete="off"
                                    value={form.data.ziel_email}
                                    onChange={(e) =>
                                        form.setData(
                                            'ziel_email',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={
                                        form.errors.ziel_email
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        form.errors.ziel_email
                                            ? 'ident_ziel_fehler'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="ident_ziel_fehler"
                                    message={form.errors.ziel_email}
                                />
                            </>
                        ) : null}
                    </div>
                )}
                {ident.bei_ident ? (
                    <div className="grid gap-2">
                        <p className="text-sm">
                            Ist Ihre letzte Bestätigung älter als 10 Minuten,
                            bestätigen Sie sich zuerst bei EduKSX-Ident. Danach
                            wählen Sie die Aktion nochmals.
                        </p>
                        <InputError message={form.errors.code} />
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <Label htmlFor="ident_code">
                            Code Ihres eigenen zweiten Faktors
                        </Label>
                        <Input
                            id="ident_code"
                            autoComplete="one-time-code"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                            required
                            aria-invalid={form.errors.code ? true : undefined}
                            aria-describedby={
                                form.errors.code
                                    ? 'ident_code_fehler'
                                    : undefined
                            }
                        />
                        <InputError
                            id="ident_code_fehler"
                            message={form.errors.code}
                        />
                    </div>
                )}
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        {ident.verknuepft
                            ? 'Verknüpfung lösen'
                            : anderes
                              ? 'Für das andere Konto freigeben'
                              : 'Neue Verknüpfung freigeben'}
                    </Button>
                </div>
            </form>
            {frei &&
            (ident.entscheid === null || ident.entscheid === 'moeglich') ? (
                <IdentAnfrageForm id={id} ident={ident} />
            ) : frei ? (
                <p
                    role="status"
                    className="mt-6 max-w-2xl text-sm text-muted-foreground"
                >
                    {ident.entscheid === 'beteiligt'
                        ? 'Über einen Code der Person entscheidet eine andere Person der Benutzerverwaltung: Sie waren am Lösen oder an der Freigabe beteiligt.'
                        : 'Über einen Code der Person kann hier niemand entscheiden: Es ist nicht festgehalten, wer am Lösen beteiligt war. Die Person setzt über «Passwort vergessen» ein Passwort und bestätigt das Konto selbst.'}
                </p>
            ) : null}
        </>
    );
}

type Entscheid = 'bestaetigen' | 'neu' | 'zustimmen';

/** Was die zweite Person vor ihrem Entscheid ausserhalb des Glossary geprüft haben muss */
const GEPRUEFT: Record<Entscheid, string> = {
    bestaetigen:
        'Ich habe die Identität der Person geprüft. Dieses Konto gehört ihr, und sie kann sich nicht mehr selbst anmelden.',
    neu: 'Ich habe die Identität der Person geprüft. Dieses Konto gehört ihr und niemand anderem. Es darf gesperrt und gelöscht werden.',
    zustimmen:
        'Ich habe die Identität der Person geprüft. Das andere Konto gehört ihr.',
};

const KNOPF: Record<Entscheid, string> = {
    bestaetigen: 'Konto bestätigen',
    neu: 'Neues Konto erlauben',
    zustimmen: 'Dem anderen Konto zustimmen',
};

/** Code einer Person, die ihr Konto nicht selbst bestätigen kann (#836): prüfen, dann entscheiden. */
function IdentAnfrageForm({ id, ident }: { id: string; ident: IdentStand }) {
    const gefunden = ident.anfrage;
    const form = useForm({
        anfrage: '',
        code: '',
        ziel: '',
        geprueft: false,
        andere: false,
    });
    const [wahl, setWahl] = useState<Entscheid | null>(null);
    const moeglich: Entscheid[] = !gefunden
        ? []
        : gefunden.ziel
          ? gefunden.zustimmbar
              ? ['zustimmen']
              : []
          : [
                ...(gefunden.passwort || gefunden.microsoft || !gefunden.nutzbar
                    ? []
                    : (['bestaetigen'] as const)),
                ...(gefunden.bisherige && gefunden.ersetzbar
                    ? (['neu'] as const)
                    : []),
            ];
    const gewaehlt = moeglich.length === 1 ? moeglich[0] : wahl;
    const mitCode = !ident.bei_ident && !ident.bestaetigt;
    // Wahl und Angaben gelten nur für den eben geprüften Code
    const neuBeginnen = (anfrage: string) => {
        setWahl(null);
        form.setData((d) => ({
            ...d,
            anfrage,
            geprueft: false,
            andere: false,
        }));
    };
    const senden = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, ziel: gefunden?.ziel?.id ?? '' }));
        form.post(
            `/admin/benutzer/${id}/ident-anfrage/${gefunden ? gewaehlt : 'pruefen'}`,
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    if (!gefunden) {
                        neuBeginnen(form.data.anfrage);
                    }
                },
                onSuccess: () => {
                    if (gefunden) {
                        neuBeginnen('');
                    }
                },
                onError: () => neuBeginnen(form.data.anfrage),
                onFinish: () => form.setData('code', ''),
            },
        );
    };

    return (
        <section aria-labelledby="ident_anfrage_titel">
            <h3
                id="ident_anfrage_titel"
                className="mt-6 text-base font-semibold"
            >
                Code der Person prüfen
            </h3>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                Kann die Person das Konto nicht selbst bestätigen, fordert sie
                bei der Anmeldung mit EduKSX-Ident einen Code an und nennt ihn
                Ihnen. Entscheiden muss eine andere Person als jene, die gelöst
                oder freigegeben hat.
            </p>
            <form onSubmit={senden} className="mt-3 grid max-w-xl gap-3">
                <div className="grid max-w-sm gap-2">
                    <Label htmlFor="ident_anfrage">Code der Person</Label>
                    <Input
                        id="ident_anfrage"
                        autoComplete="off"
                        maxLength={20}
                        value={form.data.anfrage}
                        onChange={(e) => neuBeginnen(e.target.value)}
                        readOnly={gefunden !== null}
                        required
                        aria-invalid={form.errors.anfrage ? true : undefined}
                        aria-describedby={
                            form.errors.anfrage
                                ? 'ident_anfrage_fehler'
                                : undefined
                        }
                    />
                    <InputError
                        id="ident_anfrage_fehler"
                        message={form.errors.anfrage}
                    />
                </div>
                <div role="status" className="text-sm">
                    {gefunden ? (
                        <p>
                            {gefunden.bisherige
                                ? 'Der Code stammt von derselben Anmeldung bei EduKSX-Ident, die von diesem Konto gelöst wurde.'
                                : 'Achtung: Der Code stammt von einer anderen Anmeldung bei EduKSX-Ident als der gelösten. Prüfen Sie die Identität der Person besonders sorgfältig.'}{' '}
                            Er gilt bis {datum(gefunden.gueltig_bis)}.
                        </p>
                    ) : null}
                </div>
                {gefunden ? (
                    <div className="grid gap-3">
                        {gefunden.nutzbar ? null : (
                            <p className="text-sm">
                                Dieses Konto ist gesperrt oder ruht. Bestätigen
                                lässt es sich erst, wenn es sich wieder anmelden
                                kann.
                            </p>
                        )}
                        {gefunden.bisherige &&
                        !gefunden.ersetzbar &&
                        !gefunden.ziel ? (
                            <p className="text-sm">
                                Ein neues Konto ist hier nicht möglich, etwa
                                weil dieses gesperrt ist, seit dem Lösen benutzt
                                wurde, für die Verwaltung unentbehrlich ist oder
                                der Mailversand fehlt.
                            </p>
                        ) : null}
                        {gefunden.ziel ? (
                            <p className="text-sm">
                                Freigegeben ist das andere Konto:{' '}
                                <strong>{gefunden.ziel.name}</strong> (
                                {gefunden.ziel.email}).
                                {gefunden.zustimmbar
                                    ? null
                                    : ' Zustimmen kann nur, wer über EduKSX-Ident für dessen Organisation angemeldet ist; das Konto muss dort weiterhin Mitglied sein.'}
                            </p>
                        ) : null}
                        {gefunden.passwort && !gefunden.ziel ? (
                            <p className="text-sm">
                                Dieses Konto hat ein eigenes Passwort. Die
                                Person kann es selbst bestätigen und das
                                Passwort über «Passwort vergessen» neu setzen.
                            </p>
                        ) : null}
                        {gefunden.microsoft && !gefunden.ziel ? (
                            <p className="text-sm">
                                Dieses Konto ist mit Microsoft verknüpft. Die
                                Person setzt über «Passwort vergessen» ein
                                eigenes Passwort und bestätigt das Konto damit
                                selbst; die Anmeldung mit Microsoft allein
                                genügt nicht.
                                {gefunden.bisherige && gefunden.ersetzbar
                                    ? ' Kann sie das nicht, bleibt nur ein neues Konto.'
                                    : null}
                            </p>
                        ) : null}
                        {moeglich.length > 1 ? (
                            <fieldset className="grid gap-2 text-sm">
                                <legend className="mb-1 font-medium">
                                    Entscheid
                                </legend>
                                {moeglich.map((m) => (
                                    <label
                                        key={m}
                                        className="flex items-start gap-2"
                                    >
                                        <input
                                            type="radio"
                                            name="ident_entscheid"
                                            className="mt-1"
                                            checked={wahl === m}
                                            onChange={() => {
                                                setWahl(m);
                                                form.setData('geprueft', false);
                                            }}
                                        />
                                        {KNOPF[m]}
                                    </label>
                                ))}
                            </fieldset>
                        ) : null}
                        {gewaehlt === 'neu' ? (
                            <p className="text-sm">
                                Mit der nächsten Anmeldung der Person entsteht
                                ein neues Konto. Dieses hier wird gesperrt,
                                verliert seine E-Mail-Adresse, lässt sich nicht
                                wiederherstellen und wird nach der Löschfrist
                                gelöscht. Rollen und Beiträge gehen nicht über.
                            </p>
                        ) : null}
                        {gewaehlt ? (
                            <Checkbox
                                label={GEPRUEFT[gewaehlt]}
                                checked={form.data.geprueft}
                                onCheckedChange={(v) =>
                                    form.setData('geprueft', v === true)
                                }
                                required
                            />
                        ) : null}
                        {gewaehlt === 'bestaetigen' && !gefunden.bisherige ? (
                            <Checkbox
                                label={
                                    <>
                                        Ich weiss, dass der Code von einer
                                        anderen Anmeldung stammt, und habe den
                                        Grund geklärt.
                                    </>
                                }
                                checked={form.data.andere}
                                onCheckedChange={(v) =>
                                    form.setData('andere', v === true)
                                }
                                required
                            />
                        ) : null}
                        <InputError
                            message={form.errors.geprueft ?? form.errors.ziel}
                        />
                    </div>
                ) : null}
                {mitCode ? (
                    <div className="grid max-w-sm gap-2">
                        <Label htmlFor="ident_anfrage_faktor">
                            Code Ihres eigenen zweiten Faktors
                        </Label>
                        <Input
                            id="ident_anfrage_faktor"
                            autoComplete="one-time-code"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                            required
                            aria-invalid={form.errors.code ? true : undefined}
                            aria-describedby={
                                form.errors.code
                                    ? 'ident_anfrage_faktor_fehler'
                                    : undefined
                            }
                        />
                        <InputError
                            id="ident_anfrage_faktor_fehler"
                            message={form.errors.code}
                        />
                    </div>
                ) : null}
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={
                            form.processing || (gefunden !== null && !gewaehlt)
                        }
                    >
                        {gefunden
                            ? gewaehlt
                                ? KNOPF[gewaehlt]
                                : 'Entscheiden'
                            : 'Code prüfen'}
                    </Button>
                    {gefunden ? (
                        <Button
                            type="button"
                            variant="ghost"
                            className="ml-2"
                            onClick={() =>
                                router.reload({
                                    only: ['ident_verknuepfung'],
                                    onSuccess: () => neuBeginnen(''),
                                })
                            }
                        >
                            Anderen Code prüfen
                        </Button>
                    ) : null}
                </div>
            </form>
        </section>
    );
}

/** Alle Angaben des Kontos lesend (#414); Geheimnisse (Passwort, zweiter Faktor, Tokens) erscheinen nie. */
function AlleAngaben({ b }: { b: Benutzer }) {
    const a = b.angaben;
    const zeilen: [string, ReactNode][] = [
        ['Vorname', a.vorname],
        ['Nachname', a.nachname],
        ['E-Mail', b.email],
        ['Community-Name', b.community_name ?? '–'],
        ['Funktion', b.funktion ?? '–'],
        ['Art der Einrichtung', a.art_einrichtung ?? '–'],
        [
            'Schule / Gemeinde / Organisation / Behörde',
            a.einrichtung_name ?? '–',
        ],
        ['Einheitsgemeinde', a.einheitsgemeinde ? 'ja' : 'nein'],
        [
            'Organisation',
            a.organisation ? (
                <>
                    <Link
                        href={`/admin/organisationen/${a.organisation.id}`}
                        className="text-link underline-offset-4 hover:underline"
                    >
                        {a.organisation.name}
                    </Link>{' '}
                    <span className="text-muted-foreground">
                        ({a.organisation.rolle})
                    </span>
                </>
            ) : (
                '–'
            ),
        ],
        ['Passwort', a.passwort_gesetzt ? 'gesetzt' : 'nur Anmeldedienst'],
        [
            'Zweiter Faktor',
            b.zweiter_faktor
                ? `eingerichtet seit ${datum(a.zweiter_faktor_seit)}`
                : 'nicht eingerichtet',
        ],
        [
            'Anmeldedienste',
            a.anmeldedienste.length === 0
                ? '–'
                : a.anmeldedienste
                      .map(
                          (d) =>
                              `${d.anbieter} (seit ${d.seit ?? '–'}, zuletzt ${d.zuletzt ?? '–'})`,
                      )
                      .join(', '),
        ],
        ['Angelegt', datum(b.angelegt)],
        ['Letzte Anmeldung', b.letzte_anmeldung ?? '–'],
        [
            'Datenschutzerklärung',
            a.datenschutz_am
                ? `Version ${a.datenschutz_version ?? '–'} zur Kenntnis genommen am ${datum(a.datenschutz_am)}`
                : 'noch nicht zur Kenntnis genommen',
        ],
        [
            'News',
            a.news_am
                ? `${a.news ? 'ja' : 'nein'} (beantwortet ${datum(a.news_am)})`
                : 'noch nicht gefragt',
        ],
        [
            'Hinweis wegen Inaktivität',
            a.hinweis_inaktiv_am ? datum(a.hinweis_inaktiv_am) : '–',
        ],
    ];

    return (
        <section className="mt-8">
            <h2 className="text-lg font-semibold">Angaben</h2>
            <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[18rem_1fr]">
                {zeilen.map(([k, v]) => (
                    <div key={k} className="contents">
                        <dt className="text-muted-foreground">{k}</dt>
                        <dd>{v}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
