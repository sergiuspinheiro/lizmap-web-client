/**
 * @module components/OverlayAnalysis.js
 * @name OverlayAnalysis
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { mainLizmap, mainEventDispatcher } from '../modules/Globals.js';
import { html, render } from 'lit-html';
import GeoJSON from 'ol/format/GeoJSON.js';
import VectorLayer from 'ol/layer/Vector.js';
import VectorSource from 'ol/source/Vector.js';
import { Circle as CircleGeometry } from 'ol/geom.js';
import { fromCircle } from 'ol/geom/Polygon.js';
import { transformExtent } from 'ol/proj.js';
import WKT from 'ol/format/WKT.js';
import { Utils } from '../modules/Utils.js';
import { toCsv } from '../modules/utils/Csv.js';
import './NeighbourList.js';
import './Isochrones.js';
import { getPrintLayersParameters } from '../modules/PrintLayers.js';
import { Circle as CircleStyle, Fill, Stroke, Style } from 'ol/style.js';

/** Number of attributes shown on a result card */
const CARD_FIELDS = 6;

/** Formats of the export, made in the browser or on the server (GDAL) */
const EXPORT_FORMATS = [
    { id: 'xlsx', label: 'Excel', server: true },
    { id: 'csv', label: 'CSV' },
    { id: 'geojson', label: 'GeoJSON' },
    { id: 'gpkg', label: 'GeoPackage', server: true },
    { id: 'shp', label: 'Shapefile (ZIP)', server: true },
    { id: 'kml', label: 'KML', server: true },
    { id: 'pdf', label: 'PDF', template: true },
];

/** Title of the print layout of the QGIS project used for the PDF report */
const PDF_TEMPLATE = 'analise_sobreposicoes';

/**
 * Overlay analysis: draw or import an area, choose the layers, list the
 * features intersected with their area and the share of the area they cover,
 * and analyse them with the AI assistant.
 * @class
 * @name OverlayAnalysis
 * @augments HTMLElement
 */
export default class OverlayAnalysis extends HTMLElement {
    constructor() {
        super();
        this._buffer = 0;
        this._selected = new Set();
        this._collapsed = new Set();
        this._loading = false;
        this._error = null;
        this._result = null;
        this._showArea = true;
        this._question = '';
        this._ai = { loading: false, data: null, error: null };
        this._table = { layer: null, sort: null, desc: false, filter: '' };
        this._geometries = 0;
        // Sections of the panel opened, the steps of the analysis
        this._sections = new Set(['area', 'themes']);
        // The parameters of the last analysis, to know if its results are out of date
        this._runKey = null;
        // The features of the results shown on the map, by key: layer name and index
        this._shown = new Map();
        this._exporting = false;
        this._exportError = null;
    }

    connectedCallback() {
        this._tree = this._layerTree();
        // Every layer is chosen at first
        this._leaves(this._tree).forEach(item => this._selected.add(item.name));

        this._dockHandler = (e) => {
            // The draw tool (left bar) or another tool closed: the analysis gets the drawing back
            if (e.type === 'minidockclosed') {
                setTimeout(() => this._ensureContext(), 0);
                return;
            }
            if (e.id !== 'overlay') {
                return;
            }
            const digitizing = mainLizmap.digitizing;
            if (e.type === 'rightdockopened' || e.type === 'dockopened') {
                digitizing.context = 'overlay';
                digitizing.singlePartGeometry = false;
                digitizing.toggleVisibility(true);
                this._areaLayer.setVisible(this._showArea);
                this._featuresLayer.setVisible(true);
                this._neighbours?.setVisible(true);
                this._isochrones?.setVisible(true);
            } else {
                digitizing.toolSelected = 'deactivate';
                digitizing.toggleVisibility(false);
                this._areaLayer.setVisible(false);
                this._featuresLayer.setVisible(false);
                this._neighbours?.setVisible(false);
                this._isochrones?.setVisible(false);
            }
        };
        lizMap.events.on({
            rightdockopened: this._dockHandler,
            rightdockclosed: this._dockHandler,
            dockopened: this._dockHandler,
            dockclosed: this._dockHandler,
            minidockclosed: this._dockHandler,
        });

        // The area analysed (with its buffer), on the map
        this._areaLayer = new VectorLayer({
            source: new VectorSource(),
            style: new Style({
                fill: new Fill({ color: 'rgba(255, 140, 0, 0.15)' }),
                stroke: new Stroke({ color: 'rgba(255, 140, 0, 1)', width: 2, lineDash: [6, 4] }),
            }),
        });
        mainLizmap.map.addToolLayer(this._areaLayer);

        // The intersections chosen in the results, on the map, over the area
        const stroke = new Stroke({ color: 'rgba(25, 45, 160, 1)', width: 2.5 });
        const fill = new Fill({ color: 'rgba(25, 45, 160, 0.2)' });
        this._featuresLayer = new VectorLayer({
            source: new VectorSource(),
            style: new Style({ fill, stroke, image: new CircleStyle({ radius: 6, fill, stroke }) }),
        });
        mainLizmap.map.addToolLayer(this._featuresLayer);

        this._drawnHandler = (event) => {
            this._geometries = this._drawnGeometries().length;
            // A geometry drawn: stop drawing, so that the map can be moved again
            if (event?.type === 'digitizing.featureDrawn' && mainLizmap.digitizing?.context === 'overlay') {
                setTimeout(() => { mainLizmap.digitizing.toolSelected = 'deactivate'; }, 0);
            }
            this._render();
        };
        this._eventTypes = ['digitizing.featureDrawn', 'digitizing.editionEnds', 'digitizing.erase', 'digitizing.erase.all'];
        mainEventDispatcher.addListener(this._drawnHandler, this._eventTypes);
        // Another tool may have taken the drawing: take it back when the panel is used
        this._pointerHandler = () => this._ensureContext();
        this.addEventListener('pointerdown', this._pointerHandler, true);
        this._render();
    }

    /**
     * The drawing (digitizing) is shared by several tools, each with its own
     * context. When another tool took it while the panel was open, the
     * geometries of the analysis are kept aside by the digitizing: give the
     * context back to the analysis, which shows them again.
     */
    _ensureContext() {
        const digitizing = mainLizmap.digitizing;
        if (!digitizing || digitizing.context === 'overlay' || this.offsetParent === null) {
            return;
        }
        console.warn('Overlay analysis: the drawing was used by "' + digitizing.context + '", taken back');
        digitizing.context = 'overlay';
        digitizing.singlePartGeometry = false;
        digitizing.toggleVisibility(true);
        this._geometries = this._drawnGeometries().length;
    }

    disconnectedCallback() {
        lizMap.events.off({
            rightdockopened: this._dockHandler,
            rightdockclosed: this._dockHandler,
            dockopened: this._dockHandler,
            dockclosed: this._dockHandler,
            minidockclosed: this._dockHandler,
        });
        mainEventDispatcher.removeListener(this._drawnHandler, this._eventTypes);
        this.removeEventListener('pointerdown', this._pointerHandler, true);
    }

    /**
     * The layers of the map having geometries, in the layer tree
     * @returns {{name: string, title: string, children: Array}} the root of the tree
     */
    _layerTree() {
        const walk = (item) => {
            if (item.type === 'group') {
                const children = item.children.map(walk).filter(Boolean);
                return children.length ? { name: item.name, title: item.layerConfig?.title || item.wmsTitle || item.name, children } : null;
            }
            const geometryType = item.layerConfig?.geometryType;
            if (!['point', 'line', 'polygon'].includes(geometryType)) {
                return null;
            }
            return { name: item.name, title: item.layerConfig?.title || item.wmsTitle || item.name, geometryType };
        };
        return walk(mainLizmap.state.layerTree) || { name: '', title: '', children: [] };
    }

    /**
     * @param {object} node - a node of the tree
     * @returns {Array<object>} its layers
     */
    _leaves(node) {
        return node.children ? node.children.flatMap(child => this._leaves(child)) : [node];
    }

    /**
     * @returns {Array<object>} the geometries drawn or imported, as GeoJSON in EPSG:4326
     */
    _drawnGeometries() {
        const format = new GeoJSON();
        const features = mainLizmap.digitizing?.context === 'overlay' ? (mainLizmap.digitizing.featureDrawn || []) : [];
        return features.map(feature => {
            let geometry = feature.getGeometry();
            if (geometry instanceof CircleGeometry) {
                geometry = fromCircle(geometry, 64);
            }
            return format.writeGeometryObject(geometry, {
                featureProjection: mainLizmap.projection,
                dataProjection: 'EPSG:4326',
                decimals: 7,
            });
        });
    }

    async _post(url, extra) {
        const params = new URLSearchParams({
            ...globalThis.lizUrls.params,
            geometries: JSON.stringify(this._drawnGeometries()),
            buffer: String(this._buffer || 0),
            layers: JSON.stringify(this._leaves(this._tree).map(item => item.name).filter(name => this._selected.has(name))),
            ...extra,
        });
        const response = await fetch(url, { method: 'POST', body: params });
        const text = await response.text();
        let data = {};
        try {
            data = JSON.parse(text);
        } catch {
            // Not a JSON answer, e.g. an error page of the server
            console.error('Overlay analysis: answer of the server', response.status, text.slice(0, 2000));
            data = { error: response.ok ? lizDict['overlay.error.answer'] : '' };
            if (response.ok) {
                const error = new Error(data.error);
                error.reason = 'error';
                throw error;
            }
        }
        if (!response.ok) {
            const error = new Error(data.error || response.statusText);
            error.reason = data.reason || ({ 504: 'timeout', 429: 'busy', 503: 'busy', 401: 'login' })[response.status] || 'error';
            throw error;
        }
        return data;
    }

    async _getJson(url, params) {
        const response = await fetch(url + (url.includes('?') ? '&' : '?') + new URLSearchParams(params));
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const error = new Error(data.error || response.statusText);
            error.reason = data.reason || ({ 504: 'timeout', 429: 'busy', 503: 'busy', 401: 'login' })[response.status] || 'error';
            throw error;
        }
        return data;
    }

    /**
     * Intersect the area with the layers chosen
     * @returns {Promise<void>}
     */
    async run() {
        if (this._loading) {
            return;
        }
        this._ensureContext();
        this._error = null;
        if (this._drawnGeometries().length === 0) {
            this._error = lizDict['overlay.error.nogeometry'];
            this._render();
            return;
        }
        if (this._selected.size === 0) {
            this._error = lizDict['overlay.error.nolayer'];
            this._render();
            return;
        }
        this._loading = true;
        this._ai = { loading: false, data: null, error: null };
        this._render();
        try {
            const result = await this._post(this.getAttribute('url'));
            if (!result?.area || !Array.isArray(result.layers)) {
                console.error('Overlay analysis: unexpected answer', result);
                throw new Error(lizDict['overlay.error.answer']);
            }
            this._clearShown();
            this._result = result;
            this._runKey = this._paramsKey();
            this._showResultArea();
            // The area and the themes are done: show the results
            this._sections = new Set(['results']);
        } catch (error) {
            console.error(error);
            this._error = error.message || lizDict['overlay.error.answer'];
            this._result = null;
        }
        this._loading = false;
        this._render();
    }

    /**
     * Ask the AI assistant about the area
     * @returns {Promise<void>}
     */
    async analyse() {
        if (this._ai.loading || !this._result) {
            return;
        }
        this._ai = { loading: true, data: null, error: null };
        this._render();
        try {
            let data = await this._post(this.getAttribute('ai-url'), { q: this._question.trim(), async: '1' });
            // Answered in the background: ask for the answer until it is ready
            const started = Date.now();
            while (data.job && this.getAttribute('ai-job-url')) {
                const job = data.job;
                await new Promise(resolve => setTimeout(resolve, 4000));
                this._ai.elapsed = Math.round((Date.now() - started) / 1000);
                this._render();
                data = await this._getJson(this.getAttribute('ai-job-url'), { id: job });
                if (data.state === 'running') {
                    if (Date.now() - started > 8 * 60 * 1000) {
                        const error = new Error('timeout');
                        error.reason = 'timeout';
                        throw error;
                    }
                    data = { job };
                }
            }
            this._ai.data = data;
        } catch (error) {
            this._ai.error = error;
        }
        this._ai.loading = false;
        this._render();
    }

    clear() {
        // Erase the geometries of the analysis, not the ones of another tool
        this._ensureContext();
        this._result = null;
        this._error = null;
        this._ai = { loading: false, data: null, error: null };
        this._areaLayer.getSource().clear();
        this._clearShown();
        this._neighbours?.clear();
        this._isochrones?.clear();
        mainLizmap.digitizing.eraseAll?.();
        this._geometries = 0;
        this._runKey = null;
        // These tools stay open: another place is often drawn after
        this._sections = new Set(['area', 'themes', ...['neighbours', 'isochrones'].filter(id => this._sections.has(id))]);
        this._render();
    }

    /**
     * The parameters of the analysis: area, buffer and themes
     * @returns {string} a key, the same for the same parameters
     */
    _paramsKey() {
        return JSON.stringify([
            this._drawnGeometries(),
            this._buffer || 0,
            this._leaves(this._tree).map(item => item.name).filter(name => this._selected.has(name)),
        ]);
    }

    /**
     * @returns {boolean} the results were computed with other parameters than the current ones
     */
    _isStale() {
        return Boolean(this._result && this._runKey !== null && this._runKey !== this._paramsKey());
    }

    /**
     * Collapsible section of the panel, a Bootstrap accordion item like in the catalog.
     * A closed section is only hidden: its content, the drawing tools, stays in the page.
     * @param {string} id - the section id
     * @param {string} title - the section title
     * @param {string} icon - the icon class
     * @param {string|import('lit-html').TemplateResult} summary - shown in the header, e.g. the parameters chosen
     * @param {import('lit-html').TemplateResult} content - the section content
     * @returns {import('lit-html').TemplateResult} the template
     */
    _sectionTemplate(id, title, icon, summary, content) {
        const open = this._sections.has(id);
        return html`
        <div class="accordion-item overlay-section overlay-section-${id}">
            <h2 class="accordion-header">
                <button type="button" class="accordion-button ${open ? '' : 'collapsed'}" aria-expanded="${open}"
                    aria-controls="overlay-section-${id}" @click=${() => this._toggleSection(id)}>
                    <i class="${icon}"></i>&nbsp;<span class="overlay-section-title">${title}</span>
                    ${summary ? html`<span class="overlay-section-summary">${summary}</span>` : ''}
                </button>
            </h2>
            <div id="overlay-section-${id}" class="accordion-collapse collapse ${open ? 'show' : ''}">
                <div class="accordion-body">${content}</div>
            </div>
        </div>`;
    }

    _toggleSection(id) {
        if (this._sections.has(id)) {
            this._sections.delete(id);
        } else {
            this._sections.add(id);
        }
        this._render();
    }

    _showResultArea() {
        const source = this._areaLayer.getSource();
        source.clear();
        if (!this._result?.area?.geometry) {
            return;
        }
        const feature = new GeoJSON().readFeature(
            { type: 'Feature', geometry: this._result.area.geometry, properties: {} },
            { dataProjection: 'EPSG:4326', featureProjection: mainLizmap.projection },
        );
        source.addFeature(feature);
        this._areaLayer.setVisible(this._showArea);
    }

    /**
     * Zoom to an extent in EPSG:4326
     * @param {number[]} extent - the extent
     */
    zoomTo(extent) {
        if (!Array.isArray(extent)) {
            return;
        }
        let [xmin, ymin, xmax, ymax] = extent.map(Number);
        const margin = 0.0005;
        xmin -= margin; ymin -= margin; xmax += margin; ymax += margin;
        const mapExtent = transformExtent([xmin, ymin, xmax, ymax], 'EPSG:4326', mainLizmap.projection);
        mainLizmap.map.getView().fit(mapExtent, { maxZoom: 19, padding: [40, 40, 40, 40] });
    }

    /**
     * Download a file
     * @param {Blob} blob - the content
     * @param {string} name - the file name
     */
    _download(blob, name) {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }

    /**
     * The results as GeoJSON layers: the area analysed, then a layer by theme
     * with the features found, their attributes (by alias) and measures
     * @returns {Array<{name: string, features: Array<object>}>} the layers
     */
    _exportLayers() {
        const result = this._result;
        const layers = [{
            name: 'area_analisada',
            features: result.area.geometry ? [{
                type: 'Feature',
                geometry: result.area.geometry,
                properties: { area_m2: result.area.area, buffer_m: result.buffer || 0 },
            }] : [],
        }];
        for (const layer of result.layers) {
            if (!layer.features.length) {
                continue;
            }
            layers.push({
                name: layer.title,
                features: layer.features.map(feature => {
                    const properties = {};
                    for (const field of layer.fields) {
                        properties[field.alias] = feature.properties[field.name] ?? null;
                    }
                    properties.area_m2 = feature.area ?? null;
                    properties.percent = feature.percent ?? null;
                    properties.length_m = feature.length ?? null;
                    return { type: 'Feature', geometry: feature.geometry ?? null, properties };
                }),
            });
        }
        return layers;
    }

    /**
     * Export the results
     * @param {string} format - an id of EXPORT_FORMATS
     * @returns {Promise<void>}
     */
    async export(format) {
        if (!this._result || this._exporting) {
            return;
        }
        if (format === 'csv') {
            this.exportCsv();
            return;
        }
        if (format === 'pdf') {
            this.exportPdf();
            return;
        }
        const layers = this._exportLayers();
        if (format === 'geojson') {
            const features = layers.flatMap(layer => layer.features.map(feature => ({
                ...feature, properties: { tema: layer.name, ...feature.properties },
            })));
            this._download(new Blob([JSON.stringify({ type: 'FeatureCollection', features })],
                { type: 'application/geo+json' }), 'analise_sobreposicoes.geojson');
            return;
        }
        this._exporting = true;
        this._exportError = null;
        this._render();
        try {
            const response = await fetch(this.getAttribute('export-url'), {
                method: 'POST',
                body: new URLSearchParams({ ...globalThis.lizUrls.params, format, layers: JSON.stringify(layers) }),
            });
            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                throw new Error(data.error || response.statusText);
            }
            const name = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1]
                || 'analise_sobreposicoes.' + (format === 'shp' ? 'zip' : format);
            this._download(await response.blob(), name);
        } catch (error) {
            console.error('Overlay analysis: export', error);
            this._exportError = lizDict['overlay.export.error'] + ' (' + error.message + ')';
        }
        this._exporting = false;
        this._render();
    }

    /**
     * @returns {object|undefined} the print layout of the report, from the project configuration
     */
    _pdfTemplate() {
        return (mainLizmap.config?.printTemplates || []).find(template => template.title === PDF_TEMPLATE);
    }

    /**
     * The report of the analysis as a PDF file, printed by QGIS Server with the
     * layout PDF_TEMPLATE of the project: the map with the styles of the
     * layers and the area, and the labels titulo, area, data, utilizador,
     * temas and nota filled by the analysis.
     */
    exportPdf() {
        const template = this._pdfTemplate();
        const result = this._result;
        if (!template || !result || this._exporting) {
            return;
        }
        const mapProjection = mainLizmap.config.options.projection.ref;
        const projectProjection = mainLizmap.config.options.qgisProjectProjection?.ref || mapProjection;
        const mapId = 'map0';
        const templateMap = (template.maps || []).find(map => map.id === mapId) || template.maps?.[0];

        // The extent of the area with a margin, with the ratio of the map of the layout
        let [xmin, ymin, xmax, ymax] = transformExtent(result.area.extent.map(Number), 'EPSG:4326', projectProjection);
        let width = Math.max(xmax - xmin, 1);
        let height = Math.max(ymax - ymin, 1);
        xmin -= width * 0.15; xmax += width * 0.15; ymin -= height * 0.15; ymax += height * 0.15;
        width = xmax - xmin;
        height = ymax - ymin;
        const ratio = templateMap?.width && templateMap?.height ? templateMap.width / templateMap.height : 0;
        if (ratio && width / height > ratio) {
            const delta = (width / ratio - height) / 2;
            ymin -= delta; ymax += delta;
        } else if (ratio) {
            const delta = (height * ratio - width) / 2;
            xmin -= delta; xmax += delta;
        }
        let extent = [xmin, ymin, xmax, ymax];
        if (mainLizmap.map.getView().getProjection().getAxisOrientation() === 'neu') {
            extent = [extent[1], extent[0], extent[3], extent[2]];
        }

        const params = {
            SERVICE: 'WMS',
            REQUEST: 'GetPrint',
            VERSION: '1.3.0',
            FORMAT: 'pdf',
            FORMAT_OPTIONS: 'TEXT_RENDER_FORMAT:AlwaysText',
            TRANSPARENT: true,
            CRS: projectProjection,
            DPI: 200,
            TEMPLATE: template.title,
            [mapId + ':EXTENT']: extent.join(','),
        };
        // The layers of the map as the user sees them, with the themes having features
        Object.assign(params, getPrintLayersParameters(mapId, mainLizmap.state.baseLayers.selectedBaseLayer, mainLizmap.state.rootMapGroup));
        const printed = params[mapId + ':LAYERS'] ? params[mapId + ':LAYERS'].split(',') : [];
        const styles = params[mapId + ':LAYERS'] ? params[mapId + ':STYLES'].split(',') : [];
        const opacities = params[mapId + ':LAYERS'] ? params[mapId + ':OPACITIES'].split(',') : [];
        for (const layer of result.layers) {
            if (layer.features.length && !printed.includes(layer.name)) {
                printed.push(layer.name);
                styles.push('');
                opacities.push('255');
            }
        }
        params[mapId + ':LAYERS'] = printed.join(',');
        params[mapId + ':STYLES'] = styles.join(',');
        params[mapId + ':OPACITIES'] = opacities.join(',');

        // The area analysed, and the intersections shown on the map, over the layers
        const wkt = new WKT();
        const geometries = [];
        const symbols = [];
        // The same SLD as the drawings printed by the print tool
        const symbol = (stroke, fill, dash) => `<?xml version="1.0" encoding="UTF-8"?><StyledLayerDescriptor xmlns="http://www.opengis.net/sld"
            xmlns:ogc="http://www.opengis.net/ogc" xmlns:se="http://www.opengis.net/se" version="1.1.0"><UserStyle><FeatureTypeStyle><Rule><PolygonSymbolizer>
            <Stroke><SvgParameter name="stroke">${stroke}</SvgParameter><SvgParameter name="stroke-width">3</SvgParameter>
            ${dash ? '<SvgParameter name="stroke-dasharray">8 4</SvgParameter>' : ''}</Stroke>
            <Fill><SvgParameter name="fill">${fill}</SvgParameter><SvgParameter name="fill-opacity">${fill === 'none' ? 0 : 0.2}</SvgParameter></Fill>
            </PolygonSymbolizer></Rule></FeatureTypeStyle></UserStyle></StyledLayerDescriptor>`.replace(/\s*\n\s*/g, ' ');
        const toWkt = geometry => wkt.writeGeometry(new GeoJSON().readGeometry(geometry, {
            dataProjection: 'EPSG:4326', featureProjection: projectProjection,
        }));
        if (result.area.geometry) {
            geometries.push(toWkt(result.area.geometry));
            symbols.push(symbol('#ff8c00', 'none', true));
        }
        for (const feature of this._shown.values()) {
            geometries.push(wkt.writeGeometry(feature.getGeometry().clone().transform(mainLizmap.projection, projectProjection)));
            symbols.push(symbol('#192da0', '#192da0', false));
        }
        if (geometries.length) {
            params[mapId + ':HIGHLIGHT_GEOM'] = geometries.join(';');
            params[mapId + ':HIGHLIGHT_SYMBOL'] = symbols.join(';');
        }

        // The labels of the layout
        const text = id => document.getElementById(id)?.textContent?.trim() || '';
        const user = [text('info-user-firstname'), text('info-user-lastname')].filter(Boolean).join(' ') || text('info-user-login');
        const found = result.layers.filter(layer => layer.features.length);
        const empty = result.layers.filter(layer => layer.status === 'ok' && !layer.features.length);
        const total = (layer) => layer.features.reduce((sum, feature) => sum + (feature.area || 0), 0);
        const lines = found.map(layer => lizDict['overlay.pdf.theme']
            .replace('%t', layer.title)
            .replace('%n', layer.features.length + (layer.truncated ? '+' : ''))
            .replace('%a', total(layer) ? ' · ' + Math.round(total(layer)).toLocaleString() + ' m²' : ''));
        if (empty.length) {
            lines.push(lizDict['overlay.none.layers'] + ' ' + empty.map(layer => layer.title).join(', '));
        }
        Object.assign(params, {
            titulo: lizDict['overlay.title'],
            area: lizDict['overlay.area.total'] + ': ' + result.area.area.toLocaleString() + ' m²'
                + ' · ' + lizDict['overlay.buffer'] + ': ' + (result.buffer || 0).toLocaleString() + ' m',
            data: new Date().toLocaleString(),
            utilizador: user,
            temas: lines.join('\n') || lizDict['overlay.none'],
            nota: lizDict['overlay.pdf.note'],
        });

        this._exporting = true;
        this._exportError = null;
        this._render();
        Utils.downloadFile(mainLizmap.serviceURL, params, () => {
            this._exporting = false;
            this._render();
        }, (error) => {
            console.error('Overlay analysis: PDF', error);
            this._exporting = false;
            this._exportError = lizDict['overlay.export.error'];
            this._render();
        });
    }

    /**
     * The results as a CSV file
     */
    exportCsv() {
        const rows = [['layer', 'field', 'value', 'feature', 'area_m2', 'percent', 'length_m']];
        for (const layer of this._result?.layers || []) {
            layer.features.forEach((feature, index) => {
                for (const field of layer.fields) {
                    rows.push([layer.title, field.alias, feature.properties[field.name] ?? '', index + 1,
                        feature.area ?? '', feature.percent ?? '', feature.length ?? '']);
                }
            });
        }
        this._download(new Blob([toCsv(rows)], { type: 'text/csv;charset=utf-8' }), 'analise_sobreposicoes.csv');
    }

    _toggle(node, checked) {
        for (const leaf of this._leaves(node)) {
            if (checked) {
                this._selected.add(leaf.name);
            } else {
                this._selected.delete(leaf.name);
            }
        }
        this._render();
    }

    _treeTemplate(node) {
        if (!node.children) {
            return html`<li class="overlay-tree-layer"><label><input type="checkbox" .checked=${this._selected.has(node.name)}
                @change=${(e) => this._toggle(node, e.target.checked)}> <span class="overlay-tree-title">${node.title}</span></label></li>`;
        }
        const leaves = this._leaves(node);
        const count = leaves.filter(leaf => this._selected.has(leaf.name)).length;
        return html`<li class="overlay-tree-group"><details open>
            <summary><label><input type="checkbox" .checked=${count === leaves.length}
                .indeterminate=${count > 0 && count < leaves.length}
                @change=${(e) => this._toggle(node, e.target.checked)}> <span class="overlay-tree-title">${node.title}</span></label>
                <span class="overlay-tree-count">${count}/${leaves.length}</span></summary>
            <ul>${node.children.map(child => this._treeTemplate(child))}</ul>
        </details></li>`;
    }

    _measures(feature) {
        if (feature.area !== null && feature.area !== undefined) {
            return html`<div><b>${lizDict['overlay.area']}:</b> ${feature.area.toLocaleString()}
                ${feature.percent !== null ? html` | <b>%:</b> ${feature.percent.toLocaleString()}` : ''}</div>`;
        }
        if (feature.length !== null && feature.length !== undefined) {
            return html`<div><b>${lizDict['overlay.length']}:</b> ${feature.length.toLocaleString()}</div>`;
        }
        return '';
    }

    _clearShown() {
        this._shown.clear();
        this._featuresLayer.getSource().clear();
    }

    /**
     * Show or hide intersections of the results on the map
     * @param {object} layer - the layer of the results
     * @param {Array<number>} indexes - the indexes of its features
     * @param {boolean} visible - show or hide
     */
    _showFeatures(layer, indexes, visible) {
        const source = this._featuresLayer.getSource();
        const format = new GeoJSON();
        for (const index of indexes) {
            const key = layer.name + '#' + index;
            const shown = this._shown.get(key);
            if (!visible && shown) {
                source.removeFeature(shown);
                this._shown.delete(key);
            } else if (visible && !shown && layer.features[index]?.geometry) {
                const feature = format.readFeature(
                    { type: 'Feature', geometry: layer.features[index].geometry, properties: {} },
                    { dataProjection: 'EPSG:4326', featureProjection: mainLizmap.projection },
                );
                source.addFeature(feature);
                this._shown.set(key, feature);
            }
        }
        this._render();
    }

    _layerTemplate(layer) {
        const open = !this._collapsed.has(layer.name);
        // The features which can be shown on the map, and how many are
        const withGeometry = layer.features.map((feature, index) => feature.geometry ? index : -1).filter(index => index >= 0);
        const shownCount = withGeometry.filter(index => this._shown.has(layer.name + '#' + index)).length;
        const status = layer.status !== 'ok'
            ? html`<p class="overlay-note">${lizDict['overlay.status.' + layer.status] || lizDict['overlay.status.error']}</p>`
            : '';
        return html`<details class="overlay-layer" ?open=${open}
            @toggle=${(e) => { e.target.open ? this._collapsed.delete(layer.name) : this._collapsed.add(layer.name); }}>
            <summary>${layer.title} <span class="badge text-bg-secondary">${layer.features.length}${layer.truncated ? '+' : ''}</span></summary>
            ${status}
            ${withGeometry.length ? html`<label class="overlay-show-all">
                <input type="checkbox" .checked=${shownCount === withGeometry.length}
                    .indeterminate=${shownCount > 0 && shownCount < withGeometry.length}
                    @change=${(e) => this._showFeatures(layer, withGeometry, e.target.checked)}>
                ${lizDict['overlay.show.all']}</label>` : ''}
            ${layer.features.map((feature, index) => html`<div class="overlay-feature ${this._shown.has(layer.name + '#' + index) ? 'overlay-feature-shown' : ''}">
                ${feature.geometry ? html`<input type="checkbox" class="overlay-show" title="${lizDict['overlay.show']}"
                    aria-label="${lizDict['overlay.show']}" .checked=${this._shown.has(layer.name + '#' + index)}
                    @change=${(e) => this._showFeatures(layer, [index], e.target.checked)}>` : ''}
                ${layer.fields.slice(0, CARD_FIELDS).map(field => html`<div><b>${field.alias}:</b> ${feature.properties[field.name] ?? ''}</div>`)}
                ${this._measures(feature)}
                ${feature.extent ? html`<button type="button" class="btn btn-sm overlay-zoom" title="${lizDict['overlay.zoom']}"
                    @click=${() => this.zoomTo(feature.extent)}><i class="icon-zoom-in"></i></button>` : ''}
            </div>`)}
        </details>`;
    }

    _aiTemplate() {
        if (!this.hasAttribute('ai-url')) {
            return '';
        }
        const ai = this._ai;
        const data = ai.data;
        return html`<div class="overlay-ai catalog-ai-analysis">
            <form @submit=${(e) => { e.preventDefault(); this.analyse(); }}>
                <textarea class="form-control form-control-sm" rows="2" maxlength="500"
                    placeholder="${lizDict['overlay.ai.question']}" .value=${this._question}
                    @input=${(e) => { this._question = e.target.value; }}></textarea>
                <button type="submit" class="btn btn-sm btn-primary mt-1" ?disabled=${ai.loading}>${lizDict['overlay.ai.analyse']}</button>
            </form>
            ${ai.loading ? html`<p class="catalog-loading">${lizDict['overlay.ai.analysing']}
                ${ai.elapsed ? html`(${ai.elapsed} s)` : ''}</p>` : ''}
            ${ai.error ? html`<div class="catalog-error"><p>${lizDict['catalog.ai.error.' + ai.error.reason] || lizDict['catalog.ai.error']}</p>
                ${ai.error.message ? html`<details><summary>${lizDict['catalog.ai.error.details']}</summary><code>${ai.error.message}</code></details>` : ''}</div>` : ''}
            ${data ? html`<div class="catalog-ai-answer">
                <p>${data.answer}</p>
                ${data.highlights?.length ? html`<h5>${lizDict['catalog.ai.highlights']}</h5>
                    <ul>${data.highlights.map(item => html`<li>${typeof item === 'string' ? item : item.text}</li>`)}</ul>` : ''}
                ${data.suggestions?.length ? html`<h5>${lizDict['catalog.ai.suggestions']}</h5>
                    <ul>${data.suggestions.map(item => html`<li>${item}</li>`)}</ul>` : ''}
                ${data.documents?.length ? html`<p class="catalog-ai-source">${lizDict['catalog.ai.documents']}
                    ${data.documents.map(doc => doc.collection + ' — ' + (/^\d/.test(doc.label) ? 'Art. ' : '') + doc.label).join('; ')}</p>` : ''}
                ${data.unsupported?.length ? html`<p class="catalog-ai-unsupported">${lizDict['catalog.ai.unsupported']}
                    ${data.unsupported.map(label => 'Art. ' + label).join('; ')}</p>` : ''}
                <p class="catalog-ai-disclaimer">${lizDict['catalog.ai.disclaimer']}</p>
            </div>` : ''}
        </div>`;
    }

    _resultTemplate() {
        const result = this._result;
        if (!result) {
            return '';
        }
        // The themes with features first; the themes without any in one line: no constraint is also an information
        const found = result.layers.filter(layer => layer.status !== 'ok' || layer.features.length > 0);
        found.sort((a, b) => (b.features.length > 0) - (a.features.length > 0));
        const empty = result.layers.filter(layer => layer.status === 'ok' && layer.features.length === 0);
        const withFeatures = result.layers.filter(layer => layer.features.length > 0).length;
        const stale = this._isStale();
        const summary = html`${stale ? html`<span class="badge text-bg-warning">${lizDict['overlay.stale.badge']}</span> ` : ''}${
            lizDict['overlay.results.summary']
                .replace('%a', result.area.area.toLocaleString())
                .replace('%n', withFeatures)}`;
        return html`
        <div class="accordion overlay-sections">
            ${this._sectionTemplate('results', lizDict['overlay.results'], 'icon-th-list', summary, html`
            <div class="overlay-results">
                ${stale ? html`<p class="overlay-stale">${lizDict['overlay.stale']}</p>` : ''}
                <p>${lizDict['overlay.area.total']}: <b>${result.area.area.toLocaleString()} m²</b>
                    ${result.buffer > 0 ? html`(${lizDict['overlay.buffer']}: ${result.buffer} m)` : ''}</p>
                <div class="overlay-actions">
                    <label><input type="checkbox" .checked=${this._showArea}
                        @change=${(e) => { this._showArea = e.target.checked; this._areaLayer.setVisible(this._showArea); }}>
                        ${lizDict['overlay.showarea']}</label>
                    <button type="button" class="btn btn-sm" @click=${() => this.zoomTo(result.area.extent)}><i class="icon-zoom-in"></i></button>
                </div>
                <div class="overlay-actions">
                    <button type="button" class="btn btn-sm" @click=${() => this.openTables()}>${lizDict['overlay.tables']}</button>
                    <button type="button" class="btn btn-sm" @click=${() => { this._collapsed.clear(); this._render(); }}>${lizDict['overlay.expand']}</button>
                    <button type="button" class="btn btn-sm" @click=${() => { result.layers.forEach(l => this._collapsed.add(l.name)); this._render(); }}>${lizDict['overlay.collapse']}</button>
                    <div class="dropdown overlay-export">
                        <button type="button" class="btn btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                            ?disabled=${this._exporting}>${this._exporting ? lizDict['overlay.export.running'] : lizDict['overlay.export']}</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            ${EXPORT_FORMATS.filter(format => (!format.server || this.hasAttribute('export-url'))
                                && (!format.template || this._pdfTemplate())).map(format => html`
                                <li><button type="button" class="dropdown-item" @click=${() => this.export(format.id)}>${format.label}</button></li>`)}
                        </ul>
                    </div>
                </div>
                ${this._exportError ? html`<div class="catalog-error"><p>${this._exportError}</p></div>` : ''}
                ${found.map(layer => this._layerTemplate(layer))}
                ${empty.length ? html`<p class="overlay-empty"><b>${lizDict['overlay.none.layers']}</b>
                    ${empty.map(layer => layer.title).join(', ')}</p>` : ''}
            </div>`)}
            ${this.hasAttribute('ai-url')
                ? this._sectionTemplate('ai', lizDict['overlay.ai.title'], 'icon-comment', '', this._aiTemplate())
                : ''}
        </div>`;
    }

    /**
     * The tables of the features intersected, in a modal window, one tab by layer
     */
    openTables() {
        const layers = (this._result?.layers || []).filter(layer => layer.features.length);
        if (!layers.length) {
            return;
        }
        if (!layers.some(layer => layer.name === this._table.layer)) {
            this._table = { layer: layers[0].name, sort: null, desc: false, filter: '' };
        }
        let dialog = document.getElementById('overlay-tables');
        if (!dialog) {
            dialog = document.createElement('dialog');
            dialog.id = 'overlay-tables';
            dialog.className = 'overlay-tables';
            document.body.append(dialog);
        }
        this._dialog = dialog;
        this._renderTables();
        dialog.showModal();
    }

    _renderTables() {
        const layers = (this._result?.layers || []).filter(layer => layer.features.length);
        const table = this._table;
        const layer = layers.find(item => item.name === table.layer);
        const columns = layer ? [
            ...layer.fields.map(field => ({ key: field.name, label: field.alias, value: f => f.properties[field.name] })),
            ...(layer.features.some(f => f.area !== null) ? [
                { key: '__area', label: lizDict['overlay.area'], value: f => f.area },
                { key: '__percent', label: '%', value: f => f.percent },
            ] : []),
            ...(layer.features.some(f => f.length !== null) ? [{ key: '__length', label: lizDict['overlay.length'], value: f => f.length }] : []),
        ] : [];
        const words = table.filter.toLowerCase().split(/\s+/).filter(Boolean);
        let rows = layer ? layer.features.filter(f => words.every(word =>
            columns.some(column => String(column.value(f) ?? '').toLowerCase().includes(word)))) : [];
        const sortColumn = columns.find(column => column.key === table.sort);
        if (sortColumn) {
            rows = [...rows].sort((a, b) => {
                const x = sortColumn.value(a);
                const y = sortColumn.value(b);
                const order = typeof x === 'number' && typeof y === 'number'
                    ? x - y : String(x ?? '').localeCompare(String(y ?? ''), undefined, { numeric: true });
                return table.desc ? -order : order;
            });
        }
        const sortBy = (key) => {
            table.desc = table.sort === key ? !table.desc : false;
            table.sort = key;
            this._renderTables();
        };
        render(html`
            <div class="overlay-tables-header">
                <h3>${lizDict['overlay.title']}</h3>
                <button type="button" class="btn-close" aria-label="${lizDict['overlay.close']}" @click=${() => this._dialog.close()}></button>
            </div>
            <ul class="nav nav-tabs">
                ${layers.map(item => html`<li class="nav-item"><button type="button"
                    class="nav-link ${item.name === table.layer ? 'active' : ''}"
                    @click=${() => { this._table = { layer: item.name, sort: null, desc: false, filter: '' }; this._renderTables(); }}>
                    ${item.title} (${item.features.length})</button></li>`)}
            </ul>
            <input type="search" class="form-control form-control-sm my-2" placeholder="${lizDict['overlay.filter']}"
                .value=${table.filter} @input=${(e) => { table.filter = e.target.value; this._renderTables(); }}>
            <div class="overlay-table-container">
                <table class="table table-sm table-striped">
                    <thead><tr>${columns.map(column => html`<th @click=${() => sortBy(column.key)}>${column.label}
                        ${table.sort === column.key ? (table.desc ? '▼' : '▲') : '↕'}</th>`)}<th></th></tr></thead>
                    <tbody>${rows.map(f => html`<tr>${columns.map(column => html`<td>${column.value(f) ?? ''}</td>`)}
                        <td>${f.extent ? html`<button type="button" class="btn btn-sm" title="${lizDict['overlay.zoom']}"
                            @click=${() => { this._dialog.close(); this.zoomTo(f.extent); }}><i class="icon-zoom-in"></i></button>` : ''}</td></tr>`)}</tbody>
                </table>
            </div>
            <div class="overlay-tables-footer">
                <button type="button" class="btn btn-primary" @click=${() => this._dialog.close()}>${lizDict['overlay.close']}</button>
            </div>`, this._dialog);
    }

    _render() {
        try {
            this._renderPanel();
        } catch (error) {
            // Never a blank panel: show the error
            console.error(error);
            this._result = null;
            this._error = (lizDict['overlay.error.answer'] || 'Error') + ' (' + error.message + ')';
            this._renderPanel();
        }
    }

    _renderPanel() {
        const leaves = this._leaves(this._tree);
        const count = leaves.filter(leaf => this._selected.has(leaf.name)).length;
        const areaSummary = lizDict['overlay.area.summary']
            .replace('%s', this._geometries)
            .replace('%b', (this._buffer || 0).toLocaleString());
        render(html`
        <div class="overlay">
            <p class="overlay-help">${lizDict['overlay.help']}</p>
            <div class="accordion overlay-sections">
                ${this._sectionTemplate('area', lizDict['overlay.draw'], 'icon-pencil', areaSummary, html`
                    <lizmap-digitizing context="overlay" selected-tool="polygon"
                        available-tools="point,line,polygon,box,circle,freehand" import-export></lizmap-digitizing>
                    <lizmap-draw-snapping prefix="overlay" collapsed></lizmap-draw-snapping>
                    <p class="overlay-note">${lizDict['overlay.geometries'].replace('%s', this._geometries)}</p>
                    <label class="overlay-buffer">${lizDict['overlay.buffer']} (m)
                        <input type="number" min="0" max="5000" step="1" class="form-control form-control-sm" .value=${String(this._buffer)}
                            @input=${(e) => { this._buffer = Math.max(0, Math.min(5000, Number(e.target.value) || 0)); }}
                            @change=${() => this._render()}>
                    </label>`)}
                ${this._sectionTemplate('themes', lizDict['overlay.themes'], 'icon-filter', count + '/' + leaves.length, html`
                    <div class="overlay-tree-actions">
                        <button type="button" class="btn btn-sm" @click=${() => this._toggle(this._tree, true)}>${lizDict['overlay.themes.all']}</button>
                        <button type="button" class="btn btn-sm" @click=${() => this._toggle(this._tree, false)}>${lizDict['overlay.themes.none']}</button>
                    </div>
                    <ul class="overlay-tree">${this._tree.children.map(child => this._treeTemplate(child))}</ul>
                    <p class="overlay-note">${lizDict['overlay.themes.count'].replace('%s', count).replace('%t', leaves.length)}</p>`)}
            </div>
            <div class="overlay-buttons">
                <button type="button" class="btn btn-sm" @click=${() => this.clear()}>${lizDict['overlay.clear']}</button>
                <button type="button" class="btn btn-sm btn-primary" ?disabled=${this._loading} @click=${() => this.run()}>${lizDict['overlay.run']}</button>
            </div>
            ${this._loading ? html`<p class="catalog-loading">${lizDict['overlay.running']}</p>` : ''}
            ${this._error ? html`<div class="catalog-error"><p>${this._error}</p></div>` : ''}
            ${this._resultTemplate()}
            ${this.hasAttribute('neighbours-url') ? html`<div class="accordion overlay-sections">
                ${this._sectionTemplate('neighbours', lizDict['neighbours.title'], 'icon-home', '', html`
                    <lizmap-neighbour-list url=${this.getAttribute('neighbours-url')} .layers=${this._leaves(this._tree).filter(leaf => leaf.geometryType)}
                        .drawnGeometries=${() => { this._ensureContext(); return this._drawnGeometries(); }}></lizmap-neighbour-list>`)}
            </div>` : ''}
            ${this.hasAttribute('isochrones-url') ? html`<div class="accordion overlay-sections">
                ${this._sectionTemplate('isochrones', lizDict['isochrones.title'], 'icon-time', '', html`
                    <lizmap-isochrones url=${this.getAttribute('isochrones-url')}
                        .analyseArea=${(geometry) => this._analyseArea(geometry)}
                        .drawnGeometries=${() => { this._ensureContext(); return this._drawnGeometries(); }}></lizmap-isochrones>`)}
            </div>` : ''}
        </div>`, this);
        // They depend on the drawing
        this._neighbours?.refresh();
        this._isochrones?.refresh();
    }

    /**
     * Analyse an area in place of the drawing
     * @param {import('ol/geom/Geometry.js').default} geometry - the area, in the map projection
     */
    _analyseArea(geometry) {
        this._ensureContext();
        mainLizmap.digitizing.eraseAll();
        this._buffer = 0;
        mainLizmap.digitizing.addGeometries([geometry]);
        this.run();
    }

    /**
     * @returns {import('./Isochrones.js').default|null} the areas reached, if they are enabled
     */
    get _isochrones() {
        return this.querySelector('lizmap-isochrones');
    }

    /**
     * @returns {import('./NeighbourList.js').default|null} the list of neighbours, if it is enabled
     */
    get _neighbours() {
        return this.querySelector('lizmap-neighbour-list');
    }
}
