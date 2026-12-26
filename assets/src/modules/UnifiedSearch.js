/**
 * @module modules/UnifiedSearch.js
 * @name UnifiedSearch
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, nothing, render } from 'lit-html';
import { intersects } from 'ol/extent.js';
import WKT from 'ol/format/WKT.js';
import { fromExtent } from 'ol/geom/Polygon.js';
import { get as getProjection, transformExtent } from 'ol/proj.js';

import { parseCoordinates, parseTm06 } from './SiteInfo.js';

/** Service of the search of places set in the administration */
export const PLACE_SEARCH = 'lizmapPlaceSearch';

/** The external geocoder used by this search. A map with another one, e.g. Google, keeps the class Search */
const GEOCODER = 'nominatim';

const MIN_LENGTH = 3;
const TYPING_DELAY = 300;

/**
 * Is the search box of a map a unified one
 * @param {Array<{service: string, url: string}>} searches - The searches of the project configuration
 * @returns {boolean} true when the module is enabled, and all the searches of the map can be used
 */
export function isUnified(searches) {
    return searches.some(search => search.service === PLACE_SEARCH)
        && searches.every(search => search.type !== 'externalSearch' || search.service === GEOCODER);
}

/**
 * Can a text be an address, to be sent to a geocoder: not coordinates nor a parcel
 * @param {string} query - The text typed
 * @returns {boolean} true for an address or the name of a place
 */
export function canBeAddress(query) {
    return /\p{L}{2}/u.test(query)
        && !parseCoordinates(query)
        && !/^\s*(?:art(?:igo)?s?|pr[ée]dio|parcela|sec[çc][ãa]o|nic)(?![\p{L}])/iu.test(query)
        && !/^\s*[a-z]{3}(?:[\s.-]*\d{3}){3}\s*$/i.test(query);
}

/**
 * Split a label at the words searched, to highlight them
 * @param {string} label - The label
 * @param {string} query - The text searched
 * @returns {string[]} The parts: the ones with an odd index are the words searched
 */
export function splitLabel(label, query) {
    const words = query.split(/[\s,;]+/).filter(Boolean).map(word => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    return words.length ? label.split(new RegExp(`(${words.join('|')})`, 'gi')) : [label];
}

/**
 * Read the answer of a search service
 * @param {string} service - `nominatim`, or a service answering as lizmap_search, also from other modules
 * @param {Array|object} data - The answer
 * @returns {Array<{title: string, projection: string, more: boolean, failed: boolean, places: Array<{label: string, wkt: string, bbox: number[]|null}>}>} The groups of places
 */
export function readGroups(service, data) {
    if (service === GEOCODER) {
        const places = (Array.isArray(data) ? data : [])
            .filter(place => place.display_name && Number.isFinite(Number(place.lon)) && Number.isFinite(Number(place.lat)))
            .map(place => {
                // south, north, west, east
                const box = (place.boundingbox || []).map(Number);
                return {
                    label: place.display_name,
                    wkt: `POINT(${Number(place.lon)} ${Number(place.lat)})`,
                    bbox: box.length === 4 && box.every(Number.isFinite) ? [box[2], box[0], box[3], box[1]] : null,
                };
            });
        return places.length ? [{ title: 'OpenStreetMap', projection: 'EPSG:4326', more: false, failed: false, places }] : [];
    }
    return Object.values(data || {}).filter(layer => Array.isArray(layer?.features)).map(layer => ({
        title: layer.search_name,
        projection: layer.srid,
        more: Boolean(layer.more),
        failed: Boolean(layer.failed),
        places: layer.features.map(feature => ({ label: feature.label, wkt: feature.geometry, bbox: null })),
    }));
}

/**
 * One search box for the coordinates, the parcels, the addresses and the
 * searches of the map
 * @class
 * @name UnifiedSearch
 */
export default class UnifiedSearch {

    /**
     * Listen to the search box
     * @param {Map}    map      - OpenLayers map
     * @param {object} lizmap3  - The old lizmap object
     * @param {Array<{service: string, url: string}>} searches - The searches of the project configuration
     */
    constructor(map, lizmap3, searches) {
        this._map = map;
        this._lizmap3 = lizmap3;
        // The order of the results: the places first, the geocoder last
        const rank = ({ service }) => service === PLACE_SEARCH ? 0 : service === GEOCODER ? 2 : 1;
        this._searches = searches.filter(search => search.url).sort((a, b) => rank(a) - rank(b));
        this._wkt = new WKT();
        this._controller = null;
        this._timer = null;
        this._groups = [];

        this._form = document.getElementById('nominatim-search');
        this._input = document.getElementById('search-query');
        this._panel = document.getElementById('lizmap-search');
        this._close = document.getElementById('lizmap-search-close');
        this._list = this._panel.querySelector('.items');
        this._panel.classList.add('unified');

        this._input.placeholder = lizDict['placesearch.placeholder'];
        this._input.setAttribute('aria-label', lizDict['placesearch.placeholder']);
        // The panel is hidden without results: the screen readers need a region always there
        this._status = document.createElement('span');
        this._status.className = 'visually-hidden';
        this._status.setAttribute('role', 'status');
        this._form.append(this._status);

        this._input.addEventListener('input', () => {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this.search(this._input.value, false), TYPING_DELAY);
        });
        this._form.addEventListener('submit', event => {
            event.preventDefault();
            clearTimeout(this._timer);
            this.search(this._input.value, true);
        });
        document.getElementById('header-clear')?.addEventListener('click', () => {
            this._input.value = '';
            this._stop();
            this._map.clearHighlightFeatures();
        });
        this._close.querySelector('button').addEventListener('click', () => {
            this._stop();
            this._map.clearHighlightFeatures();
        });
        for (const element of [this._form, this._panel]) {
            element.addEventListener('keydown', event => this._onKeydown(event));
        }
    }

    /**
     * Search a text
     * @param {string}  text      - The text typed
     * @param {boolean} submitted - Is it a search asked with Enter or the button. The geocoder of OpenStreetMap
     * must not be asked at each letter, by its usage policy
     * @returns {Promise<void>}
     */
    async search(text, submitted) {
        const query = text.trim();
        this._stop();
        if (query.length < MIN_LENGTH) {
            if (submitted && !query) {
                this._lizmap3.addMessage(lizDict['externalsearch.noquery'], 'info', true).attr('id', 'lizmap-search-message');
            }
            return;
        }
        const controller = new AbortController();
        this._controller = controller;
        const state = { query, pending: true, failed: false, outside: false, proposeOsm: false };

        const groups = [this._coordinates(query, state)];
        const isAddress = canBeAddress(query);
        const searches = this._searches.filter(search => {
            if (search.service !== GEOCODER) {
                return true;
            }
            state.proposeOsm = isAddress && !submitted;
            return isAddress && submitted;
        });
        this._show(groups, state);

        await Promise.all(searches.map(async (search, index) => {
            let found = [];
            try {
                found = await this._ask(search, query, controller.signal);
            } catch (error) {
                if (controller.signal.aborted) {
                    return;
                }
                console.error(error);
                state.failed = true;
            }
            // Another text was typed meanwhile
            if (controller.signal.aborted) {
                return;
            }
            state.failed = state.failed || found.some(group => group.failed);
            groups[index + 1] = found;
            this._show(groups, state);
        }));
        if (controller.signal.aborted) {
            return;
        }
        state.pending = false;
        this._show(groups, state);
        const places = this._groups.flatMap(group => group.places);
        if (submitted && places.length === 1 && !state.failed) {
            this._select(places[0]);
        }
    }

    /**
     * The place of the coordinates typed
     * @param {string} query - The text typed
     * @param {object} state - The state of the search: outside is set for a place out of the map
     * @returns {Array<object>} The group of the coordinates, empty when the text is something else
     */
    _coordinates(query, state) {
        const coordinates = parseCoordinates(query);
        if (!coordinates) {
            return [];
        }
        const type = parseTm06(query) ? 'tm06' : 'degrees';
        const place = this._place({ label: `${lizDict['placesearch.' + type]}: ${query}`, wkt: `POINT(${coordinates.join(' ')})`, bbox: null }, 'EPSG:4326');
        state.outside = !place;
        return place ? [{ title: lizDict['placesearch.coordinates'], more: false, places: [place] }] : [];
    }

    /**
     * Read the geometry of a place
     * @param {{label: string, wkt: string, bbox: number[]|null}} place - The place
     * @param {string} projection - Its projection
     * @returns {object|null} The place with its geometry in the projection of the map, null out of the map
     */
    _place(place, projection) {
        const mapProjection = this._map.getView().getProjection();
        const geometry = this._wkt.readGeometry(place.wkt, { dataProjection: projection, featureProjection: mapProjection });
        const extent = place.bbox ? transformExtent(place.bbox, projection, mapProjection) : geometry.getExtent();
        return intersects(this._lizmap3.map.maxExtent.toArray(), extent)
            ? { label: place.label, geometry, target: place.bbox ? fromExtent(extent) : geometry } : null;
    }

    /**
     * Ask a search service
     * @param {{service: string, url: string}} search - The service
     * @param {string} query - The text searched
     * @param {AbortSignal} signal - Stops the request
     * @returns {Promise<Array<object>>} The groups of places inside the map
     */
    async _ask(search, query, signal) {
        const url = new URL(search.url, location.href);
        const { repository, project } = globalThis['lizUrls'].params;
        for (const [key, value] of Object.entries({ repository, project, query })) {
            url.searchParams.set(key, value);
        }
        if (search.service === GEOCODER) {
            const extent = transformExtent(this._lizmap3.map.maxExtent.toArray(), this._map.getView().getProjection(), 'EPSG:4326');
            url.searchParams.set('bbox', extent.map(value => value.toFixed(6)).join(','));
        }
        const response = await fetch(url, { signal });
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }
        const groups = [];
        for (const group of readGroups(search.service, await response.json())) {
            if (group.places.length && !getProjection(group.projection)) {
                const { ensureProjection } = await import('./FileImport.js');
                await ensureProjection(group.projection);
            }
            const places = group.places.map(place => this._place(place, group.projection)).filter(Boolean);
            groups.push({ title: group.title, more: group.more, failed: group.failed, places });
        }
        return groups;
    }

    /**
     * Show the results
     * @param {Array<Array<object>>} answers - The groups of places by service, in their order
     * @param {object} state - The state of the search
     */
    _show(answers, state) {
        this._groups = answers.flat().filter(group => group.places.length > 0);
        const count = this._groups.reduce((total, group) => total + group.places.length, 0);
        const messages = [
            state.pending && lizDict['externalsearch.search'] + '…',
            state.outside && lizDict['placesearch.outside'],
            state.failed && lizDict['placesearch.failed'],
            !state.pending && !count && !state.outside && !state.failed && !state.proposeOsm && lizDict['placesearch.none'],
        ].filter(Boolean);
        render(html`
            ${this._groups.map(group => html`
                <li><strong>${group.title}</strong><ul>
                    ${group.places.map(place => html`<li><button type="button" class="search-place" @click=${() => this._select(place)}>
                        ${splitLabel(place.label, state.query).map((part, i) => i % 2 ? html`<span class="highlight">${part}</span>` : part)}
                    </button></li>`)}
                    ${group.more ? html`<li class="search-message">${lizDict['placesearch.more']}</li>` : nothing}
                </ul></li>`)}
            ${state.proposeOsm ? html`<li><ul><li><button type="button" class="search-place" @click=${() => this.search(this._input.value, true)}>
                ${lizDict['placesearch.osm']}</button></li></ul></li>` : nothing}
            ${messages.map(message => html`<li><ul><li class="search-message">${message}</li></ul></li>`)}
        `, this._list);
        if (!state.pending) {
            const found = count === 1 ? lizDict['placesearch.found.one'] : lizDict['placesearch.found'].replace('%s', count);
            this._status.textContent = [count ? found : '', ...messages, state.proposeOsm ? lizDict['placesearch.osm'] : ''].filter(Boolean).join(' ');
        }
        this._toggle(true);
    }

    /**
     * Go to a place
     * @param {{geometry: object, target: object}} place - The place chosen
     */
    _select(place) {
        const projection = this._map.getView().getProjection().getCode();
        this._map.zoomToGeometryOrExtent(place.target);
        this._map.setHighlightFeatures(this._wkt.writeGeometry(place.geometry), 'wkt', projection);
        this._stop();
        // The event the scripts of the maps listen to
        const [xmin, ymin, xmax, ymax] = place.geometry.getExtent();
        this._lizmap3.events.triggerEvent('lizmapexternalsearchitemselected', {
            feature: new OpenLayers.Feature.Vector(new OpenLayers.Geometry.Point((xmin + xmax) / 2, (ymin + ymax) / 2)),
        });
    }

    /**
     * Move in the results with the arrows, and close them with Escape
     * @param {KeyboardEvent} event - The key pressed
     */
    _onKeydown(event) {
        if (!this._panel.classList.contains('open')) {
            return;
        }
        if (event.key === 'Escape') {
            this._stop();
            this._input.focus();
            return;
        }
        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
        if (!step) {
            return;
        }
        event.preventDefault();
        const stops = [this._input, ...this._list.querySelectorAll('button')];
        stops[(stops.indexOf(document.activeElement) + step + stops.length) % stops.length].focus();
    }

    /**
     * Stop the search running and close the results
     */
    _stop() {
        clearTimeout(this._timer);
        this._controller?.abort();
        this._controller = null;
        this._status.textContent = '';
        this._toggle(false);
    }

    /**
     * Show or hide the results
     * @param {boolean} open - Are the results shown
     */
    _toggle(open) {
        this._panel.classList.toggle('open', open);
        this._close.classList.toggle('open', open);
    }
}
