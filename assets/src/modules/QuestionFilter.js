/**
 * @module modules/QuestionFilter.js
 * @name QuestionFilter
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { transformExtent } from 'ol/proj.js';
import { postAssistant } from './Assistant.js';
import { combineFilters } from './filter/FilterExpression.js';
import { getLayerFilter, setLayerFilter } from './filter/LayerFilter.js';

/** Maximum number of features read to zoom to them */
const MAX_ZOOM_FEATURES = 5000;

/**
 * Filter the layers of the map with the questions asked to the AI assistant.
 *
 * The filter is added to the one that the layer already has, which is given
 * back when it is removed. If another tool replaces the filter of the layer,
 * the one of the question is forgotten.
 * @class
 * @name QuestionFilter
 */
export default class QuestionFilter {

    /**
     * Create the module
     * @param {import('./state/QuestionFilters.js').QuestionFiltersState} questionFilters - the filters of the questions
     * @param {import('./state/Layer.js').LayersAndGroupsCollection} layers - the state of the layers
     * @param {Array<{Name: string}>} featureTypes - the layers published in WFS
     * @param {import('ol/Map.js').default} map - the OpenLayers map
     * @param {import('./WFS.js').default} wfs - the WFS module
     * @param {object} lizmap3 - the legacy lizMap object
     * @param {?import('./DatavizFilter.js').default} datavizFilter - the filters of the charts, if they are enabled
     */
    constructor(questionFilters, layers, featureTypes, map, wfs, lizmap3, datavizFilter = null) {
        this._questionFilters = questionFilters;
        this._layers = layers;
        this._featureTypes = featureTypes;
        this._map = map;
        this._wfs = wfs;
        this._lizmap3 = lizmap3;
        this._datavizFilter = datavizFilter;
        /**
         * The filter of the layer without the one of the question, by layer name
         * @type {Map<string, import('./filter/LayerFilter.js').LayerFilter>}
         */
        this._otherFilters = new Map();

        this._questionFilters.addListener(evt => this._onChange(evt), 'question.filter.changed');
        this._lizmap3.events.on({
            layerFilterParamChanged: evt => this._onLayerFilterChanged(evt.featureType),
        });
    }

    /**
     * The layers that can be filtered: the ones published in WFS
     * @type {Array<{name: string, title: string}>}
     */
    get filterableLayers() {
        const names = this._featureTypes
            .map(featureType => this._lizmap3.getNameByTypeName(featureType.Name)
                ?? this._layers.layerNames.find(name => this._getTypeName(name) === featureType.Name))
            .filter(name => name && this._layers.layerNames.includes(name));
        return this._layers.layerNames.filter(name => names.includes(name))
            .map(name => ({ name, title: this._lizmap3.config.layers[name].title || name }));
    }

    /**
     * Ask the assistant to filter a layer
     * @param {string} url - the URL of the service
     * @param {string} layerName - the layer name
     * @param {string} question - the question
     * @returns {Promise<{filter: ?object, note: string, count: ?number}>} the answer; without filter, the layer is not changed
     */
    async ask(url, layerName, question) {
        const { repository, project } = globalThis['lizUrls'].params;
        const answer = await postAssistant(url, { repository, project, layer: layerName, q: question });
        if (answer.filter) {
            this._questionFilters.set(layerName, { ...answer.filter, question, count: answer.count });
            // The user asks to see these features
            this._layers.getLayerByName(layerName).checked = true;
        }
        return answer;
    }

    /**
     * Has the layer a filter of another tool, added to the one of the question
     * @param {string} layerName - the layer name
     * @returns {boolean} true if there is one
     */
    hasOtherFilter(layerName) {
        const current = getLayerFilter(this._lizmap3, this._layers, layerName).expression;
        return current !== null && current !== this._questionFilters.get(layerName)?.expression;
    }

    /**
     * Zoom to the features of a layer, with its current filter
     * @param {string} layerName - the layer name
     * @returns {Promise<boolean>} false if there is no feature with a geometry
     */
    async zoom(layerName) {
        const { expression } = getLayerFilter(this._lizmap3, this._layers, layerName);
        const response = await this._wfs.getFeature({
            TYPENAME: this._getTypeName(layerName),
            GEOMETRYNAME: 'extent',
            SRSNAME: 'EPSG:4326',
            MAXFEATURES: MAX_ZOOM_FEATURES,
            ...(expression ? { EXP_FILTER: expression } : {}),
        });
        const extent = featuresExtent(response.features);
        if (!extent) {
            return false;
        }
        const view = this._map.getView();
        view.fit(transformExtent(extent, 'EPSG:4326', view.getProjection()), { maxZoom: 18, padding: [40, 40, 40, 40] });
        return true;
    }

    /**
     * @param {string} layerName - the layer name
     * @returns {string} its name in WFS
     * @private
     */
    _getTypeName(layerName) {
        const config = this._lizmap3.config.layers[layerName];
        return config.shortname || config.typename || layerName.replaceAll(' ', '_');
    }

    /**
     * Apply the filter of a question, or give back the other one
     * @param {{layerName: string, replaced: boolean}} evt - the event of the state
     * @private
     */
    _onChange({ layerName, replaced }) {
        const filter = this._questionFilters.get(layerName);
        if (filter && !this._otherFilters.has(layerName)) {
            // The filter of the charts is added again by its own module
            this._otherFilters.set(layerName, this._datavizFilter?.getOtherFilter(layerName)
                ?? getLayerFilter(this._lizmap3, this._layers, layerName));
        }
        const other = this._otherFilters.get(layerName);
        if (!filter) {
            this._otherFilters.delete(layerName);
        }
        if (replaced || !other) {
            return;
        }
        setLayerFilter(this._lizmap3, this._layers, layerName, {
            expression: combineFilters([other.expression, filter?.expression]),
            wms: combineFilters([other.wms, filter?.expression]),
        });
    }

    /**
     * Forget the question when another tool replaced or removed the filter
     * @param {string} layerName - the layer name
     * @private
     */
    _onLayerFilterChanged(layerName) {
        const filter = this._questionFilters.get(layerName);
        if (filter && !getLayerFilter(this._lizmap3, this._layers, layerName).expression?.includes(filter.expression)) {
            this._questionFilters.clear(layerName, true);
        }
    }
}

/**
 * The extent of GeoJSON features
 * @param {Array<object>} features - the features
 * @returns {?Array<number>} the extent, null without geometry
 */
export function featuresExtent(features) {
    const extent = [Infinity, Infinity, -Infinity, -Infinity];
    const add = coordinates => {
        if (typeof coordinates[0] !== 'number') {
            coordinates.forEach(add);
            return;
        }
        const [x, y] = coordinates;
        extent[0] = Math.min(extent[0], x);
        extent[1] = Math.min(extent[1], y);
        extent[2] = Math.max(extent[2], x);
        extent[3] = Math.max(extent[3], y);
    };
    features.forEach(feature => add(feature.geometry?.coordinates ?? []));
    return Number.isFinite(extent[0]) ? extent : null;
}

/**
 * A condition in plain language
 * @param {{label: string, type: string, operator: string, values: Array<string>}} condition - the condition
 * @param {object} dict - the translations
 * @param {string} [locale] - the locale of the numbers and dates, as "pt-PT"
 * @returns {string} the text
 */
export function conditionText(condition, dict, locale) {
    const format = value => {
        switch (condition.type) {
            case 'number':
                // The years and the codes have no thousands separator
                return Number(value).toLocaleString(locale, { useGrouping: Math.abs(value) >= 10000, maximumFractionDigits: 10 });
            case 'date':
            case 'datetime':
                return new Date(`${value}T00:00:00Z`).toLocaleDateString(locale, { timeZone: 'UTC' });
            case 'boolean':
                return dict[`ai.filter.${value}`];
            default:
                return `«${value}»`;
        }
    };
    const values = condition.values.map(format);
    const list = condition.operator === 'between'
        ? values.join(` ${dict['ai.filter.and']} `)
        : values.join(` ${dict['ai.filter.or']} `);
    return dict[`ai.filter.${condition.operator}`].replace(/%[fv]/g, key => key === '%f' ? condition.label : list);
}
