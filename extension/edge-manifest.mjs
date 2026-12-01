/**
 * Manifest für Microsoft Edge Add-ons (#545).
 *
 * Edge lehnt bei Manifest V3 das Feld «background.scripts» ab («Use the background.service_worker field instead»).
 * Firefox braucht es aber, Chrome ignoriert es. Deshalb baut scripts/build-extension.mjs neben der gemeinsamen ZIP eine
 * eigene für Edge: gleicher Code, im Manifest nur «background.service_worker» und ohne die Firefox-Angaben
 * («browser_specific_settings»).
 *
 * @param {Record<string, unknown>} manifest gemeinsames Manifest (wird nicht verändert)
 * @returns {Record<string, unknown>} Manifest für Edge
 */
export function edgeManifest(manifest) {
    const edge = structuredClone(manifest);
    const background = /** @type {{ service_worker?: string } | undefined} */ (
        edge.background
    );
    if (!background?.service_worker) {
        throw new Error('Manifest ohne background.service_worker');
    }
    edge.background = { service_worker: background.service_worker };
    delete edge.browser_specific_settings;
    return edge;
}
