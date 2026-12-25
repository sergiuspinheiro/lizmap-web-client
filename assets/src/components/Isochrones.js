/**
 * @module components/Isochrones.js
 * @name Isochrones
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { mainLizmap } from '../modules/Globals.js';
import { MAX_AREAS, MAX_MINUTES, MODES, parseMinutes, startPlace } from '../modules/Isochrones.js';
import { Utils } from '../modules/Utils.js';
import { html, render } from 'lit-html';
import Feature from 'ol/Feature.js';
import GeoJSON from 'ol/format/GeoJSON.js';
import Point from 'ol/geom/Point.js';
import VectorLayer from 'ol/layer/Vector.js';
import VectorSource from 'ol/source/Vector.js';
import { transform } from 'ol/proj.js';
import { getArea } from 'ol/sphere.js';
import { Circle as CircleStyle, Fill, Stroke, Style } from 'ol/style.js';

/** Colors of the areas, the smallest first: readable without distinguishing red and green */
const COLORS = ['8, 48, 107', '33, 113, 181', '107, 174, 214', '158, 202, 225'];

/**
 * Areas reached from the place drawn in the overlay analysis, on foot, by
 * bicycle or by car, which can be used as the area of the analysis.
 * @class
 * @name Isochrones
 * @augments HTMLElement
 */
export default class Isochrones extends HTMLElement {
    constructor() {
        super();
        /** @type {Function} gives the geometries drawn, as GeoJSON in EPSG:4326 */
        this.drawnGeometries = () => [];
        /** @type {Function} analyses an area, a geometry in the map projection */
        this.analyseArea = () => {};
        this._mode = MODES[0];
        this._minutes = '5, 10, 15';
        this._loading = false;
        this._error = null;
        this._result = null;
        this._runKey = null;
        // The starting place, and the drawing made of the area analysed, which is not another place
        this._start = null;
        this._areaKey = null;
    }

    connectedCallback() {
        this._layer = new VectorLayer({
            source: new VectorSource(),
            style: feature => feature.get('style'),
        });
        mainLizmap.map.addToolLayer(this._layer);
        this.refresh();
    }

    disconnectedCallback() {
        mainLizmap.map.removeToolLayer(this._layer);
    }

    /**
     * Show or hide the areas on the map
     * @param {boolean} visible - visible or not
     */
    setVisible(visible) {
        this._layer?.setVisible(visible);
    }

    /** Remove the areas */
    clear() {
        this._result = null;
        this._error = null;
        this._runKey = null;
        this._start = null;
        this._areaKey = null;
        this._layer.getSource().clear();
        this.refresh();
    }

    /**
     * The starting place: the one drawn, or the one of the area analysed
     * @returns {?Array<number>} its coordinates in EPSG:4326
     */
    get _place() {
        const geometries = this.drawnGeometries();
        return this._areaKey !== null && this._areaKey === JSON.stringify(geometries) ? this._start : startPlace(geometries);
    }

    _paramsKey() {
        return JSON.stringify([this._place, this._mode, parseMinutes(this._minutes)]);
    }

    /**
     * Ask for the areas
     * @returns {Promise<void>}
     */
    async run() {
        if (this._loading) {
            return;
        }
        const place = this._place;
        const minutes = parseMinutes(this._minutes);
        if (!place || !minutes) {
            this._error = lizDict[place ? 'isochrones.error.minutes' : 'isochrones.error.place']
                .replace('%n', MAX_AREAS).replace('%m', MAX_MINUTES);
            this.refresh();
            return;
        }
        const key = this._paramsKey();
        this._loading = true;
        this._error = null;
        this.refresh();
        try {
            const response = await fetch(this.getAttribute('url'), {
                method: 'POST',
                body: new URLSearchParams({
                    ...globalThis.lizUrls.params,
                    lon: String(place[0]),
                    lat: String(place[1]),
                    mode: this._mode,
                    minutes: minutes.join(','),
                }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !Array.isArray(data.areas)) {
                console.error('Areas reached', response.status, data);
                throw new Error(lizDict['isochrones.error.' + data.reason] || lizDict['isochrones.error.error']);
            }
            this._start = place;
            this._runKey = key;
            this._showOnMap(data, place);
        } catch (error) {
            this._result = null;
            this._layer.getSource().clear();
            // A network error has nothing to say to the user
            this._error = error instanceof TypeError ? lizDict['isochrones.error.error'] : error.message;
        }
        this._loading = false;
        this.refresh();
    }

    _showOnMap(data, place) {
        const source = this._layer.getSource();
        const format = new GeoJSON();
        source.clear();
        const areas = data.areas.map((area, index) => {
            const geometry = format.readGeometry(area.geometry, {
                dataProjection: 'EPSG:4326', featureProjection: mainLizmap.projection,
            });
            const color = COLORS[index];
            const feature = new Feature({ geometry });
            feature.set('style', new Style({
                fill: new Fill({ color: `rgba(${color}, 0.2)` }),
                stroke: new Stroke({ color: `rgb(${color})`, width: 2 }),
                // The smallest area over the other ones
                zIndex: data.areas.length - index,
            }));
            source.addFeature(feature);
            return { ...area, geometry, geojson: area.geometry, color, size: getArea(geometry, { projection: mainLizmap.projection }) };
        });
        const start = new Feature({ geometry: new Point(transform(place, 'EPSG:4326', mainLizmap.projection)) });
        start.set('style', new Style({
            image: new CircleStyle({ radius: 7, fill: new Fill({ color: '#ff8c00' }), stroke: new Stroke({ color: '#fff', width: 2 }) }),
            zIndex: 10,
        }));
        source.addFeature(start);
        this._result = { areas, attribution: data.attribution, mode: this._mode };
        mainLizmap.map.getView().fit(source.getExtent(), { maxZoom: 17, padding: this._mapPadding() });
    }

    /**
     * The margins which keep the areas out of the panels over the map
     * @returns {Array<number>} top, right, bottom and left, in pixels
     */
    _mapPadding() {
        const map = mainLizmap.map.getTargetElement().getBoundingClientRect();
        const covered = side => {
            const panel = document.getElementById(side === 'left' ? 'dock' : 'right-dock')?.getBoundingClientRect();
            if (!panel?.width) {
                return 0;
            }
            return Math.max(0, side === 'left' ? panel.right - map.left : map.right - panel.left);
        };
        const left = covered('left');
        const right = covered('right');
        // On a small screen, the panels cover the map: nothing to avoid
        return map.width - left - right < 200 ? [40, 40, 40, 40] : [40, right + 40, 40, left + 40];
    }

    _analyse(area) {
        const place = this._start;
        this.analyseArea(area.geometry.clone());
        // The place stays the same: the drawing is now the area
        this._start = place;
        this._areaKey = JSON.stringify(this.drawnGeometries());
        this.refresh();
    }

    /** The areas as a GeoJSON file */
    exportGeoJson() {
        const { areas, mode, attribution } = this._result;
        Utils.downloadFileFromString(JSON.stringify({
            type: 'FeatureCollection',
            // The largest first: the other ones are drawn over it
            features: areas.toReversed().map(area => ({
                type: 'Feature', geometry: area.geojson, properties: { minutes: area.minutes, mode, attribution },
            })),
        }), 'application/geo+json', 'isochrones.geojson');
    }

    _resultTemplate() {
        const result = this._result;
        if (!result) {
            return '';
        }
        const size = value => value >= 1e6
            ? `${(value / 1e6).toLocaleString(undefined, { maximumFractionDigits: 1 })} km²`
            : `${(value / 1e4).toLocaleString(undefined, { maximumFractionDigits: 1 })} ha`;
        return html`<div class="isochrones-result">
            ${this._runKey !== this._paramsKey() ? html`<p class="overlay-stale">${lizDict['isochrones.stale']}</p>` : ''}
            <ul class="isochrones-areas">${result.areas.map(area => html`<li>
                <span class="isochrones-color" style="background: rgb(${area.color})"></span>
                <span class="isochrones-label">${lizDict['isochrones.area'].replace('%s', area.minutes)}
                    <small>${size(area.size)}</small></span>
                <button type="button" class="btn btn-sm isochrones-analyse" @click=${() => this._analyse(area)}>
                    ${lizDict['isochrones.analyse']}</button>
            </li>`)}</ul>
            <button type="button" class="btn btn-sm isochrones-export" @click=${() => this.exportGeoJson()}>GeoJSON</button>
            <p class="overlay-note">${lizDict['isochrones.note']}</p>
            <p class="overlay-note">${result.attribution}</p>
        </div>`;
    }

    /** Show the panel again, e.g. after a change of the drawing */
    refresh() {
        render(html`
            <p class="overlay-note">${lizDict['isochrones.help']}</p>
            <div class="btn-group isochrones-modes" role="group" aria-label="${lizDict['isochrones.mode']}">
                ${MODES.map(mode => html`<button type="button" class="btn btn-sm ${mode === this._mode ? 'btn-primary active' : ''}"
                    aria-pressed="${mode === this._mode}" @click=${() => { this._mode = mode; this.refresh(); }}>
                    ${lizDict['isochrones.mode.' + mode]}</button>`)}
            </div>
            <label class="isochrones-field">${lizDict['isochrones.minutes'].replace('%n', MAX_AREAS)}
                <input type="text" maxlength="40" class="form-control form-control-sm isochrones-minutes" .value=${this._minutes}
                    @change=${(e) => { this._minutes = e.target.value; this.refresh(); }}
                    @keydown=${(e) => { if (e.key === 'Enter') { this._minutes = e.target.value; this.run(); } }}></label>
            <button type="button" class="btn btn-sm btn-primary isochrones-run" ?disabled=${this._loading}
                @click=${() => this.run()}>${lizDict['isochrones.run']}</button>
            ${this._loading ? html`<p class="catalog-loading">${lizDict['isochrones.running']}</p>` : ''}
            ${this._error ? html`<div class="catalog-error" role="alert"><p>${this._error}</p></div>` : ''}
            ${this._resultTemplate()}`, this);
    }
}

if (!customElements.get('lizmap-isochrones')) {
    customElements.define('lizmap-isochrones', Isochrones);
}
