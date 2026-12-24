/**
 * @module components/NeighbourList.js
 * @name NeighbourList
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { mainLizmap } from '../modules/Globals.js';
import { featureIds, listColumns, neighbourTable } from '../modules/NeighbourList.js';
import { toCsv } from '../modules/utils/Csv.js';
import { Utils } from '../modules/Utils.js';
import { html, render } from 'lit-html';
import GeoJSON from 'ol/format/GeoJSON.js';
import VectorLayer from 'ol/layer/Vector.js';
import VectorSource from 'ol/source/Vector.js';
import { Circle as CircleStyle, Fill, Stroke, Style } from 'ol/style.js';

/** Maximum distance, in meters: the one of the server */
const MAX_DISTANCE = 5000;

/** Maximum number of features selected used as the starting place */
const MAX_SELECTED = 50;

/** Style of the window to print */
const PRINT_STYLE = `
    body { font: 10pt sans-serif; margin: 1.5cm; color: #000; }
    h1 { font-size: 15pt; margin: 0 0 0.5em; }
    p { margin: 0.2em 0; }
    table { border-collapse: collapse; width: 100%; margin: 1em 0; }
    th, td { border: 1px solid #999; padding: 3px 6px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    @media print { body { margin: 0; } }
`;

/**
 * List of neighbours: the features of a layer up to a distance of the place
 * drawn in the overlay analysis, to print or in CSV.
 * @class
 * @name NeighbourList
 * @augments HTMLElement
 */
export default class NeighbourList extends HTMLElement {
    constructor() {
        super();
        /** @type {Array<{name: string, title: string, geometryType: string}>} the layers of the map */
        this.layers = [];
        /** @type {Function} gives the geometries drawn, as GeoJSON in EPSG:4326 */
        this.drawnGeometries = () => [];
        this._layerName = null;
        this._distance = 50;
        this._whole = true;
        this._loading = false;
        this._error = null;
        this._result = null;
        this._runKey = null;
        this._columns = [];
    }

    connectedCallback() {
        const style = (color, width) => {
            const stroke = new Stroke({ color, width });
            const fill = new Fill({ color: color.replace(', 1)', ', 0.15)') });
            return new Style({ stroke, fill, image: new CircleStyle({ radius: 6, stroke, fill }) });
        };
        const styles = { own: style('rgba(200, 30, 30, 1)', 3), neighbour: style('rgba(25, 45, 160, 1)', 2), current: style('rgba(255, 140, 0, 1)', 4) };
        this._layer = new VectorLayer({
            source: new VectorSource(),
            style: feature => styles[feature.get('kind')],
        });
        mainLizmap.map.addToolLayer(this._layer);

        this._onSelection = () => this.refresh();
        mainLizmap.state.layersAndGroupsCollection.addListener(this._onSelection, 'layer.selection.changed');
        this.refresh();
    }

    disconnectedCallback() {
        mainLizmap.state.layersAndGroupsCollection.removeListener(this._onSelection, 'layer.selection.changed');
        mainLizmap.map.removeToolLayer(this._layer);
    }

    /**
     * Show or hide the neighbours on the map
     * @param {boolean} visible - visible or not
     */
    setVisible(visible) {
        this._layer?.setVisible(visible);
    }

    /** Remove the list */
    clear() {
        this._result = null;
        this._error = null;
        this._runKey = null;
        this._layer.getSource().clear();
        this.refresh();
    }

    /**
     * The layer chosen; at first the one with selected features, else the first polygon layer
     * @returns {string|undefined} its name
     */
    get _currentLayer() {
        return this._layerName
            ?? this.layers.find(layer => this._selectedIds(layer.name).length)?.name
            ?? this.layers.find(layer => layer.geometryType === 'polygon')?.name
            ?? this.layers[0]?.name;
    }

    _selectedIds(name) {
        return mainLizmap.state.layersAndGroupsCollection.getLayerByName(name).selectedFeatures;
    }

    _paramsKey() {
        return JSON.stringify([this.drawnGeometries(), this._currentLayer, this._distance, this._whole]);
    }

    /**
     * Start from the features selected in the map: their geometries are added to the drawing
     * @returns {Promise<void>}
     */
    async useSelection() {
        const name = this._currentLayer;
        const ids = this._selectedIds(name).slice(0, MAX_SELECTED);
        const layerConfig = mainLizmap.state.layersAndGroupsCollection.getLayerByName(name).layerConfig;
        const typeName = (layerConfig.shortname || layerConfig.typename || name).replaceAll(' ', '_');
        this._error = null;
        try {
            const data = await mainLizmap.wfs.getFeature({ TYPENAME: typeName, FEATUREID: featureIds(typeName, ids) });
            const features = new GeoJSON().readFeatures(data, {
                dataProjection: 'EPSG:4326',
                featureProjection: mainLizmap.projection,
            }).filter(feature => feature.getGeometry());
            if (!features.length) {
                throw new Error('No geometry in the answer');
            }
            // Only the geometries: an id or an attribute must not go to the drawing
            mainLizmap.digitizing.addGeometries(features.map(feature => feature.getGeometry()));
            this._layerName = name;
        } catch (error) {
            console.error('List of neighbours: selection', error);
            this._error = lizDict['neighbours.selection.error'];
        }
        this.refresh();
    }

    /**
     * Ask for the neighbours
     * @returns {Promise<void>}
     */
    async run() {
        if (this._loading) {
            return;
        }
        const geometries = this.drawnGeometries();
        if (!geometries.length) {
            this._error = lizDict['overlay.error.nogeometry'];
            this.refresh();
            return;
        }
        const key = this._paramsKey();
        const layer = this._currentLayer;
        this._loading = true;
        this._error = null;
        this.refresh();
        try {
            const result = await Utils.fetchJSON(this.getAttribute('url'), {
                method: 'POST',
                body: new URLSearchParams({
                    ...globalThis.lizUrls.params,
                    geometries: JSON.stringify(geometries),
                    layer,
                    distance: String(this._distance),
                    whole: this._whole ? '1' : '0',
                }),
            });
            if (result.status !== 'ok') {
                throw new Error(lizDict['overlay.status.' + result.status] || lizDict['overlay.status.error']);
            }
            this._result = result;
            this._runKey = key;
            this._columns = listColumns(result.fields, this._columns);
            this._showOnMap();
        } catch (error) {
            console.error('List of neighbours', error);
            this._result = null;
            this._layer.getSource().clear();
            if (error.statusCode === 429) {
                this._error = lizDict['neighbours.error.busy'];
            } else {
                // An HTTP error has nothing to say to the user, an error of the layer does
                this._error = error.statusCode || !error.message ? lizDict['overlay.status.error'] : error.message;
            }
        }
        this._loading = false;
        this.refresh();
    }

    _showOnMap() {
        const source = this._layer.getSource();
        const format = new GeoJSON();
        source.clear();
        this._olFeatures = this._result.features.map(item => {
            if (!item.geometry) {
                return null;
            }
            const feature = format.readFeature({ type: 'Feature', geometry: item.geometry, properties: {} }, {
                dataProjection: 'EPSG:4326', featureProjection: mainLizmap.projection,
            });
            feature.set('kind', item.own ? 'own' : 'neighbour');
            source.addFeature(feature);
            return feature;
        });
        if (!source.isEmpty()) {
            mainLizmap.map.getView().fit(source.getExtent(), { maxZoom: 19, padding: [40, 40, 40, 40] });
        }
    }

    _zoom(item) {
        const current = this._olFeatures[this._result.features.indexOf(item)];
        if (!current) {
            return;
        }
        this._olFeatures.forEach(feature => {
            if (feature?.get('kind') === 'current') {
                feature.set('kind', 'neighbour');
            }
        });
        current.set('kind', 'current');
        mainLizmap.map.getView().fit(current.getGeometry().getExtent(), { maxZoom: 19, padding: [80, 80, 80, 80] });
    }

    _table() {
        return neighbourTable(this._result, this._columns, lizDict['neighbours.column.distance']);
    }

    /** The list as a CSV file, one row by neighbour */
    exportCsv() {
        const table = this._table();
        Utils.downloadFileFromString(toCsv([table.header, ...table.rows]), 'text/csv;charset=utf-8', 'vizinhos.csv');
    }

    _countText(table) {
        return lizDict['neighbours.count']
            .replace('%n', table.rows.length + (this._result.truncated ? '+' : ''))
            .replace('%d', this._result.distance.toLocaleString());
    }

    /** Open the list in a window to print it, or to save it as a PDF */
    print() {
        const target = window.open('', '_blank');
        if (!target) {
            this._error = lizDict['neighbours.print.blocked'];
            this.refresh();
            return;
        }
        this._error = null;
        const result = this._result;
        const table = this._table();
        const own = result.features.filter(feature => feature.own);
        const fields = result.fields.filter(field => this._columns.includes(field.name));
        target.document.title = lizDict['neighbours.title'];
        const style = target.document.createElement('style');
        style.textContent = PRINT_STYLE;
        target.document.head.append(style);
        render(html`
            <h1>${lizDict['neighbours.title']}</h1>
            <p><b>${lizDict['neighbours.report.map']}:</b> ${result.map}</p>
            <p><b>${lizDict['neighbours.report.layer']}:</b> ${result.title}</p>
            <p><b>${lizDict['neighbours.report.date']}:</b> ${new Date().toLocaleString()}</p>
            ${own.map(feature => html`<p><b>${lizDict['neighbours.origin'].replace('%s', '')}</b>
                ${fields.map(field => field.alias + ': ' + (feature.properties[field.name] ?? '')).join(' · ')}</p>`)}
            <p><b>${this._countText(table)}</b></p>
            ${result.truncated ? html`<p>${this._truncatedText(table)}</p>` : ''}
            <table>
                <thead><tr><th>#</th>${table.header.map(title => html`<th>${title}</th>`)}</tr></thead>
                <tbody>${table.rows.map((row, index) => html`<tr><td>${index + 1}</td>${row.map(value =>
                    html`<td>${typeof value === 'number' ? value.toLocaleString() : value}</td>`)}</tr>`)}</tbody>
            </table>
            <p>${lizDict['neighbours.privacy']}</p>`, target.document.body);
        target.focus();
        // After the layout of the new window
        target.setTimeout(() => target.print(), 200);
        this.refresh();
    }

    _truncatedText(table) {
        return lizDict['neighbours.truncated'].replace('%s', table.rows.length);
    }

    _resultTemplate() {
        const result = this._result;
        if (!result) {
            return '';
        }
        const table = this._table();
        const neighbours = result.features.filter(feature => !feature.own);
        const own = result.features.length - neighbours.length;
        return html`<div class="neighbours-result">
            ${this._runKey !== this._paramsKey() ? html`<p class="overlay-stale">${lizDict['neighbours.stale']}</p>` : ''}
            <p><b>${this._countText(table)}</b><br>${own
                ? lizDict['neighbours.origin'].replace('%s', own)
                : lizDict['neighbours.origin.none']}</p>
            ${result.truncated ? html`<p class="overlay-stale">${this._truncatedText(table)}</p>` : ''}
            ${neighbours.length ? html`
                <div class="overlay-actions">
                    <button type="button" class="btn btn-sm neighbours-print" @click=${() => this.print()}>${lizDict['neighbours.print']}</button>
                    <button type="button" class="btn btn-sm neighbours-csv" @click=${() => this.exportCsv()}>${lizDict['neighbours.csv']}</button>
                </div>
                <details class="neighbours-columns"><summary>${lizDict['neighbours.columns']} (${this._columns.length}/${result.fields.length})</summary>
                    ${result.fields.map(field => html`<label><input type="checkbox" .checked=${this._columns.includes(field.name)}
                        @change=${(e) => this._toggleColumn(field.name, e.target.checked)}> ${field.alias}</label>`)}</details>
                <div class="neighbours-table"><table class="table table-sm table-striped">
                    <thead><tr><th></th>${table.header.map(title => html`<th>${title}</th>`)}</tr></thead>
                    <tbody>${table.rows.map((row, index) => html`<tr>
                        <td><button type="button" class="btn btn-sm" title="${lizDict['neighbours.zoom']}" aria-label="${lizDict['neighbours.zoom']}"
                            @click=${() => this._zoom(neighbours[index])}><i class="icon-zoom-in"></i></button></td>
                        ${row.map(value => html`<td>${typeof value === 'number' ? value.toLocaleString() : value}</td>`)}</tr>`)}</tbody>
                </table></div>
                <p class="overlay-note">${lizDict['neighbours.privacy']}</p>` : html`<p>${lizDict['neighbours.none']}</p>`}
        </div>`;
    }

    _toggleColumn(name, checked) {
        this._columns = this._result.fields.map(field => field.name)
            .filter(field => field === name ? checked : this._columns.includes(field));
        this.refresh();
    }

    /** Update the panel, e.g. when the drawing changed */
    refresh() {
        if (!this.isConnected) {
            return;
        }
        const current = this._currentLayer;
        const selected = current ? this._selectedIds(current).length : 0;
        render(html`
            <p class="overlay-help">${lizDict['neighbours.help']}</p>
            <label class="neighbours-field">${lizDict['neighbours.layer']}
                <select class="form-select form-select-sm" @change=${(e) => { this._layerName = e.target.value; this.refresh(); }}>
                    ${this.layers.map(layer => html`<option value=${layer.name} .selected=${layer.name === current}>${layer.title}</option>`)}
                </select></label>
            ${selected ? html`<button type="button" class="btn btn-sm neighbours-selection" @click=${() => this.useSelection()}>
                ${lizDict['neighbours.selection'].replace('%s', selected)}</button>` : ''}
            <label class="neighbours-field">${lizDict['neighbours.distance']}
                <input type="number" min="0" max=${MAX_DISTANCE} step="1" class="form-control form-control-sm" .value=${String(this._distance)}
                    @change=${(e) => { this._distance = Math.max(0, Math.min(MAX_DISTANCE, Number(e.target.value) || 0)); this.refresh(); }}></label>
            <label class="neighbours-whole"><input type="checkbox" .checked=${this._whole}
                @change=${(e) => { this._whole = e.target.checked; this.refresh(); }}> ${lizDict['neighbours.whole']}</label>
            <button type="button" class="btn btn-sm btn-primary neighbours-run" ?disabled=${this._loading || !current}
                @click=${() => this.run()}>${lizDict['neighbours.run']}</button>
            ${this._loading ? html`<p class="catalog-loading">${lizDict['neighbours.running']}</p>` : ''}
            ${this._error ? html`<div class="catalog-error"><p>${this._error}</p></div>` : ''}
            ${this._resultTemplate()}`, this);
    }
}

if (!customElements.get('lizmap-neighbour-list')) {
    customElements.define('lizmap-neighbour-list', NeighbourList);
}
