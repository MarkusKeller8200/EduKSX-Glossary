export type AppVersion = {
    version: string;
    build: string | null;
    build_date: string | null;
    prototype: boolean;
    dev: {
        commits: number;
        base: string;
        planned: string;
        label: string;
    } | null;
    /** Stufe des Builds (#649): nur «stabil» ohne Stempel */
    stufe: 'dev' | 'beta' | 'rc' | 'stabil';
    /** Angezeigte Version, z. B. «0.22.0-dev.57» */
    label: string;
    /** Kurzer Commit des Builds */
    commit: string | null;
};

export type AuthUser = {
    id: string;
    name: string;
    email: string;
};

/** Daten, die jede Seite erhält (HandleInertiaRequests::share). */
export type SharedData = {
    name: string;
    auth: {
        user: AuthUser | null;
        /** zufällige Kennung der Sitzung, für `lib/verlauf.ts` (#973) */
        sitzung: string | null;
        /** Rechte des Kontos (#36); nur für die Anzeige */
        can: Record<string, true>;
        /** Bezeichnung der höchsten Rolle, «Gast» ohne Anmeldung */
        rolle: string;
        /** einmal nach der Anmeldung nach News fragen (#169) */
        newsFrage: boolean;
    };
    /** einmaliger Hinweis «Als Moderator/in bewerben» (#460); null = nicht zeigen */
    /** Organisation, für die eine Sitzung über EduKSX-Ident gilt */
    identOrganisation: string | null;
    identHinweis: 'linked' | 'renew' | 'provider' | null;
    moderatorHinweis: { fehlt: string[] } | null;
    /** Banner zur Ankündigung einer Wartung (#907); `bis` = Ende als ISO-Zeit */
    ankuendigung: { text: string; bis: string } | null;
    appVersion: AppVersion;
    /** Freigabe des Entwicklermodus (#884); auf prod immer false */
    entwicklermodus: boolean;
    /** Kapitel der Anleitung zur aktuellen Seite (#671); null = Anfang der Anleitung */
    hilfeKapitel: string | null;
    links: {
        githubRepo: string | null;
        pages: string | null;
        sponsor: string | null;
        quellcode: string;
    };
    flash: { status: string | null };
    /** Farbe (Name der Palette) je Label der Kategorien und Herkunft (#77) */
    farben: {
        kategorien: Record<string, string>;
        herkunft: Record<string, string>;
    };
    /** Bezeichnung, Beschreibung und Link je Label (#258) */
    labelInfo: Record<
        'kategorien' | 'herkunft',
        Record<string, { name: string; beschreibung: string; url: string }>
    >;
};

export type Release = {
    version: string;
    date: string | null;
    sections: { title: string; items: string[] }[];
};
