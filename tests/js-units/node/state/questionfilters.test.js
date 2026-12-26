import { expect } from 'chai';

import { QuestionFiltersState } from 'assets/src/modules/state/QuestionFilters.js';

describe('QuestionFiltersState', function () {
    const filter = { question: 'q', expression: '"a" = 1', match: 'all', conditions: [{ field: 'a' }], count: 1 };

    it('Set and clear', function () {
        const state = new QuestionFiltersState();
        const events = [];
        state.addListener(evt => events.push([evt.layerName, evt.replaced]), 'question.filter.changed');
        expect(state.get('layer')).to.be.eq(null);
        state.set('layer', filter);
        expect(state.get('layer')).to.be.eq(filter);
        expect(state.layerNames).to.deep.eq(['layer']);
        state.clear('layer');
        state.clear('layer');
        state.set('layer', filter);
        state.clear('layer', true);
        expect(state.layerNames).to.deep.eq([]);
        expect(events).to.deep.eq([['layer', false], ['layer', false], ['layer', false], ['layer', true]]);
    });

    it('TypeError', function () {
        const state = new QuestionFiltersState();
        expect(() => state.set('', filter)).to.throw(TypeError);
        expect(() => state.set('layer', null)).to.throw(TypeError);
        expect(() => state.set('layer', { ...filter, expression: ' ' })).to.throw(TypeError);
        expect(() => state.set('layer', { ...filter, conditions: [] })).to.throw(TypeError);
    });
});
