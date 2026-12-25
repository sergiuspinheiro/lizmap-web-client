import { expect } from 'chai';

import { parseMinutes, startPlace } from 'assets/src/modules/Isochrones.js';

describe('Isochrones', function () {
    it('Minutes', function () {
        expect(parseMinutes('10, 5;15 5')).to.deep.eq([5, 10, 15]);
        expect(parseMinutes(' 60 ')).to.deep.eq([60]);
        for (const text of ['', ',', '0', '61', '5.5', 'a', '-5', '1 2 3 4 5']) {
            expect(parseMinutes(text), text).to.be.eq(null);
        }
    });

    it('Starting place', function () {
        const point = { type: 'Point', coordinates: [1, 2] };
        const polygon = { type: 'Polygon', coordinates: [[[0, 0], [4, 0], [4, 2], [0, 2], [0, 0]]] };
        const line = { type: 'LineString', coordinates: [[0, 0], [4, 0]] };
        expect(startPlace([])).to.be.eq(null);
        expect(startPlace([point, polygon])).to.deep.eq([1, 2]);
        expect(startPlace([point, { type: 'Point', coordinates: [3, 4] }])).to.deep.eq([3, 4]);
        expect(startPlace([polygon])).to.deep.eq([2, 1]);
        expect(startPlace([polygon, line])).to.deep.eq([2, 0]);
        // On one of the lines
        expect(startPlace([{ type: 'MultiLineString', coordinates: [[[0, 0], [4, 0]], [[0, 3], [4, 3]]] }])[1]).to.be.oneOf([0, 3]);
    });
});
