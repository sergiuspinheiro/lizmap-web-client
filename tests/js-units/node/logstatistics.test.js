import { expect } from 'chai';

import { axisTop, colorStep, mainPlaces, timeline, topItems } from 'assets/src/modules/LogStatistics.js';

describe('LogStatistics', function () {
    it('counts by day, the empty ones included', function () {
        expect(timeline({ '2027-01-01': 3 }, '2026-12-31', '2027-01-02')).to.deep.equal({
            unit: 'day',
            bars: [{ day: '2026-12-31', count: 0 }, { day: '2027-01-01', count: 3 }, { day: '2027-01-02', count: 0 }],
        });
        // No log yet
        expect(timeline({}, null, null).bars).to.deep.equal([]);
    });

    it('counts by week from Monday', function () {
        const { unit, bars } = timeline({ '2026-11-01': 2, '2026-11-02': 1, '2026-11-08': 4 }, '2026-11-01', '2026-12-31');
        expect(unit).to.equal('week');
        expect(bars.slice(0, 2)).to.deep.equal([{ day: '2026-10-26', count: 2 }, { day: '2026-11-02', count: 5 }]);
        expect(bars).to.have.lengthOf(10);
    });

    it('counts by month', function () {
        const { unit, bars } = timeline({ '2026-01-31': 1, '2026-02-01': 2, '2026-12-31': 5 }, '2026-01-15', '2026-12-31');
        expect(unit).to.equal('month');
        expect(bars).to.have.lengthOf(12);
        expect(bars[0]).to.deep.equal({ day: '2026-01-01', count: 1 });
        expect(bars[1].count).to.equal(2);
        expect(bars[11].count).to.equal(5);
    });

    it('chooses a round top for the axis', function () {
        for (const [max, top] of [[0, 2], [1, 2], [3, 4], [9, 10], [10, 10], [11, 20], [45, 60], [399, 400], [85000, 100000]]) {
            expect(axisTop(max), max).to.equal(top);
        }
    });

    it('sums the other items', function () {
        const items = [5, 4, 3, 2].map(count => ({ count }));
        expect(topItems(items, 2)).to.deep.equal({ shown: items.slice(0, 2), others: 2, othersCount: 5 });
        expect(topItems(items, 3)).to.deep.equal({ shown: items, others: 0, othersCount: 0 });
    });

    it('gives a color to each count', function () {
        expect([0, 1, 20, 21, 100].map(count => colorStep(count, 100, 5))).to.deep.equal([0, 1, 1, 2, 5]);
        expect(colorStep(0, 0, 5)).to.equal(0);
    });

    it('keeps the places with most of the records', function () {
        const places = [70, 15, 10, 5].map(count => ({ count }));
        expect(mainPlaces(places)).to.deep.equal(places.slice(0, 2));
        expect(mainPlaces([])).to.deep.equal([]);
    });
});
