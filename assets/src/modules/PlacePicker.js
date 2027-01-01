/**
 * @module modules/PlacePicker.js
 * @name PlacePicker
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing } from 'lit-html';
import { circleAround, parseCoordinates, placeFromHash, placeToHash, readPlaces } from './SiteInfo.js';

/** Half the width of the view around a place, in degrees */
const VIEW_SIZE = 0.004;

/** The parts of Lizmap hidden: the page has its own search, only the map and its zoom are kept */
const MAP_STYLE = '#menuToggle, #mapmenu, #dock, #sub-dock, #right-dock, #bottom-dock, #mini-dock, #headermenu, #header, #nominatim-search,'
    + ' #lizmap-search, #lizmap-search-close, #overview-box, #navbar .pan, #navbar .zoom { display: none !important; }'
    + ' #map-content, #map, #newOlMap { left: 0 !important; margin-left: 0 !important; }';

/**
 * Does the visitor ask for no animation
 * @returns {boolean} true without animation
 */
function prefersReducedMotion() {
    return matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Is another page loaded in place of the map: when the map cannot be opened, Lizmap
 * goes to the list of the maps
 * @param {?Document} page - The page of the frame
 * @returns {boolean} true when it is loaded and has no map
 */
export function isOtherPage(page) {
    return page?.readyState === 'complete' && page.URL !== 'about:blank' && !page.getElementById('newOlMap');
}

/**
 * Choose a place, by search, position, click on an embedded map or address of the page.
 * It works without the map, which can be slower or fail to load.
 * @class
 */
export default class PlacePicker {

    /**
     * Listen to the elements of the page
     * @param {object} elements - The elements: `iframe` of the map, `form` and `input` of the search, `locate` button and `places` found.
     *  Without `form`, the page only shows the map. `answer` is the optional part of the page about the place chosen
     * @param {object} options - The options
     * @param {object} options.params - The repository and the project of the map
     * @param {Array<{service: string, url: string}>} options.searches - The search services of the map
     * @param {string} options.bbox - The extent of the map
     * @param {string} options.proj - The projection of the map
     * @param {{[key: string]: string}} options.texts - The texts `search.*`, `locate.error` and `map.error`
     * @param {(place: number[]) => void} options.onChoose - Called with the longitude and the latitude of the place
     * @param {(map: object, ol: object) => void} [options.onMap] - Called with the embedded map, once loaded, and its OpenLayers
     * @param {(pixel: number[]) => boolean} [options.onClick] - Called with the pixel clicked on the map, returns true when it does not choose a place
     */
    constructor(elements, options) {
        this._elements = elements;
        this._options = options;
        /** The map of the embedded Lizmap, once loaded */
        this._map = null;
        /** Transforms an extent, with the projections known by the embedded Lizmap */
        this._transformExtent = null;
        this._place = null;
        /** The place is chosen by the visitor, not read when the page opens */
        this._ready = false;
        this._radius = 0;

        this._connectMap(200);
        if (!elements.form) {
            return;
        }
        elements.form.addEventListener('submit', event => {
            event.preventDefault();
            this._search(elements.input.value.trim());
        });
        elements.locate.addEventListener('click', () => this._locate());
        window.addEventListener('hashchange', () => this._readHash());
        this._readHash();
        this._ready = true;
    }

    /**
     * The place chosen, longitude and latitude
     * @type {?number[]}
     */
    get place() {
        return this._place;
    }

    /**
     * The distance shown around the place, in meters, 0 for the place only
     * @type {number}
     */
    set radius(radius) {
        this._radius = radius;
        this._showOnMap();
    }

    _readHash() {
        const place = placeFromHash(location.hash);
        if (place) {
            this._choose(place);
        }
    }

    _choose(place) {
        this._place = place;
        history.replaceState(null, '', placeToHash(place));
        render(nothing, this._elements.places);
        this._showOnMap();
        this._options.onChoose(place);
        if (this._ready) {
            this._showAnswer();
        }
    }

    /** On a small screen, the answer is under the map and can be out of sight */
    _showAnswer() {
        const { answer, iframe, input } = this._elements;
        if (!answer || answer.getBoundingClientRect().top < iframe.getBoundingClientRect().bottom) {
            return;
        }
        // Closes the keyboard
        input.blur();
        answer.scrollIntoView({ block: 'start', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
    }

    _showOnMap() {
        if (!this._map || !this._place) {
            return;
        }
        const [lon, lat] = this._place;
        let extent = [lon - VIEW_SIZE, lat - VIEW_SIZE, lon + VIEW_SIZE, lat + VIEW_SIZE];
        let wkt = `POINT(${lon} ${lat})`;
        if (this._radius) {
            const circle = circleAround(this._place, this._radius);
            wkt = `POLYGON((${circle.map(position => position.join(' ')).join(', ')}))`;
            const [lons, lats] = [0, 1].map(index => circle.map(position => position[index]));
            extent = [Math.min(...lons), Math.min(...lats), Math.max(...lons), Math.max(...lats)];
        }
        this._map.setHighlightFeatures(wkt, 'wkt', 'EPSG:4326');
        const view = this._map.getView();
        view.fit(
            this._transformExtent(extent, 'EPSG:4326', view.getProjection()),
            { duration: prefersReducedMotion() ? 0 : 600 },
        );
    }

    _message(text) {
        render(html`<p role="status">${text}</p>`, this._elements.places);
    }

    _locate() {
        const failed = () => this._message(this._options.texts['locate.error']);
        if (!navigator.geolocation) {
            failed();
            return;
        }
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => this._choose([coords.longitude, coords.latitude]),
            failed,
            { enableHighAccuracy: true, timeout: 15000 },
        );
    }

    /**
     * Ask a search service of the map
     * @param {{service: string, url: string}} search - The search service
     * @param {string} query - The text searched
     * @returns {Promise<Array<{label: string, coordinates: number[]}>>} The places in EPSG:4326
     */
    async _askService(search, query) {
        const { params, bbox, proj } = this._options;
        const address = new URL(search.url, location.href);
        for (const [key, value] of Object.entries({ ...params, query })) {
            address.searchParams.set(key, value);
        }
        const extent = String(bbox).split(',').map(Number);
        if (search.service === 'nominatim' && this._map && extent.length === 4 && extent.every(Number.isFinite)) {
            address.searchParams.set('bbox', this._transformExtent(extent, proj, 'EPSG:4326').join(','));
        }
        const response = await fetch(address);
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }
        return readPlaces(search.service, await response.json()).flatMap(({ label, coordinates, projection }) => {
            if (projection === 'EPSG:4326') {
                return [{ label, coordinates }];
            }
            // Other projections are known by the map only
            return this._map ? [{
                label,
                coordinates: this._transformExtent([...coordinates, ...coordinates], projection, 'EPSG:4326').slice(0, 2),
            }] : [];
        });
    }

    /**
     * Search a place and propose the ones found
     * @param {string} query - The text typed
     * @returns {Promise<void>}
     */
    async _search(query) {
        const { searches, texts } = this._options;
        const coordinates = parseCoordinates(query);
        if (coordinates) {
            this._choose(coordinates);
            return;
        }
        const answers = await Promise.allSettled(searches.map(service => this._askService(service, query)));
        answers.filter(answer => answer.status === 'rejected').forEach(answer => console.error(answer.reason));
        const places = answers.flatMap(answer => answer.value || []);
        if (places.length === 1) {
            this._choose(places[0].coordinates);
            return;
        }
        if (places.length === 0) {
            const failed = answers.length > 0 && answers.every(answer => answer.status === 'rejected');
            this._message(failed ? texts['search.error'] : texts['search.none']);
            return;
        }
        render(html`
            <p role="status">${texts['search.choose']}</p>
            <ul class="siteinfo-places">${places.map(place => html`
                <li><button type="button" class="btn" @click=${() => this._choose(place.coordinates)}>${place.label}</button></li>`)}
            </ul>`, this._elements.places);
    }

    /** Say that there is no map: the search, the coordinates and the position still work */
    _mapFailed() {
        const { iframe } = this._elements;
        const message = document.createElement('p');
        message.className = 'siteinfo-nomap alert alert-warning';
        message.setAttribute('role', 'status');
        message.textContent = this._options.texts['map.error'];
        iframe.after(message);
        iframe.hidden = true;
    }

    /**
     * Use the embedded map when it is ready: a click chooses a place, instead of opening a popup
     * @param {number} tries - Number of tries left
     */
    _connectMap(tries) {
        const { iframe } = this._elements;
        let mainLizmap;
        try {
            mainLizmap = iframe.contentWindow.lizMap?.mainLizmap;
        } catch (error) {
            // The map was redirected to another site, e.g. to log in
            console.error(error);
            this._mapFailed();
            return;
        }
        if (!mainLizmap?.map || !mainLizmap.popup) {
            if (tries === 0 || isOtherPage(iframe.contentDocument)) {
                this._mapFailed();
            } else {
                setTimeout(() => this._connectMap(tries - 1), 300);
            }
            return;
        }
        this._map = mainLizmap.map;
        this._transformExtent = (extent, from, to) => mainLizmap.transformExtent(extent, from, to);
        mainLizmap.popup.active = false;
        const style = iframe.contentDocument.createElement('style');
        style.textContent = MAP_STYLE;
        iframe.contentDocument.head.append(style);
        this._options.onMap?.(this._map, iframe.contentWindow.lizMap.ol);
        this._map.on('singleclick', event => {
            if (this._options.onClick?.(event.pixel) || !this._elements.form) {
                return;
            }
            this._choose(this._transformExtent(
                [...event.coordinate, ...event.coordinate], this._map.getView().getProjection(), 'EPSG:4326'
            ).slice(0, 2));
        });
        this._showOnMap();
    }
}
