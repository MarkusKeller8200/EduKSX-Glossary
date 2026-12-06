/**
 * Hintergrund der Browser-Erweiterung (#153, DEC-026): lädt den öffentlichen Index (einmal täglich, ETag) und
 * registriert das Inhaltsscript für die freigegebenen Websites. Es werden keine Seiteninhalte oder besuchten
 * Adressen übertragen oder gespeichert.
 */
import { indexState, loadIndex } from '../../packages/highlighter/src/loader';
import type { IndexStore } from '../../packages/highlighter/src/loader';
import { recognizable } from '../../packages/highlighter/src/matcher';
import { sendReport } from '../../packages/highlighter/src/report';
import type { ReportPayload } from '../../packages/highlighter/src/report';
import type { IndexInfo } from './index-info';
import { getSettings, originOf, saveSettings } from './settings';

const SCRIPT_ID = 'gls-content';

async function indexInfo(): Promise<IndexInfo> {
    const settings = await getSettings();
    const state = await indexState(settings.origin, store);
    if (state === null) {
        return { ok: false };
    }

    return {
        ok: true,
        recognized: recognizable(state.terms, { names: settings.names }),
        total: state.terms.length,
        at: state.at,
    };
}

const store: IndexStore = {
    async get(key) {
        const value = (await chrome.storage.local.get(key)) as Record<
            string,
            string | undefined
        >;

        return value[key] ?? null;
    },
    async set(key, value) {
        await chrome.storage.local.set({ [key]: value });
    },
};

/** Inhaltsscript für alle freigegebenen Websites (immer aktiv) registrieren. */
async function syncSites(): Promise<void> {
    const { sites } = await getSettings();
    const registered = await chrome.scripting.getRegisteredContentScripts({
        ids: [SCRIPT_ID],
    });
    if (registered.length > 0) {
        await chrome.scripting.unregisterContentScripts({ ids: [SCRIPT_ID] });
    }
    const allowed: string[] = [];
    for (const site of sites) {
        if (await chrome.permissions.contains({ origins: [`${site}/*`] })) {
            allowed.push(`${site}/*`);
        }
    }
    if (allowed.length > 0) {
        await chrome.scripting.registerContentScripts([
            {
                id: SCRIPT_ID,
                matches: allowed,
                js: ['content.js'],
                runAt: 'document_idle',
                persistAcrossSessions: true,
            },
        ]);
    }
}

/** Erteilte bzw. entzogene Berechtigungen für Websites = «immer aktiv» (auch wenn das Menü dabei schliesst). */
async function updateSites(
    origins: string[] | undefined,
    add: boolean,
): Promise<void> {
    const changed = (origins ?? [])
        .map((o) => originOf(o.replace(/\/\*$/, '')))
        .filter((o): o is string => o !== null);
    if (changed.length === 0) {
        return;
    }
    const { sites } = await getSettings();
    await saveSettings({
        sites: add
            ? [...new Set([...sites, ...changed])]
            : sites.filter((s) => !changed.includes(s)),
    });
    await syncSites();
}

const MENU_ID = 'gls-report';

/** Firefox (#400): Daten beim Melden nur mit Zustimmung (`data_collection_permissions`, ab Firefox 140). */
const DATA_COLLECTION = ['websiteContent', 'browsingActivity'];
type FirefoxPermissions = {
    contains(p: { data_collection: string[] }): Promise<boolean>;
    request(p: { data_collection: string[] }): Promise<boolean>;
};
function firefoxPermissions(): FirefoxPermissions | null {
    const fx = (
        globalThis as { browser?: { permissions?: FirefoxPermissions } }
    ).browser;
    return fx?.permissions !== undefined &&
        navigator.userAgent.includes('Firefox')
        ? fx.permissions
        : null;
}

/** Zustimmung erfragen – nur direkt im Klick-Handler aufrufen (Firefox verlangt eine Nutzeraktion). */
function askDataCollection(): Promise<boolean> {
    const fx = firefoxPermissions();
    if (fx === null) {
        return Promise.resolve(true);
    }
    // ältere Firefox ohne Datenzustimmung: nichts zu fragen
    return fx.request({ data_collection: DATA_COLLECTION }).catch(() => true);
}

async function mayCollect(): Promise<boolean> {
    const fx = firefoxPermissions();
    if (fx === null) {
        return true;
    }
    try {
        return await fx.contains({ data_collection: DATA_COLLECTION });
    } catch {
        return true;
    }
}

/** Kontextmenü «An EduKSX-Glossary senden» (#480): nur für markierten Text. */
function createMenu(): void {
    chrome.contextMenus.removeAll(() => {
        chrome.contextMenus.create({
            id: MENU_ID,
            title: 'An EduKSX-Glossary senden',
            contexts: ['selection'],
        });
    });
}

/** Wer bin ich im Glossary (Sitzung des Browsers)? Ohne Antwort: anonym. */
async function whoAmI(origin: string): Promise<{
    angemeldet: boolean;
    name: string | null;
    anonym: boolean;
    anmelden: string;
}> {
    try {
        const res = await fetch(`${origin}/erweiterung/ich`, {
            credentials: 'include',
            headers: { Accept: 'application/json' },
        });
        if (res.ok) {
            return (await res.json()) as {
                angemeldet: boolean;
                name: string | null;
                anonym: boolean;
                anmelden: string;
            };
        }
    } catch {
        // offline o. Ä.: anonym weiter
    }

    return {
        angemeldet: false,
        name: null,
        anonym: true,
        anmelden: `${origin}/anmelden`,
    };
}

chrome.contextMenus.onClicked.addListener((info, tab) => {
    if (info.menuItemId !== MENU_ID || tab?.id === undefined) {
        return;
    }
    const tabId = tab.id;
    // Firefox: Zustimmung sofort im Klick erfragen, sonst gilt es nicht als Nutzeraktion
    const allowed = askDataCollection();
    void (async () => {
        if (!(await allowed)) {
            return;
        }
        // nur der markierte Text, gekürzt; die Seite selbst wird nicht gelesen (activeTab durch den Klick)
        await chrome.scripting.executeScript({
            target: { tabId },
            files: ['report.js'],
        });
        await chrome.tabs.sendMessage(tabId, {
            type: 'report-open',
            word: (info.selectionText ?? '').slice(0, 200),
            kind: 'fehlt',
        });
    })();
});

chrome.runtime.onInstalled.addListener(() => {
    void syncSites();
    createMenu();
});
chrome.runtime.onStartup.addListener(createMenu);
chrome.runtime.onStartup.addListener(() => void syncSites());
chrome.permissions.onAdded.addListener(
    (p) => void updateSites(p.origins, true),
);
chrome.permissions.onRemoved.addListener(
    (p) => void updateSites(p.origins, false),
);

chrome.runtime.onMessage.addListener(
    (message: { type?: string }, sender, respond) => {
        // nur Nachrichten der eigenen Erweiterung
        if (sender.id !== chrome.runtime.id) {
            return false;
        }
        if (message.type === 'index') {
            void (async () => {
                const settings = await getSettings();
                try {
                    respond({
                        ok: true,
                        settings,
                        index: await loadIndex(
                            settings.origin,
                            store,
                            fetch,
                            'extension',
                        ),
                    });
                } catch (error) {
                    respond({ ok: false, error: String(error) });
                }
            })();

            return true;
        }
        // Stand des gespeicherten Index fürs Menü (#634), ohne Abruf beim Server
        if (message.type === 'index-info') {
            void indexInfo().then(respond, () => respond({ ok: false }));

            return true;
        }
        // Index sofort neu laden (Knopf im Menü): mit ETag, bei unverändertem Index nur 304
        if (message.type === 'refresh') {
            void (async () => {
                const settings = await getSettings();
                try {
                    await loadIndex(
                        settings.origin,
                        store,
                        fetch,
                        'extension',
                        true,
                    );
                    respond(await indexInfo());
                } catch (error) {
                    respond({ ok: false, error: String(error) });
                }
            })();

            return true;
        }
        // Begriff melden (#480): Anmeldung erkennen und senden mit der Sitzung des Browsers
        if (message.type === 'report-me') {
            void (async () => {
                respond(await whoAmI((await getSettings()).origin));
            })();

            return true;
        }
        if (message.type === 'report-send') {
            void (async () => {
                if (!(await mayCollect())) {
                    respond({
                        ok: false,
                        text: 'Senden ist in Firefox noch nicht erlaubt: Begriff markieren, mit Rechtsklick «An EduKSX-Glossary senden» wählen und zustimmen.',
                    });

                    return;
                }
                const { origin } = await getSettings();
                try {
                    respond(
                        await sendReport(
                            origin,
                            (message as { payload: ReportPayload }).payload,
                            'include',
                        ),
                    );
                } catch {
                    respond({
                        ok: false,
                        text: 'Senden nicht möglich – bitte später nochmals.',
                    });
                }
            })();

            return true;
        }
        if (message.type === 'sync') {
            void syncSites().then(() => respond({ ok: true }));

            return true;
        }

        return false;
    },
);
