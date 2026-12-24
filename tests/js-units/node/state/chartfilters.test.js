import { expect } from 'chai';

import { ChartFiltersState } from 'assets/src/modules/state/ChartFilters.js';

describe('ChartFiltersState', function () {
    const kind = { plotId: '0', field: 'kind', selection: { values: ['a'] } };
    const area = { plotId: '1', field: 'area', selection: { min: 1, max: 2 } };

    it('Default', function () {
        const state = new ChartFiltersState();
        expect(state.isFiltered('layer')).to.be.eq(false);
        expect(state.getFilters('layer')).to.deep.eq([]);
        expect(state.getExpression('layer')).to.be.eq(null);
    });

    it('Combine the charts of a layer', function () {
        const state = new ChartFiltersState();
        const events = [];
        state.addListener(evt => events.push(evt.layerName), 'chart.filters.changed');
        state.toggle('layer', kind);
        state.toggle('layer', area);
        expect(state.isFiltered('layer')).to.be.eq(true);
        expect(state.isFiltered('other')).to.be.eq(false);
        expect(state.getExpression('layer')).to.be.eq('( "kind" = \'a\' ) AND ( "area" >= 1 AND "area" <= 2 )');
        // Without the one of a plot
        expect(state.getExpression('layer', '1')).to.be.eq('"kind" = \'a\'');
        expect(state.getExpression('layer', '0')).to.be.eq('"area" >= 1 AND "area" <= 2');
        expect(events).to.deep.eq(['layer', 'layer']);
    });

    it('Replace, unselect and clear', function () {
        const state = new ChartFiltersState();
        const events = [];
        state.addListener(evt => events.push(evt.layerName), 'chart.filters.changed');
        state.toggle('layer', kind);
        state.toggle('layer', { ...kind, selection: { values: ['b'] } });
        expect(state.getExpression('layer')).to.be.eq('"kind" = \'b\'');
        state.toggle('layer', { ...kind, selection: { values: ['b'] } });
        expect(state.isFiltered('layer')).to.be.eq(false);

        state.toggle('layer', kind);
        state.toggle('layer', area);
        state.clear('layer', '0');
        expect(state.getFilters('layer')).to.deep.eq([area]);
        state.clear('layer');
        expect(state.isFiltered('layer')).to.be.eq(false);
        expect(events).to.have.length(7);

        // Nothing to clear: no event
        state.clear('layer');
        state.clear('layer', '0');
        expect(events).to.have.length(7);
    });

    it('TypeError', function () {
        const state = new ChartFiltersState();
        expect(() => state.toggle('', kind)).to.throw(TypeError);
        expect(() => state.toggle('layer', { plotId: '0', field: 'kind' })).to.throw(TypeError);
        expect(() => state.toggle('layer', { ...kind, selection: { values: [] } })).to.throw(TypeError);
        expect(() => state.toggle('layer', { ...kind, plotId: 0 })).to.throw(TypeError);
    });
});
