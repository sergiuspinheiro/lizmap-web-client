import { expect } from 'chai';

import {
    assignColors, axisTop, calendar, colorStep, mainPlaces, periodLength, shiftDays, sumDays, timeline, topItems, treemap, weekdayCounts,
} from 'assets/src/modules/LogStatistics.js';

describe('LogStatistics', function () {
    it('counts by day, the empty ones included', function () {
        expect(timeline({ '2027-01-01': 3 }, '2026-12-31', '2027-01-02')).to.deep.equal({
            unit: 'day',
            bars: [
                { day: '2026-12-31', count: 0, partial: false },
                { day: '2027-01-01', count: 3, partial: false },
                { day: '2027-01-02', count: 0, partial: false },
            ],
        });
        // No log yet
        expect(timeline({}, null, null).bars).to.deep.equal([]);
    });

    it('counts by week from Monday', function () {
        const { unit, bars } = timeline({ '2026-11-01': 2, '2026-11-02': 1, '2026-11-08': 4 }, '2026-11-01', '2026-12-31');
        expect(unit).to.equal('week');
        expect(bars.slice(0, 2)).to.deep.equal([{ day: '2026-10-26', count: 2, partial: true }, { day: '2026-11-02', count: 5, partial: false }]);
        expect(bars).to.have.lengthOf(10);
    });

    it('counts by month', function () {
        const { unit, bars } = timeline({ '2026-01-31': 1, '2026-02-01': 2, '2026-12-31': 5 }, '2026-01-15', '2026-12-31');
        expect(unit).to.equal('month');
        expect(bars).to.have.lengthOf(12);
        expect(bars[0]).to.deep.equal({ day: '2026-01-01', count: 1, partial: true });
        expect(bars[1].count).to.equal(2);
        expect(bars[11].count).to.equal(5);
    });

    it('tells which bars are not over', function () {
        const partial = (from, to, today) => timeline({}, from, to, today).bars.map(bar => bar.partial);
        expect(partial('2027-01-01', '2027-01-02', '2027-01-02')).to.deep.equal([false, true]);
        expect(partial('2027-01-01', '2027-01-02', '2027-01-03')).to.deep.equal([false, false]);
        // The month of today, even on its last day
        expect(partial('2026-01-01', '2026-12-31', '2026-12-31').lastIndexOf(false)).to.equal(10);
        expect(partial('2026-01-01', '2026-12-31', '2027-01-01')).to.not.include(true);
    });

    it('puts the period before over this one', function () {
        expect(shiftDays({ '2026-12-26': 4, '2026-12-28': 1 }, '2026-12-22', '2026-12-29')).to.deep.equal({ '2027-01-02': 4, '2027-01-04': 1 });
    });

    it('sums the subjects by day', function () {
        expect(sumDays([{ '2027-01-01': 1 }, { '2027-01-01': 2, '2027-01-02': 3 }])).to.deep.equal({ '2027-01-01': 3, '2027-01-02': 3 });
        expect(sumDays([])).to.deep.equal({});
    });

    it('counts the days of the week of a period', function () {
        // From a Thursday to a Friday
        expect(weekdayCounts('2026-12-03', '2027-01-01')).to.deep.equal([4, 4, 4, 5, 5, 4, 4]);
        expect(weekdayCounts('2027-01-02', '2027-01-02')).to.deep.equal([0, 0, 0, 0, 0, 1, 0]);
        expect(periodLength('2026-12-03', '2027-01-01')).to.equal(30);
    });

    it('keeps the color of a value', function () {
        const memory = new Map();
        expect(Array.from(assignColors(memory, ['a', 'b', 'c'], 3))).to.deep.equal([['a', 1], ['b', 2], ['c', 3]]);
        expect(Array.from(assignColors(memory, ['c', 'a'], 3).values())).to.deep.equal([3, 1]);
        // d takes the free color, and keeps it until it is the one of another value shown
        expect(assignColors(memory, ['d', 'a', 'c'], 3).get('d')).to.equal(2);
        const colors = assignColors(memory, ['b', 'd', 'c'], 3);
        expect([colors.get('b'), colors.get('d'), colors.get('c')]).to.deep.equal([2, 1, 3]);
    });

    it('chooses a round top for the axis', function () {
        for (const [max, top] of [[0, 2], [1, 2], [3, 4], [9, 10], [10, 10], [11, 20], [45, 60], [399, 400], [85000, 100000], [1.4, 2], [0.3, 0.4]]) {
            expect(axisTop(max), max).to.equal(top);
        }
    });

    it('sums the other items', function () {
        const items = [5, 4, 3, 2].map(count => ({ count }));
        expect(topItems(items, 2)).to.deep.equal({ shown: items.slice(0, 2), others: 2, othersCount: 5 });
        expect(topItems(items, 3)).to.deep.equal({ shown: items, others: 0, othersCount: 0 });
        // The item chosen is always shown
        const named = [5, 4, 3, 2].map((count, index) => ({ value: `v${index}`, count }));
        expect(topItems(named, 1, 'v2')).to.deep.equal({ shown: [named[0], named[2]], others: 2, othersCount: 6 });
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

    it('makes a calendar from Monday, cut in parts', function () {
        // From a Friday to a Saturday, two weeks later
        const parts = calendar({ '2027-01-01': 3, '2027-01-16': 2 }, '2027-01-01', '2027-01-16', 2);
        expect(parts.map(weeks => weeks.length)).to.deep.equal([2, 1]);
        expect(parts[0][0].map(({ count }) => count)).to.deep.equal([null, null, null, null, 3, 0, 0]);
        expect(parts[1][0][0].day).to.equal('2027-01-11');
        expect(parts[1][0].map(({ count }) => count)).to.deep.equal([0, 0, 0, 0, 0, 2, null]);
    });

    it('cuts tiles whose areas follow the values', function () {
        const values = [60, 20, 10, 6, 4];
        const tiles = treemap(values, 1.6);
        tiles.forEach(({ left, top, width, height }, index) => {
            expect(width * height / 100).to.be.closeTo(values[index], 0.001);
            expect(Math.min(left, top)).to.be.at.least(0);
            expect(Math.max(left + width, top + height)).to.be.at.most(100.001);
            // No tile over another one
            for (const other of tiles.slice(index + 1)) {
                const apart = left + width <= other.left + 0.001 || other.left + other.width <= left + 0.001
                    || top + height <= other.top + 0.001 || other.top + other.height <= top + 0.001;
                expect(apart).to.equal(true);
            }
        });
        expect(treemap([5], 1.6)).to.deep.equal([{ left: 0, top: 0, width: 100, height: 100 }]);
        expect(treemap([], 1.6)).to.deep.equal([]);
    });
});
