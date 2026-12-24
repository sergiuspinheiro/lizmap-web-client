/**
 * @module state/ChartFilters.js
 * @name ChartFiltersState
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import EventDispatcher from './../../utils/EventDispatcher.js';
import { combineFilters } from './../filter/FilterExpression.js';
import { getSelectionExpression, isSameSelection } from './../filter/ChartSelection.js';

/**
 * A part of a chart selected by the user
 * @typedef {object} ChartFilter
 * @property {string} plotId - the plot identifier
 * @property {string} field - the field of the categories of the plot
 * @property {import('./../filter/ChartSelection.js').ChartSelection} selection - the values selected
 */

/**
 * Chart filters changed
 * @event ChartFiltersChanged
 * @type {object}
 * @property {string} type      - chart.filters.changed
 * @property {string} layerName - the layer of the charts
 */

/**
 * Class representing the parts of the charts selected by the user to filter
 * the layers: at most one selection by chart, combined by layer.
 * @class
 * @augments EventDispatcher
 */
export class ChartFiltersState extends EventDispatcher {

    constructor() {
        super();
        /** @type {Map<string, Map<string, ChartFilter>>} */
        this._layers = new Map();
    }

    /**
     * The selections in the charts of a layer
     * @param {string} layerName - the layer name
     * @returns {Array<ChartFilter>} the selections, in the order of the clicks
     */
    getFilters(layerName) {
        return [...(this._layers.get(layerName)?.values() ?? [])];
    }

    /**
     * Is a layer filtered by its charts
     * @param {string} layerName - the layer name
     * @returns {boolean} true if a part of a chart of the layer is selected
     */
    isFiltered(layerName) {
        return this._layers.has(layerName);
    }

    /**
     * The QGIS expression of the selections in the charts of a layer
     * @param {string} layerName - the layer name
     * @param {?string} [exceptPlotId] - ignore the selection of this plot
     * @returns {?string} the expression, null if there is no selection
     */
    getExpression(layerName, exceptPlotId = null) {
        return combineFilters(
            this.getFilters(layerName)
                .filter(filter => filter.plotId !== exceptPlotId)
                .map(filter => getSelectionExpression(filter.field, filter.selection))
        );
    }

    /**
     * Select a part of a chart. The same part selected again is unselected.
     * @param {string} layerName - the layer name
     * @param {ChartFilter} filter - the part of the chart
     * @throws {TypeError} if the filter is not valid
     * @fires ChartFiltersChanged
     */
    toggle(layerName, filter) {
        if (typeof layerName !== 'string' || !layerName) {
            throw new TypeError('The layer name has to be a not empty string!');
        }
        if (typeof filter?.plotId !== 'string' || typeof filter.field !== 'string'
            || !(filter.selection?.values?.length || Number.isFinite(filter.selection?.min))) {
            throw new TypeError('The chart filter needs `plotId`, `field` and `selection`!');
        }
        const filters = this._layers.get(layerName) ?? new Map();
        const current = filters.get(filter.plotId);
        if (current && isSameSelection(current.selection, filter.selection)) {
            this.clear(layerName, filter.plotId);
            return;
        }
        filters.set(filter.plotId, filter);
        this._layers.set(layerName, filters);
        this._dispatchChange(layerName);
    }

    /**
     * Remove the selection of a chart, or the ones of all the charts of a layer
     * @param {string} layerName - the layer name
     * @param {?string} [plotId] - the plot identifier, all the plots of the layer by default
     * @fires ChartFiltersChanged
     */
    clear(layerName, plotId = null) {
        const filters = this._layers.get(layerName);
        if (!filters || (plotId !== null && !filters.has(plotId))) {
            return;
        }
        if (plotId !== null) {
            filters.delete(plotId);
        }
        if (plotId === null || !filters.size) {
            this._layers.delete(layerName);
        }
        this._dispatchChange(layerName);
    }

    /**
     * Tell that the selections of a layer changed
     * @param {string} layerName - the layer name
     * @fires ChartFiltersChanged
     * @private
     */
    _dispatchChange(layerName) {
        this.dispatch({
            type: 'chart.filters.changed',
            layerName: layerName,
        });
    }
}
