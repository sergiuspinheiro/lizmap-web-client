/**
 * @module modules/DatavizFilter.js
 * @name DatavizFilter
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { combineFilters } from './filter/FilterExpression.js';
import {
    getCategoryField, getSelectionFromPoints, getSelectionLabel, getTraceCategories, isSelected
} from './filter/ChartSelection.js';

/** Prefix of the identifier of the charts of the dataviz dock, the ones of the popups have another one */
const PLOT_PREFIX = 'dataviz_plot_';

/**
 * Filter a layer with a click on its charts, and count its features in the map.
 *
 * The selections of the charts are combined with the filter that the layer
 * already has (filter form, attribute table, time manager...), which is given
 * back when they are removed.
 * @class
 * @name DatavizFilter
 */
export default class DatavizFilter {

    /**
     * Create the module
     * @param {object} datavizLayers - the dataviz configuration given to the browser
     * @param {import('./state/ChartFilters.js').ChartFiltersState} chartFilters - the selections in the charts
     * @param {import('./state/Layer.js').LayersAndGroupsCollection} layers - the state of the layers
     * @param {import('./state/Map.js').MapState} mapState - the state of the map
     * @param {import('./WFS.js').default} wfs - the WFS module
     * @param {object} lizmap3 - the legacy lizMap object
     */
    constructor(datavizLayers, chartFilters, layers, mapState, wfs, lizmap3) {
        this._plots = datavizLayers.layers;
        this._locale = datavizLayers.locale?.replace('_', '-');
        this._chartFilters = chartFilters;
        this._layers = layers;
        this._mapState = mapState;
        this._wfs = wfs;
        this._lizmap3 = lizmap3;

        /**
         * The filter of the layer without the one of the charts, by layer name:
         * the expression, and the one of the WMS requests
         * @type {Map<string, {expression: ?string, wms: ?string}>}
         */
        this._otherFilters = new Map();
        /**
         * The filter applied by this module, by layer name
         * @type {Map<string, ?string>}
         */
        this._appliedFilters = new Map();
        /**
         * The click listener of each chart
         * @type {WeakMap<HTMLElement, (evt: object) => void>}
         */
        this._clickListeners = new WeakMap();

        this._chartFilters.addListener(evt => this._apply(evt.layerName), 'chart.filters.changed');
        this._lizmap3.events.on({
            datavizplotloaded: evt => this._initChart(evt.id),
            layerFilterParamChanged: evt => this._onLayerFilterChanged(evt.featureType),
        });
        // The charts drawn before this module
        document.querySelectorAll(`.js-plotly-plot[id^="${PLOT_PREFIX}"]`)
            .forEach(element => this._initChart(element.id));
    }

    /**
     * The layers of the charts of the dataviz dock
     * @type {Array<string>}
     */
    get layerNames() {
        const names = Object.values(this._plots)
            .filter(plot => String(plot.only_show_child).toLowerCase() !== 'true')
            .map(plot => this._getLayerName(plot));
        return [...new Set(names.filter(name => name !== null))];
    }

    /**
     * The selections in the charts of a layer, to be displayed
     * @param {string} layerName - the layer name
     * @returns {Array<{plotId: string, title: string, label: string}>} the title of the chart and the values selected
     */
    getFilterLabels(layerName) {
        return this._chartFilters.getFilters(layerName).map(filter => ({
            plotId: filter.plotId,
            title: this._plots[filter.plotId].title,
            label: getSelectionLabel(filter.selection, this._locale),
        }));
    }

    /**
     * Can a click on one of the charts of the layer filter it
     * @param {string} layerName - the layer name
     * @returns {boolean} true if possible
     */
    isFilterable(layerName) {
        return Object.values(this._plots)
            .some(plot => this._getLayerName(plot) === layerName && getCategoryField(plot.plot) !== null);
    }

    /**
     * Is a layer hidden in the map, or not displayed by the map
     * @param {string} layerName - the layer name
     * @returns {boolean} true if the layer can be shown and is not
     */
    isHidden(layerName) {
        const layer = this._layers.getLayerByName(layerName);
        return this._lizmap3.config.layers[layerName].geometryType !== 'none' && !layer.visibility;
    }

    /**
     * Show a layer in the map, with the groups which contain it
     * @param {string} layerName - the layer name
     */
    showLayer(layerName) {
        this._layers.getLayerByName(layerName).checked = true;
    }

    /**
     * The filter of the data of a chart: a chart keeps all its categories, so
     * its own selection is ignored.
     * @param {string} plotId - the plot identifier
     * @param {?string} filter - the filter of the layer
     * @returns {?string} the filter of the chart
     */
    getPlotFilter(plotId, filter) {
        const layerName = this._getLayerName(this._plots[plotId]);
        if (!this._chartFilters.isFiltered(layerName) || filter !== this._appliedFilters.get(layerName)) {
            return filter;
        }
        return combineFilters([
            this._otherFilters.get(layerName).expression,
            this._chartFilters.getExpression(layerName, plotId),
        ]);
    }

    /**
     * Count the features of a layer, with its current filter
     * @param {string} layerName - the layer name
     * @returns {Promise<{total: number, inMap: ?number}>} the number of features of the layer, and the ones
     *                                                     in the extent of the map (null without geometry)
     */
    async countFeatures(layerName) {
        const config = this._lizmap3.config.layers[layerName];
        const count = async (options) => {
            const response = await this._wfs.getFeature({
                TYPENAME: config.shortname || config.typename || layerName,
                RESULTTYPE: 'hits',
                ...options,
            });
            const number = Number.parseInt(response?.numberOfFeatures);
            if (Number.isNaN(number)) {
                throw new Error(`The features of the layer ${layerName} can not be counted.`);
            }
            return number;
        };
        const filter = this._getLayerFilter(layerName);
        const options = filter ? { EXP_FILTER: filter } : {};
        if (config.geometryType === 'none') {
            return { total: await count(options), inMap: null };
        }
        const bbox = [...this._mapState.extent, this._mapState.projection].join(',');
        const [total, inMap] = await Promise.all([count(options), count({ ...options, BBOX: bbox })]);
        return { total, inMap };
    }

    /**
     * Get the name of the layer of a plot
     * @param {object} plot - the configuration of a plot
     * @returns {?string} the name of its layer
     * @private
     */
    _getLayerName(plot) {
        return this._lizmap3.getLayerConfigById(plot.layer_id)?.[0] ?? null;
    }

    /**
     * Get the filter of a layer, whatever the tool which set it
     * @param {string} layerName - the layer name
     * @returns {?string} the current filter of the layer
     * @private
     */
    _getLayerFilter(layerName) {
        return this._lizmap3.config.layers[layerName].request_params?.exp_filter
            || this._layers.getLayerByName(layerName).expressionFilter
            || null;
    }

    /**
     * Keep the current filter of a layer, set by another tool
     * @param {string} layerName - the layer name
     * @private
     */
    _keepOtherFilter(layerName) {
        const expression = this._getLayerFilter(layerName);
        // The attribute table writes the primary key in the filter of the WMS
        // requests, as QGIS Server rejects $id. The layer name can be before it.
        const prefix = `${this._layers.getLayerByName(layerName).wmsName}:`;
        let wms = this._lizmap3.config.layers[layerName].request_params?.filter || expression;
        if (wms?.startsWith(prefix)) {
            wms = wms.substring(prefix.length);
        }
        this._otherFilters.set(layerName, { expression, wms });
    }

    /**
     * Listen to the clicks on a chart, and show its selection
     * @param {string} elementId - the identifier of the element of the chart
     * @private
     */
    _initChart(elementId) {
        if (!elementId.startsWith(PLOT_PREFIX)) {
            return;
        }
        const plotId = elementId.substring(PLOT_PREFIX.length);
        const element = document.getElementById(elementId);
        const field = getCategoryField(this._plots[plotId]?.plot);
        // The HTML plots are not drawn by Plotly
        if (field === null || !element?.on) {
            return;
        }
        // The same element can be drawn several times
        if (this._clickListeners.has(element)) {
            element.removeListener('plotly_click', this._clickListeners.get(element));
        }
        const listener = evt => this._onChartClick(plotId, field, evt);
        this._clickListeners.set(element, listener);
        element.on('plotly_click', listener);
        element.classList.add('dataviz-filterable');
        this._showSelection(plotId);
    }

    /**
     * Select the part of the chart clicked, or unselect it
     * @param {string} plotId - the plot identifier
     * @param {string} field - the field of its categories
     * @param {object} evt - the Plotly event
     * @private
     */
    _onChartClick(plotId, field, evt) {
        const selection = getSelectionFromPoints(evt.points);
        const layerName = this._getLayerName(this._plots[plotId]);
        if (selection === null || layerName === null) {
            return;
        }
        this._chartFilters.toggle(layerName, { plotId, field, selection });
    }

    /**
     * Highlight the selected part of a chart
     * @param {string} plotId - the plot identifier
     * @private
     */
    _showSelection(plotId) {
        const element = document.getElementById(PLOT_PREFIX + plotId);
        if (!element?.data) {
            return;
        }
        const layerName = this._getLayerName(this._plots[plotId]);
        const selection = this._chartFilters.getFilters(layerName)
            .find(filter => filter.plotId === plotId)?.selection;

        // Plotly has no selection for the pies: the slice is moved out of the pie
        if (this._plots[plotId].plot.type === 'pie') {
            globalThis['Plotly'].restyle(element, {
                pull: element.data.map(trace => getTraceCategories(trace)
                    .map(category => selection && isSelected(selection, category) ? 0.15 : 0)),
            });
            return;
        }
        globalThis['Plotly'].restyle(element, {
            selectedpoints: element.data.map(trace => {
                if (!selection) {
                    return null;
                }
                const indexes = [];
                getTraceCategories(trace).forEach((category, index) => {
                    if (isSelected(selection, category)) {
                        indexes.push(index);
                    }
                });
                return indexes;
            }),
        });
    }

    /**
     * Filter the layer with the selections of its charts
     * @param {string} layerName - the layer name
     * @private
     */
    _apply(layerName) {
        // First selection: keep the filter that the layer already has
        if (!this._otherFilters.has(layerName)) {
            this._keepOtherFilter(layerName);
        }
        const otherFilter = this._otherFilters.get(layerName);
        const chartsFilter = this._chartFilters.getExpression(layerName);
        const filter = combineFilters([otherFilter.expression, chartsFilter]);
        const wmsFilter = combineFilters([otherFilter.wms, chartsFilter]);
        this._appliedFilters.set(layerName, filter);
        if (!this._chartFilters.isFiltered(layerName)) {
            this._otherFilters.delete(layerName);
            this._appliedFilters.delete(layerName);
        }

        for (const plotId of Object.keys(this._plots)) {
            if (this._getLayerName(this._plots[plotId]) === layerName && getCategoryField(this._plots[plotId].plot)) {
                this._showSelection(plotId);
            }
        }

        if (filter !== null) {
            // The attribute table also keeps the filter of the WMS requests
            const params = this._lizmap3.config.layers[layerName].request_params;
            if (params?.filter) {
                params.filter = `${this._layers.getLayerByName(layerName).wmsName}:${wmsFilter}`;
            }
            this._lizmap3.triggerLayerFilter(layerName, filter, wmsFilter);
            return;
        }
        this._lizmap3.deactivateMaplayerFilter(layerName);
        this._lizmap3.events.triggerEvent('layerFilterParamChanged', {
            featureType: layerName,
            filter: null,
            updateDrawing: false,
        });
    }

    /**
     * Another tool replaced or removed the filter of a layer filtered by its
     * charts: combine them again.
     * @param {string} layerName - the layer name
     * @private
     */
    _onLayerFilterChanged(layerName) {
        if (!this._chartFilters.isFiltered(layerName)) {
            return;
        }
        const filter = this._getLayerFilter(layerName);
        if (filter === this._appliedFilters.get(layerName)) {
            return;
        }
        this._keepOtherFilter(layerName);
        this._apply(layerName);
    }
}
