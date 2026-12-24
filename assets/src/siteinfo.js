/**
 * Script of the "What applies here?" page: choose a place, by search, position
 * or click on the embedded map, and read the layers of the map covering it.
 * The page works without the map, which can be slower or fail to load.
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing } from 'lit-html';
import {
    MAIN_ATTRIBUTES, groupLayers, parseCoordinates, placeFromHash, placeToHash, readPlaces,
} from './modules/SiteInfo.js';

/** Half the width of the view around a place, in degrees */
const VIEW_SIZE = 0.004;

const { url, params, searches, bbox, proj, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).siteInfo;
const iframe = document.getElementById('siteinfo-map');
const placesElement = document.getElementById('siteinfo-places');
const resultElement = document.getElementById('siteinfo-result');

/** The map of the embedded Lizmap, once loaded */
let map = null;
/** Transforms an extent, with the projections known by the embedded Lizmap */
let transformExtent = null;
/** The place chosen, longitude and latitude */
let current = null;
/** Only the answer of the last request is shown */
let lastRequest = 0;

/**
 * Show the place on the map
 */
function showOnMap() {
    if (!map || !current) {
        return;
    }
    const [lon, lat] = current;
    map.setHighlightFeatures(`POINT(${lon} ${lat})`, 'wkt', 'EPSG:4326');
    const view = map.getView();
    view.fit(
        transformExtent([lon - VIEW_SIZE, lat - VIEW_SIZE, lon + VIEW_SIZE, lat + VIEW_SIZE], 'EPSG:4326', view.getProjection()),
        { duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 600 },
    );
}

/**
 * The value of an attribute, a link when it is a web address
 * @param {string} value - The value
 * @returns {string|import('lit-html').TemplateResult} The template
 */
function valueTemplate(value) {
    return /^https?:\/\/\S+$/i.test(value) ? html`<a href=${value} target="_blank" rel="noopener">${value}</a>` : value;
}

/**
 * The attributes of a feature
 * @param {Array<{label: string, value: string}>} attributes - Attributes of a feature
 * @returns {import('lit-html').TemplateResult} The template
 */
function attributesTemplate(attributes) {
    return html`<dl>${attributes.map(({ label, value }) => html`<div><dt>${label}</dt><dd>${valueTemplate(value)}</dd></div>`)}</dl>`;
}

/**
 * A layer covering the place, with its features
 * @param {object} layer - A layer covering the place
 * @returns {import('lit-html').TemplateResult} The template
 */
function layerTemplate(layer) {
    return html`
        <article class="siteinfo-card">
            <h3>${layer.title}</h3>
            ${layer.features.map(attributes => html`
                ${attributesTemplate(attributes.slice(0, MAIN_ATTRIBUTES))}
                ${attributes.length > MAIN_ATTRIBUTES ? html`
                    <details><summary>${texts.more}</summary>${attributesTemplate(attributes.slice(MAIN_ATTRIBUTES))}</details>` : nothing}
            `)}
            ${layer.truncated ? html`<p>${texts.truncated}</p>` : nothing}
            ${layer.abstract ? html`<p class="siteinfo-abstract">${layer.abstract}</p>` : nothing}
            ${layer.link ? html`<p><a href=${layer.link} target="_blank" rel="noopener">${texts.link}</a></p>` : nothing}
        </article>`;
}

/**
 * Show the layers checked
 * @param {Array<object>} layers - The layers given by the server
 */
function showResult(layers) {
    const { applies, absent, unchecked } = groupLayers(layers);
    const place = texts.place.replace('%s', `${current[1].toFixed(5)}, ${current[0].toFixed(5)}`);
    const list = items => html`<ul>${items.map(layer => html`<li>${layer.title}</li>`)}</ul>`;
    render(html`
        <p class="siteinfo-hint">${place}</p>
        ${layers.length === 0 ? html`<p>${texts.nolayer}</p>` : nothing}
        ${applies.length ? html`<h2>${texts.applies}</h2>${applies.map(layerTemplate)}` : nothing}
        ${!applies.length && absent.length ? html`<h2>${texts.nothing}</h2>` : nothing}
        ${unchecked.length ? html`
            <div class="siteinfo-unchecked"><h2>${texts.unchecked}</h2><p>${texts['unchecked.help']}</p>${list(unchecked)}</div>` : nothing}
        ${absent.length ? html`<details><summary>${texts.absent} (${absent.length})</summary>${list(absent)}</details>` : nothing}
    `, resultElement);
}

/**
 * Choose a place and check the layers covering it
 * @param {number[]} place - The longitude and the latitude
 * @returns {Promise<void>}
 */
async function choose(place) {
    current = place;
    const request = ++lastRequest;
    history.replaceState(null, '', placeToHash(place));
    render(nothing, placesElement);
    render(html`<p>${texts.loading}</p>`, resultElement);
    showOnMap();
    let message = texts.error;
    try {
        const response = await fetch(url, {
            method: 'POST',
            body: new URLSearchParams({ ...params, lon: String(place[0]), lat: String(place[1]) }),
        });
        if (response.status === 429) {
            message = texts['error.limit'];
        }
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }
        const { layers } = await response.json();
        if (request === lastRequest) {
            showResult(layers);
        }
    } catch (error) {
        console.error(error);
        if (request === lastRequest) {
            render(html`<p class="siteinfo-error">${message}</p>`, resultElement);
        }
    }
}

/**
 * Ask a search service of the map
 * @param {{service: string, url: string}} search - The search service
 * @param {string} query - The text searched
 * @returns {Promise<Array<{label: string, coordinates: number[]}>>} The places in EPSG:4326
 */
async function askService(search, query) {
    const address = new URL(search.url, location.href);
    for (const [key, value] of Object.entries({ ...params, query })) {
        address.searchParams.set(key, value);
    }
    const extent = String(bbox).split(',').map(Number);
    if (search.service === 'nominatim' && map && extent.length === 4 && extent.every(Number.isFinite)) {
        address.searchParams.set('bbox', transformExtent(extent, proj, 'EPSG:4326').join(','));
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
        return map ? [{ label, coordinates: transformExtent([...coordinates, ...coordinates], projection, 'EPSG:4326').slice(0, 2) }] : [];
    });
}

/**
 * Search a place and propose the ones found
 * @param {string} query - The text typed
 * @returns {Promise<void>}
 */
async function search(query) {
    const coordinates = parseCoordinates(query);
    if (coordinates) {
        choose(coordinates);
        return;
    }
    const answers = await Promise.allSettled(searches.map(service => askService(service, query)));
    answers.filter(answer => answer.status === 'rejected').forEach(answer => console.error(answer.reason));
    const places = answers.flatMap(answer => answer.value || []);
    if (places.length === 1) {
        choose(places[0].coordinates);
        return;
    }
    if (places.length === 0) {
        const failed = answers.length > 0 && answers.every(answer => answer.status === 'rejected');
        render(html`<p role="status">${failed ? texts['search.error'] : texts['search.none']}</p>`, placesElement);
        return;
    }
    render(html`
        <p role="status">${texts['search.choose']}</p>
        <ul class="siteinfo-places">${places.map(place => html`
            <li><button type="button" @click=${() => choose(place.coordinates)}>${place.label}</button></li>`)}
        </ul>`, placesElement);
}

/**
 * Use the embedded map when it is ready: a click chooses a place, instead of opening a popup
 * @param {number} tries - Number of tries left
 */
function connectMap(tries) {
    let mainLizmap;
    try {
        mainLizmap = iframe.contentWindow.lizMap?.mainLizmap;
    } catch (error) {
        // The map was redirected to another site, e.g. to log in
        console.error(error);
        return;
    }
    if (!mainLizmap?.map || !mainLizmap.popup) {
        if (tries > 0) {
            setTimeout(() => connectMap(tries - 1), 300);
        }
        return;
    }
    map = mainLizmap.map;
    transformExtent = (extent, from, to) => mainLizmap.transformExtent(extent, from, to);
    mainLizmap.popup.active = false;
    // The page has its own search and result: keep only the map and its zoom
    const style = iframe.contentDocument.createElement('style');
    style.textContent = '#menuToggle, #mapmenu, #dock, #sub-dock, #right-dock, #bottom-dock, #mini-dock, #headermenu, #header, #nominatim-search,'
        + ' #lizmap-search, #lizmap-search-close, #overview-box { display: none !important; }'
        + ' #map-content, #map, #newOlMap { left: 0 !important; margin-left: 0 !important; }';
    iframe.contentDocument.head.append(style);
    map.on('singleclick', event => {
        choose(transformExtent([...event.coordinate, ...event.coordinate], map.getView().getProjection(), 'EPSG:4326').slice(0, 2));
    });
    showOnMap();
}

document.getElementById('siteinfo-form').addEventListener('submit', event => {
    event.preventDefault();
    search(document.getElementById('siteinfo-query').value.trim());
});
document.getElementById('siteinfo-locate').addEventListener('click', () => {
    const failed = () => render(html`<p role="status">${texts['locate.error']}</p>`, placesElement);
    if (!navigator.geolocation) {
        failed();
        return;
    }
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => choose([coords.longitude, coords.latitude]),
        failed,
        { enableHighAccuracy: true, timeout: 15000 },
    );
});
window.addEventListener('hashchange', () => {
    const place = placeFromHash(location.hash);
    if (place) {
        choose(place);
    }
});

connectMap(200);
const initial = placeFromHash(location.hash);
if (initial) {
    choose(initial);
}
