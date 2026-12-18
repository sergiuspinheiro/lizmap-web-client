/**
 * @module modules/GeoportalLink.js
 * @name GeoportalLink
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * Name of the URL parameter keeping the state of the tools of the geoportal
 * @type {string}
 */
export const GEOPORTAL_PARAM = 'geoportal';

/**
 * Longest value of the parameter: a longer URL is cut by some browsers,
 * proxies and mail clients
 * @type {number}
 */
export const MAX_PARAM_LENGTH = 6000;

/**
 * Encode a state as base64url of its JSON
 * @param {object} state - the state
 * @returns {string} the encoded state
 */
export function encodeState(state) {
    const bytes = new TextEncoder().encode(JSON.stringify(state));
    let binary = '';
    for (const byte of bytes) {
        binary += String.fromCharCode(byte);
    }
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/**
 * Decode a state encoded by encodeState
 * @param {string} value - the encoded state
 * @returns {object|null} the state, or null when it cannot be read
 */
export function decodeState(value) {
    try {
        const base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
        const binary = atob(base64 + '='.repeat((4 - base64.length % 4) % 4));
        const bytes = Uint8Array.from(binary, c => c.charCodeAt(0));
        const state = JSON.parse(new TextDecoder().decode(bytes));
        return state && typeof state === 'object' && !Array.isArray(state) ? state : null;
    } catch {
        return null;
    }
}

/**
 * Keep the state in the parameter only if it is not empty and not too long:
 * the styles of the vector layers are left out first.
 * @param {{catalog: Array, external: Array, compare: object|null}} state - the state of the tools
 * @returns {string} the value of the parameter, empty when there is nothing to share
 */
export function stateParam(state) {
    const compare = state.compare && (state.compare.active || state.compare.external?.length) ? state.compare : null;
    const value = {};
    if (state.catalog?.length) {
        value.catalog = state.catalog;
    }
    if (state.external?.length) {
        value.external = state.external;
    }
    if (compare) {
        value.compare = compare;
    }
    if (Object.keys(value).length === 0) {
        return '';
    }
    let encoded = encodeState(value);
    if (encoded.length > MAX_PARAM_LENGTH && value.external) {
        value.external = value.external.map(item => ({ ...item, vectorStyle: null }));
        encoded = encodeState(value);
    }
    if (encoded.length > MAX_PARAM_LENGTH) {
        console.warn('Permalink: too many layers added by the geoportal tools to share them in the link');
        return '';
    }
    return encoded;
}

/**
 * The state of the tools of the geoportal in the permalink: the layers added
 * from the data catalog (projects and external services) and the layer comparison.
 * The files imported by the user and the drawings are not shared: they stay in
 * the browser of the user or in the map views.
 * @class
 * @name GeoportalLink
 */
export default class GeoportalLink {

    constructor() {
        // A comparison to restore once the comparison tool is read
        this._pendingCompare = null;
    }

    /**
     * The value of the URL parameter for the current state, empty if none
     * @type {string}
     */
    get param() {
        const catalog = document.querySelector('lizmap-catalog');
        const compareElement = document.querySelector('lizmap-layercompare');
        const compare = compareElement && window.customElements.get('lizmap-layercompare')
            ? compareElement.state
            : this._pendingCompare;
        return stateParam({
            catalog: catalog?.addedLayers || [],
            external: catalog?.externalLayers || [],
            compare: compare || null,
        });
    }

    /**
     * Update the links of the permalink panel when a tool changes
     * @param {function(): object} permalink - returns the Permalink instance
     */
    listen(permalink) {
        const refresh = () => permalink()?._refreshURLsInPermalinkComponent?.();
        document.addEventListener('lizmapcatalogchanged', refresh);
        document.addEventListener('lizmaplayercomparechanged', refresh);
    }

    /**
     * Restore the state given in the URL of the page, then remove the
     * parameter from the address bar: a reload keeps the state of the user.
     * @returns {Promise<void>}
     */
    async restoreFromUrl() {
        const url = new URL(window.location.href);
        const value = url.searchParams.get(GEOPORTAL_PARAM);
        if (!value) {
            return;
        }
        url.searchParams.delete(GEOPORTAL_PARAM);
        history.replaceState(history.state, '', url.toString());

        const state = decodeState(value);
        if (!state) {
            console.warn('Permalink: the state of the geoportal tools cannot be read');
            return;
        }
        const catalog = document.querySelector('lizmap-catalog');
        if (catalog) {
            try {
                if (Array.isArray(state.catalog) && state.catalog.length) {
                    await catalog.restore(state.catalog);
                }
                if (Array.isArray(state.external) && state.external.length) {
                    await catalog.restoreExternal(state.external);
                }
            } catch (error) {
                console.error(error);
            }
        }
        if (state.compare && document.querySelector('lizmap-layercompare')) {
            this._restoreCompare(state.compare);
        }
    }

    /**
     * Restore the comparison: its tool is read when its dock is opened
     * @param {object} compare - the state of the comparison
     */
    _restoreCompare(compare) {
        this._pendingCompare = compare;
        const apply = () => {
            const element = document.querySelector('lizmap-layercompare');
            element?.setState?.(this._pendingCompare);
            this._pendingCompare = null;
        };
        if (window.customElements.get('lizmap-layercompare')) {
            apply();
        } else {
            window.customElements.whenDefined('lizmap-layercompare').then(() => {
                // After connectedCallback, once the opening of the dock is handled
                setTimeout(apply);
            });
        }
        // An active comparison is shown in its dock
        if (compare.active) {
            const button = document.getElementById('button-layercompare');
            if (button && !button.parentElement?.classList.contains('active')) {
                button.click();
            }
        }
    }
}
