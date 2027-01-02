import { expect } from 'chai';

import {
    getCategoryField, getSelectionExpression, getSelectionFromPoints, getSelectionLabel,
    getTraceCategories, isHorizontal, isSameSelection, isSelected
} from 'assets/src/modules/filter/ChartSelection.js';

describe('ChartSelection', function () {
    it('getCategoryField', function () {
        expect(getCategoryField({ type: 'bar', x_field: 'kind' })).to.be.eq('kind');
        expect(getCategoryField({ type: 'pie', x_field: 'kind', aggregation: 'count' })).to.be.eq('kind');
        expect(getCategoryField({ type: 'histogram', x_field: 'area' })).to.be.eq('area');
        expect(getCategoryField({ type: 'scatter', x_field: 'year', aggregation: 'sum' })).to.be.eq('year');
        // One mark by feature
        expect(getCategoryField({ type: 'scatter', x_field: 'year', aggregation: '' })).to.be.eq(null);
        expect(getCategoryField({ type: 'box', x_field: 'kind' })).to.be.eq(null);
        expect(getCategoryField({ type: 'sunburst', x_field: 'kind' })).to.be.eq(null);
        expect(getCategoryField({ type: 'html', x_field: 'kind' })).to.be.eq(null);
        expect(getCategoryField({ type: 'bar', x_field: '' })).to.be.eq(null);
        expect(getCategoryField({ type: 'bar', x_field: 'a,b' })).to.be.eq(null);
        expect(getCategoryField(undefined)).to.be.eq(null);
    });

    it('getTraceCategories', function () {
        expect(getTraceCategories({ type: 'bar', x: ['a'], y: [1], orientation: 'v' })).to.deep.eq(['a']);
        expect(getTraceCategories({ type: 'bar', x: [1], y: ['a'], orientation: 'h' })).to.deep.eq(['a']);
        expect(getTraceCategories({ type: 'pie', labels: ['a'], values: [1] })).to.deep.eq(['a']);
        expect(getTraceCategories({ type: 'pie' })).to.deep.eq([]);
    });

    it('reads the categories of a line combined with horizontal bars', function () {
        const bars = { type: 'bar', x: [1, 2], y: ['a', 'b'], orientation: 'h' };
        const line = { type: 'scattergl', x: [10, 20], y: ['a', 'b'] };
        expect(isHorizontal([line, bars])).to.be.eq(true);
        expect(isHorizontal([line])).to.be.eq(false);
        expect(isHorizontal(undefined)).to.be.eq(false);
        expect(getTraceCategories(line, true)).to.deep.eq(['a', 'b']);
        expect(getSelectionFromPoints([{ data: line, pointNumber: 1 }], true)).to.deep.eq({ values: ['b'] });
        expect(getSelectionFromPoints([{ data: line, pointNumber: 1 }], false)).to.deep.eq({ values: [20] });
    });

    it('getSelectionFromPoints', function () {
        const bar = { type: 'bar', x: ['2020-01-15', '2021-01-15', null], y: [1, 2, 3], orientation: 'v' };
        // The value of the data is used, not the one formatted for the axis
        expect(getSelectionFromPoints([{ data: bar, pointNumber: 1, x: '2021-01-15 00:00' }]))
            .to.deep.eq({ values: ['2021-01-15'] });
        expect(getSelectionFromPoints([{ data: bar, pointNumber: 2 }])).to.be.eq(null);
        expect(getSelectionFromPoints([])).to.be.eq(null);
        expect(getSelectionFromPoints(undefined)).to.be.eq(null);

        const pie = { type: 'pie', labels: ['a', 'b', 'a'], values: [1, 2, 3] };
        expect(getSelectionFromPoints([{ data: pie, pointNumber: 0, pointNumbers: [0, 2] }]))
            .to.deep.eq({ values: ['a'] });

        const histogram = { type: 'histogram', x: [4, 12.5, 11, 30, 11] };
        expect(getSelectionFromPoints([{ data: histogram, pointNumbers: [1, 2, 4] }]))
            .to.deep.eq({ min: 11, max: 12.5 });
        expect(getSelectionFromPoints([{ data: { type: 'histogram', x: ['a', 'b', 'a'] }, pointNumbers: [0, 2] }]))
            .to.deep.eq({ values: ['a'] });
    });

    it('isSelected & isSameSelection', function () {
        expect(isSelected({ values: ['a', 'b'] }, 'b')).to.be.eq(true);
        expect(isSelected({ values: ['1'] }, 1)).to.be.eq(false);
        expect(isSelected({ min: 1, max: 3 }, 3)).to.be.eq(true);
        expect(isSelected({ min: 1, max: 3 }, 3.1)).to.be.eq(false);
        expect(isSelected({ min: -1, max: 3 }, null)).to.be.eq(false);
        expect(isSameSelection({ values: ['a'] }, { values: ['a'] })).to.be.eq(true);
        expect(isSameSelection({ values: ['a'] }, { values: ['b'] })).to.be.eq(false);
    });

    it('getSelectionExpression', function () {
        expect(getSelectionExpression('kind', { values: ['a'] })).to.be.eq('"kind" = \'a\'');
        expect(getSelectionExpression('kind', { values: ["l'eau"] })).to.be.eq('"kind" = \'l\'\'eau\'');
        expect(getSelectionExpression('a "b"', { values: [2020] })).to.be.eq('"a ""b""" = 2020');
        expect(getSelectionExpression('ok', { values: [false] })).to.be.eq('"ok" = \'false\'');
        expect(getSelectionExpression('kind', { values: ['a', 'b'] })).to.be.eq('"kind" IN ( \'a\' , \'b\' )');
        // QGIS Server splits the filters at the semicolons
        expect(getSelectionExpression('kind', { values: ['a; b'] })).to.be.eq('"kind" LIKE \'a_ b\'');
        expect(getSelectionExpression('kind', { values: ['a;b', 'c'] })).to.be.eq('"kind" = \'c\' OR "kind" LIKE \'a_b\'');
        expect(getSelectionExpression('area', { min: 0.5, max: 10 })).to.be.eq('"area" >= 0.5 AND "area" <= 10');
    });

    it('getSelectionLabel', function () {
        expect(getSelectionLabel({ values: ['a', 2020] })).to.be.eq('a, 2020');
        expect(getSelectionLabel({ min: 0.5, max: 10 }, 'pt-PT')).to.be.eq('0,5 – 10');
        expect(getSelectionLabel({ min: 5, max: 5 }, 'en-US')).to.be.eq('5');
    });
});
