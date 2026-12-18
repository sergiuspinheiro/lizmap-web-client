import { expect } from 'chai';

import { encodeState, decodeState, stateParam, MAX_PARAM_LENGTH } from 'assets/src/modules/GeoportalLink.js';

describe('GeoportalLink', function () {

    it('encodes and decodes a state with accents', function () {
        const state = { external: [{ type: 'wms', url: 'https://example.pt/wms', layer: 'ortos', title: 'Ortofotomapa de Óbidos' }] };
        const encoded = encodeState(state);
        expect(encoded).to.match(/^[A-Za-z0-9_-]+$/);
        expect(decodeState(encoded)).to.deep.equal(state);
    });

    it('does not read a broken value', function () {
        expect(decodeState('%%%')).to.be.null;
        expect(decodeState(encodeState([1, 2]))).to.be.null;
    });

    it('shares nothing when the tools are not used', function () {
        expect(stateParam({ catalog: [], external: [], compare: null })).to.equal('');
        expect(stateParam({ catalog: [], external: [], compare: { active: false, external: [] } })).to.equal('');
    });

    it('keeps the catalog layers and an active comparison', function () {
        const value = stateParam({
            catalog: [{ repository: 'pdm', project: 'obidos', layer: 'ordenamento', style: '', opacity: 1 }],
            external: [],
            compare: { active: true, left: 'ortos2025', right: 'ortos2018', position: 40, external: [] },
        });
        const state = decodeState(value);
        expect(state.catalog[0].layer).to.equal('ordenamento');
        expect(state.compare.position).to.equal(40);
        expect(state).to.not.have.property('external');
    });

    it('leaves out the vector styles of a too long state', function () {
        const vectorStyle = { rules: 'x'.repeat(MAX_PARAM_LENGTH) };
        const value = stateParam({
            catalog: [],
            external: [{ type: 'wfs', url: 'https://example.pt/wfs', layer: 'edificado', vectorStyle }],
            compare: null,
        });
        const state = decodeState(value);
        expect(state.external[0].layer).to.equal('edificado');
        expect(state.external[0].vectorStyle).to.be.null;
    });
});
