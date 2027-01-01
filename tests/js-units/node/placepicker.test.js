import { expect } from 'chai';

import { isOtherPage } from 'assets/src/modules/PlacePicker.js';

describe('PlacePicker', function () {
    const page = (readyState, URL, hasMap) => ({ readyState, URL, getElementById: id => id === 'newOlMap' && hasMap ? {} : null });

    it('sees when the map was replaced by another page', function () {
        expect(isOtherPage(page('complete', 'https://example.org/', false))).to.equal(true);
    });

    it('waits for the map', function () {
        expect(isOtherPage(page('complete', 'about:blank', false))).to.equal(false);
        expect(isOtherPage(page('loading', 'https://example.org/', false))).to.equal(false);
        expect(isOtherPage(page('complete', 'https://example.org/map', true))).to.equal(false);
        expect(!!isOtherPage(null)).to.equal(false);
    });
});
