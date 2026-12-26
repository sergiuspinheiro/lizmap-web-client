import { expect } from 'chai';

import QuestionFilter, { conditionText, featuresExtent } from 'assets/src/modules/QuestionFilter.js';
import { QuestionFiltersState } from 'assets/src/modules/state/QuestionFilters.js';

/**
 * A map with one layer filtered by the legacy functions
 * @param {object} [datavizFilter] - the filters of the charts
 * @returns {object} the state, the module, and functions to read and change the filter of the layer
 */
function createMap(datavizFilter) {
    const listeners = [];
    const config = { layers: { parcels: { title: 'Parcels', request_params: {} }, other: { title: 'Other' } } };
    const emit = () => listeners.forEach(listener => listener({ featureType: 'parcels' }));
    const lizmap3 = {
        config,
        events: { on: handlers => listeners.push(handlers.layerFilterParamChanged), triggerEvent: emit },
        getNameByTypeName: name => name in config.layers ? name : null,
        triggerLayerFilter: (name, filter, wms) => {
            Object.assign(config.layers[name].request_params, { exp_filter: filter, wms });
            emit();
        },
        deactivateMaplayerFilter: name => { config.layers[name].request_params = {}; },
    };
    const layer = { wmsName: 'parcels', expressionFilter: null };
    const layers = { layerNames: ['parcels', 'other'], getLayerByName: () => layer };
    const state = new QuestionFiltersState();
    const module = new QuestionFilter(state, layers, [{ Name: 'parcels' }, { Name: 'unknown' }], null, null, lizmap3, datavizFilter);
    return {
        state, module,
        filter: () => config.layers.parcels.request_params.exp_filter ?? null,
        setFilter: filter => lizmap3.triggerLayerFilter('parcels', filter, filter),
    };
}

describe('QuestionFilter', function () {
    const filter = expression => ({ expression, conditions: [{}], match: 'all', question: 'q', count: 1 });

    it('Only the layers published in WFS', function () {
        expect(createMap().module.filterableLayers).to.deep.eq([{ name: 'parcels', title: 'Parcels' }]);
    });

    it('Filter a layer and give back its other filter', function () {
        const map = createMap();
        map.state.set('parcels', filter('A'));
        expect(map.filter()).to.be.eq('A');
        expect(map.module.hasOtherFilter('parcels')).to.be.eq(false);
        map.state.clear('parcels');
        expect(map.filter()).to.be.eq(null);

        map.setFilter('X');
        map.state.set('parcels', filter('A'));
        expect(map.filter()).to.be.eq('( X ) AND ( A )');
        expect(map.module.hasOtherFilter('parcels')).to.be.eq(true);
        // Another question replaces the first one
        map.state.set('parcels', filter('B'));
        expect(map.filter()).to.be.eq('( X ) AND ( B )');
        map.state.clear('parcels');
        expect(map.filter()).to.be.eq('X');
    });

    it('Forget the question when another tool replaces the filter', function () {
        const map = createMap();
        map.state.set('parcels', filter('A'));
        map.setFilter('( A ) AND ( X )');
        expect(map.state.get('parcels')).not.to.be.eq(null);
        map.setFilter('X');
        expect(map.state.get('parcels')).to.be.eq(null);
        expect(map.filter()).to.be.eq('X');
    });

    it('Do not keep the selection of a chart as another filter', function () {
        const map = createMap({ getOtherFilter: () => ({ expression: null, wms: null }) });
        map.setFilter('CHART');
        map.state.set('parcels', filter('A'));
        expect(map.filter()).to.be.eq('A');
    });

    it('Conditions in plain language', function () {
        const dict = {
            'ai.filter.or': 'or', 'ai.filter.and': 'and', 'ai.filter.true': 'yes', 'ai.filter.equals': '%f is %v',
            'ai.filter.between': '%f is between %v', 'ai.filter.is_empty': '%f is empty',
        };
        const text = (type, operator, ...values) => conditionText({ label: 'F $& %v', type, operator, values }, dict, 'en-GB');
        expect(text('text', 'equals', '$&', 'b')).to.be.eq('F $& %v is «$&» or «b»');
        expect(text('number', 'between', '1990', '25000.5')).to.be.eq('F $& %v is between 1990 and 25,000.5');
        expect(text('date', 'equals', '2026-12-31')).to.be.eq('F $& %v is 31/12/2026');
        expect(text('boolean', 'equals', 'true')).to.be.eq('F $& %v is yes');
        expect(text('text', 'is_empty')).to.be.eq('F $& %v is empty');
    });

    it('Extent of features', function () {
        expect(featuresExtent([])).to.be.eq(null);
        expect(featuresExtent([{ geometry: null }])).to.be.eq(null);
        expect(featuresExtent([
            { geometry: { coordinates: [1, 5] } }, { geometry: { coordinates: [[[0, 0], [2, 3]]] } },
        ])).to.deep.eq([0, 0, 2, 5]);
    });
});
