/**
 * Trusted Types (#512): Adresse des Service Workers über die eigene Regel «glossary-sw» prüfen. Zugelassen ist nur
 * `/sw.js`; ohne Trusted Types im Browser kommt die Adresse unverändert zurück.
 */
type ScriptUrlPolicy = { createScriptURL: (url: string) => unknown };
type TrustedTypesFactory = {
    createPolicy: (
        name: string,
        rules: { createScriptURL: (url: string) => string },
    ) => ScriptUrlPolicy;
};

export const SW_URL = '/sw.js';

let policy: ScriptUrlPolicy | null | undefined;

export function serviceWorkerUrl(): string {
    if (policy === undefined) {
        const tt = (globalThis as { trustedTypes?: TrustedTypesFactory })
            .trustedTypes;
        policy = tt
            ? tt.createPolicy('glossary-sw', {
                  createScriptURL: (url) => {
                      if (url !== SW_URL) {
                          throw new TypeError(`Unzulässige Adresse: ${url}`);
                      }

                      return url;
                  },
              })
            : null;
    }

    // TrustedScriptURL wird von register() akzeptiert; der Typ in lib.dom kennt nur string | URL
    return (policy ? policy.createScriptURL(SW_URL) : SW_URL) as string;
}
