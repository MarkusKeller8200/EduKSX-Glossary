import { useSyncExternalStore } from 'react';

/**
 * Farbschema hell / dunkel / wie System nach EduKSX-UI DS16 (#622): gespeichert **nur im Browser** (`localStorage`,
 * feste Werte `light`/`dark`/`system`), **kein Cookie**, nicht im Konto. Schlüssel `eduksx:farbschema` wie in allen
 * EduKSX-Modulen (EduKSX-UI #72). Die bisherige Wahl aus `appearance` wird einmalig übernommen und gelöscht, das frühere
 * Cookie `appearance` dabei abgelaufen gesetzt. Gegen das Aufblitzen setzt das Inline-Skript in `app.blade.php` die
 * Klasse `dark` vor dem ersten Zeichnen. PDFs und Ausdrucke bleiben hell.
 */

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'system';

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

export const APPEARANCE_KEY = 'eduksx:farbschema';
/** Früherer Schlüssel im Browser und Name des früheren Cookies. */
const LEGACY_KEY = 'appearance';
const VALUES: readonly Appearance[] = ['light', 'dark', 'system'];

const valid = (value: string | null): Appearance | null =>
    VALUES.includes(value as Appearance) ? (value as Appearance) : null;

/** Bisherige Wahl einmalig übernehmen; früheren Schlüssel löschen und das frühere Cookie ablaufen lassen. */
const migrateLegacy = (): void => {
    try {
        const legacy = localStorage.getItem(LEGACY_KEY);
        if (legacy !== null) {
            if (valid(localStorage.getItem(APPEARANCE_KEY)) === null) {
                const value = valid(legacy);
                if (value !== null) {
                    localStorage.setItem(APPEARANCE_KEY, value);
                }
            }
            localStorage.removeItem(LEGACY_KEY);
        }
    } catch {
        // ohne Speicher im Browser nichts zu übernehmen
    }
    if (
        document.cookie.split('; ').some((c) => c.startsWith(`${LEGACY_KEY}=`))
    ) {
        document.cookie = `${LEGACY_KEY}=;path=/;max-age=0;SameSite=Lax`;
    }
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return 'system';
    }
    try {
        return valid(localStorage.getItem(APPEARANCE_KEY)) ?? 'system';
    } catch {
        return 'system';
    }
};

const isDarkMode = (appearance: Appearance): boolean => {
    return appearance === 'dark' || (appearance === 'system' && prefersDark());
};

const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(appearance);

    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => listeners.forEach((listener) => listener());

const mediaQuery = (): MediaQueryList | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const handleSystemThemeChange = (): void => applyTheme(currentAppearance);

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    migrateLegacy();
    currentAppearance = getStoredAppearance();
    applyTheme(currentAppearance);

    // Set up system theme change listener
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance(): UseAppearanceReturn {
    const appearance: Appearance = useSyncExternalStore(
        subscribe,
        () => currentAppearance,
        () => 'system',
    );

    const resolvedAppearance: ResolvedAppearance = isDarkMode(appearance)
        ? 'dark'
        : 'light';

    const updateAppearance = (mode: Appearance): void => {
        currentAppearance = mode;

        // nur im Browser, kein Cookie (DS16)
        try {
            localStorage.setItem(APPEARANCE_KEY, mode);
        } catch {
            // ohne Speicher gilt die Wahl nur bis zum Neuladen
        }

        applyTheme(mode);
        notify();
    };

    return { appearance, resolvedAppearance, updateAppearance } as const;
}
