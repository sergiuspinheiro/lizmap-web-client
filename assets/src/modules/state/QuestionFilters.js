/**
 * @module state/QuestionFilters.js
 * @name QuestionFiltersState
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import EventDispatcher from './../../utils/EventDispatcher.js';

/**
 * The filter of a layer understood from a question by the AI assistant
 * @typedef {object} QuestionFilter
 * @property {string} question - the question of the user
 * @property {string} expression - the expression, built by the server
 * @property {string} match - all or any of the conditions
 * @property {Array<{field: string, label: string, type: string, operator: string, values: Array<string>}>} conditions - the
 * conditions of the expression
 * @property {number} count - the number of features found
 */

/**
 * Question filter changed
 * @event QuestionFilterChanged
 * @type {object}
 * @property {string} type      - question.filter.changed
 * @property {string} layerName - the layer
 * @property {boolean} replaced - true if another tool replaced the filter of the layer
 */

/**
 * Class representing the filters asked with a question, at most one by layer.
 * @class
 * @augments EventDispatcher
 */
export class QuestionFiltersState extends EventDispatcher {

    constructor() {
        super();
        /** @type {Map<string, QuestionFilter>} */
        this._layers = new Map();
    }

    /**
     * The layers filtered with a question
     * @type {Array<string>}
     */
    get layerNames() {
        return [...this._layers.keys()];
    }

    /**
     * The filter of a layer
     * @param {string} layerName - the layer name
     * @returns {?QuestionFilter} the filter, null if there is none
     */
    get(layerName) {
        return this._layers.get(layerName) ?? null;
    }

    /**
     * Set the filter of a layer, in place of the one of another question
     * @param {string} layerName - the layer name
     * @param {QuestionFilter} filter - the filter
     * @throws {TypeError} if the filter is not valid
     * @fires QuestionFilterChanged
     */
    set(layerName, filter) {
        if (typeof layerName !== 'string' || !layerName) {
            throw new TypeError('The layer name has to be a not empty string!');
        }
        if (typeof filter?.expression !== 'string' || !filter.expression.trim()
            || !Array.isArray(filter.conditions) || !filter.conditions.length) {
            throw new TypeError('The question filter needs `expression` and `conditions`!');
        }
        this._layers.set(layerName, filter);
        this._dispatchChange(layerName);
    }

    /**
     * Remove the filter of a layer
     * @param {string} layerName - the layer name
     * @param {boolean} [replaced] - true if another tool replaced the filter of the layer
     * @fires QuestionFilterChanged
     */
    clear(layerName, replaced = false) {
        if (this._layers.delete(layerName)) {
            this._dispatchChange(layerName, replaced);
        }
    }

    /**
     * Tell that the filter of a layer changed
     * @param {string} layerName - the layer name
     * @param {boolean} [replaced] - true if another tool replaced the filter of the layer
     * @fires QuestionFilterChanged
     * @private
     */
    _dispatchChange(layerName, replaced = false) {
        this.dispatch({
            type: 'question.filter.changed',
            layerName,
            replaced,
        });
    }
}
