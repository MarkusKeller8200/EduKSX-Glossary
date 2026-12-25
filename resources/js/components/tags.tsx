import { usePage } from '@inertiajs/react';
import { Dialog } from '@eduksx/ui';
import { ExternalLink } from '@eduksx/ui/lucide';
import { useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { ColorBadge } from '@/components/ui/badge';
import {
    isColorName,
    palette,
    stateClasses,
    statusClasses,
    TERM_STATUS,
    termStatusClasses,
    termStatusValue,
} from '@/lib/colors';
import { cn } from '@/lib/utils';

/**
 * Farbige Labels nach dem Farbkonzept des Intranets (#77, #91, #92; vgl. `option-badge.tsx` in sek-intranet).
 * Kategorien und Herkunft in der gewählten Farbe (ohne Farbe: slate), Status und Veröffentlichung mit festen Farben.
 */
export function ListBadge({
    list,
    label,
    className,
    info = false,
}: {
    list: 'kategorien' | 'herkunft';
    label: string;
    className?: string;
    /** Antippen zeigt Bezeichnung, Beschreibung und Link (#258), falls vorhanden */
    info?: boolean;
}) {
    const { farben, labelInfo } = usePage().props;
    const color = farben[list][label];
    const badge = (
        <ColorBadge
            className={cn(
                palette[isColorName(color) ? color : 'slate'].badge,
                className,
            )}
        >
            {label}
        </ColorBadge>
    );
    const details = info ? labelInfo?.[list]?.[label] : undefined;
    if (!details) {
        return badge;
    }

    return (
        <LabelErklaerung
            label={label}
            art={list === 'kategorien' ? 'Kategorie' : 'Herkunft'}
            badge={badge}
            details={details}
        />
    );
}

/** Label als Knopf, der die Erklärung in einem Dialog zeigt. */
function LabelErklaerung({
    label,
    art,
    badge,
    details,
}: {
    label: string;
    art: string;
    badge: ReactNode;
    details: { name: string; beschreibung: string; url: string };
}) {
    const [offen, setOffen] = useState(false);
    // Eine Liste zeigt viele Labels: Der Dialog entsteht erst beim ersten Öffnen und bleibt danach, damit er den Fokus
    // an das Label zurückgeben kann. Er hängt am Ende der Seite, nicht im Label (sonst erbt er dessen Schrift).
    const [gebraucht, setGebraucht] = useState(false);

    return (
        <>
            {/* inline-flex: sonst sitzt das Label auf der Schriftlinie und damit tiefer als seine Nachbarn. Das Label ist 22 px
                hoch, `after` macht die Klickfläche oben und unten je 1 px grösser (24 px). */}
            <button
                type="button"
                className="relative inline-flex cursor-help rounded-md after:absolute after:inset-x-0 after:-inset-y-px focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                aria-label={`${label}: Erklärung anzeigen`}
                aria-haspopup="dialog"
                onClick={() => {
                    setGebraucht(true);
                    setOffen(true);
                }}
            >
                {badge}
            </button>
            {gebraucht
                ? createPortal(
                      <Dialog
                          open={offen}
                          onOpenChange={setOffen}
                          size="sm"
                          title={
                              <span className="flex flex-wrap items-center gap-2">
                                  {badge}
                                  {details.name ? (
                                      <span>{details.name}</span>
                                  ) : null}
                              </span>
                          }
                          description={art}
                      >
                          {/* Fokus auf den Inhalt: Der Hinweis von «Schliessen» deckt ihn sonst sofort zu */}
                          <div
                              data-autofocus=""
                              tabIndex={-1}
                              className="grid gap-4 outline-none"
                          >
                              {details.beschreibung ? (
                                  <p className="text-sm whitespace-pre-line">
                                      {details.beschreibung}
                                  </p>
                              ) : null}
                              {details.url ? (
                                  <a
                                      href={details.url}
                                      target="_blank"
                                      rel="noopener noreferrer"
                                      className="inline-flex min-w-0 items-center gap-1 text-sm text-link underline-offset-4 hover:underline"
                                  >
                                      <span className="truncate">
                                          {details.url}
                                      </span>
                                      <ExternalLink
                                          className="size-3.5 shrink-0"
                                          aria-hidden
                                      />
                                  </a>
                              ) : null}
                          </div>
                      </Dialog>,
                      document.body,
                  )
                : null}
        </>
    );
}

/** Mehrere Labels einer Liste, immer untereinander (#105). */
export function ListBadges({
    list,
    labels,
    info = false,
}: {
    list: 'kategorien' | 'herkunft';
    labels: string[];
    info?: boolean;
}) {
    if (labels.length === 0) {
        return null;
    }

    return (
        <span className="inline-flex flex-col items-start gap-1">
            {labels.map((l) => (
                <ListBadge key={l} list={list} label={l} info={info} />
            ))}
        </span>
    );
}

/** Status des Begriffs: aktuell, historisch, zu prüfen (#91). */
export function StatusBadge({
    status,
    className,
}: {
    status: string;
    className?: string;
}) {
    return (
        <ColorBadge className={cn(termStatusClasses(status), className)}>
            {TERM_STATUS[termStatusValue(status)] ?? status}
        </ColorBadge>
    );
}

/**
 * Veröffentlichung als «V<Revision>» (#92). Ohne Veröffentlichung «Entwurf»; mit späteren Änderungen zusätzlich
 * «Entwurf V<Revision>».
 */
export function RevisionBadges({
    published,
    revision,
    draft,
}: {
    published: number | null;
    revision: number;
    /** inhaltliche Abweichung vom öffentlichen Stand (DEC-022); ohne Angabe: andere Revisionsnummer */
    draft?: boolean;
}) {
    const entwurf = draft ?? (published === null || published !== revision);

    return (
        <span className="inline-flex flex-wrap gap-1">
            {published !== null ? (
                <ColorBadge
                    className={stateClasses.published}
                    title={`Veröffentlicht: Revision ${published}`}
                >
                    V{published}
                </ColorBadge>
            ) : null}
            {entwurf ? (
                <ColorBadge
                    className={stateClasses.draft}
                    title={`Entwurf: Revision ${revision}, nicht veröffentlicht`}
                >
                    Entwurf V{revision}
                </ColorBadge>
            ) : null}
        </span>
    );
}

/** Zustand in der Redaktion: inaktiv, zusammengeführt (#91). */
export function StateBadge({
    state,
    children,
}: {
    state: 'inactive' | 'merged';
    children: string;
}) {
    return <ColorBadge className={stateClasses[state]}>{children}</ColorBadge>;
}

/** Version eines Begriffs als kurzer Tag «V1» (#425): Nummer der veröffentlichten Revision. */
export function VersionTag({ version }: { version: number | undefined }) {
    if (!version) {
        return null;
    }

    return (
        <span
            className="inline-flex shrink-0 items-center rounded border border-border px-1.5 py-0.5 font-mono text-xs leading-none text-muted-foreground"
            title={`Version ${version} (veröffentlichte Revision)`}
        >
            V{version}
        </span>
    );
}

/**
 * Recherche eines Begriffs (#479): «KI-unterstützt recherchiert» (neutral, mit Hinweis) bzw. «Von Mensch geprüft»
 * (grün, mit Datum). Ohne Angabe nichts.
 */
export function ResearchBadge({
    basis,
    reviewedOn,
    compact = false,
}: {
    basis: string | null | undefined;
    reviewedOn?: string | null;
    /** Liste, Tabelle, Kacheln: nur «KI»; geprüfte Begriffe ohne Label (Entscheid 21.11.2026) */
    compact?: boolean;
}) {
    if (basis === 'ai_assisted') {
        const hinweis =
            'Mit KI-Unterstützung recherchiert und noch nicht von einem Menschen geprüft';
        return compact ? (
            // gleiche Grösse wie der Tag «V1» und links daneben (Wunsch 21.11.2026)
            <span
                className="inline-flex shrink-0 items-center rounded border border-border px-1.5 py-0.5 font-mono text-xs leading-none text-muted-foreground"
                title={hinweis}
                aria-label={hinweis}
            >
                KI
            </span>
        ) : (
            <ColorBadge className={palette.slate.badge} title={hinweis}>
                KI-unterstützt recherchiert
            </ColorBadge>
        );
    }
    if (compact) {
        return null;
    }
    if (basis === 'human_reviewed') {
        const datum = reviewedOn
            ? new Date(reviewedOn).toLocaleDateString('de-CH')
            : null;
        return (
            <ColorBadge
                className={statusClasses.success}
                title={
                    datum
                        ? `Von einem Menschen geprüft am ${datum}`
                        : 'Von einem Menschen geprüft'
                }
            >
                Von Mensch geprüft{datum ? ` · ${datum}` : ''}
            </ColorBadge>
        );
    }

    return null;
}
