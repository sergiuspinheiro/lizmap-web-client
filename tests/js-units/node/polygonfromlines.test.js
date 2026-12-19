import { expect } from 'chai';
import {
    linesFromFeatures, snapLineEnds, clipLines, freeEndsNear, polygonsFromLines, smallestPolygonContaining, polygonAtPoint,
} from 'assets/src/modules/PolygonFromLines.js';

const line = (coordinates) => ({ type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates } });
const round = (n) => Math.round(n * 1e6) / 1e6 + 0;

describe('PolygonFromLines', function () {

    it('Lines of the features', function () {
        const lines = linesFromFeatures([
            line([[0, 0, 5], [0, 0, 6], [10, 0, 7]]),
            { type: 'Feature', geometry: { type: 'Polygon', coordinates: [[[0, 0], [1, 0], [1, 1], [0, 0]]] } },
            { type: 'MultiLineString', coordinates: [[[0, 0], [2, 2]], [[3, 3]]] },
            { type: 'Feature', geometry: { type: 'Point', coordinates: [5, 5] } },
            { type: 'Feature', geometry: null },
        ]);
        expect(lines).to.deep.equal([
            [[0, 0], [10, 0]],
            [[0, 0], [1, 0], [1, 1], [0, 0]],
            [[0, 0], [2, 2]],
        ]);
    });

    it('Only the free ends are snapped', function () {
        const lines = [
            [[-5, 0], [0, 0], [10, 0]],
            [[0, 0.05], [0, 10]],
        ];
        const snapped = snapLineEnds(lines, 0.1);
        // the end moves to the vertex, the other line is kept
        expect(snapped[0]).to.deep.equal([[-5, 0], [0, 0], [10, 0]]);
        expect(snapped[1]).to.deep.equal([[0, 0], [0, 10]]);
        // the input is not modified
        expect(lines[1][0]).to.deep.equal([0, 0.05]);
        // too far
        expect(snapLineEnds(lines, 0.01)[1][0]).to.deep.equal([0, 0.05]);
        // no tolerance
        expect(snapLineEnds(lines, 0)[1][0]).to.deep.equal([0, 0.05]);
    });

    it('An end is snapped to the middle of a segment', function () {
        const snapped = snapLineEnds([
            [[0, 0], [10, 0]],
            [[3, 0.05], [3, 10]],
        ], 0.1);
        expect(snapped[1]).to.deep.equal([[3, 0], [3, 10]]);
        // the point is inserted in the segment
        expect(snapped[0]).to.deep.equal([[0, 0], [3, 0], [10, 0]]);
    });

    it('Two close free ends meet', function () {
        const snapped = snapLineEnds([
            [[0, 10], [0, 5.02]],
            [[0, 4.98], [0, 0]],
        ], 0.1);
        expect(snapped[0][1]).to.deep.equal(snapped[1][0]);
    });

    it('A vertex is preferred to a segment', function () {
        const snapped = snapLineEnds([
            [[-5, 0], [0, 0], [10, 0]],
            [[0.05, 0.05], [5, 5]],
        ], 0.1);
        expect(snapped[1][0]).to.deep.equal([0, 0]);
        expect(snapped[0]).to.deep.equal([[-5, 0], [0, 0], [10, 0]]);
    });

    it('Polygons from crossing lines without common vertex', function () {
        const features = [
            line([[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]]),
            line([[5, -2], [5, 12]]),
        ];
        const polygons = polygonsFromLines(features);
        expect(polygons).to.have.length(2);
        expect(polygons.map(p => round(p.area))).to.deep.equal([50, 50]);
    });

    it('Gaps are closed with the tolerance, the area is exact', function () {
        const features = [
            // the bottom line goes beyond the corner, the left side stops before it
            line([[-1, 0], [10, 0], [10, 10], [0, 10], [0, 0.05]]),
            line([[3, 10], [3, 0.05]]),
        ];
        expect(polygonsFromLines(features, 0)).to.have.length(0);
        const polygons = polygonsFromLines(features, 0.1);
        expect(polygons.map(p => round(p.area)).sort()).to.deep.equal([30, 70]);
    });

    it('Two free ends at a corner meet at the corner', function () {
        // the first side stops after the corner, the last one before it
        const snapped = snapLineEnds([
            [[-0.05, 0], [10, 0], [10, 10], [0, 10], [0, 0.05]],
        ], 0.1);
        expect(snapped[0][0].map(round)).to.deep.equal([0, 0]);
        expect(snapped[0][4].map(round)).to.deep.equal([0, 0]);

        const features = [
            line([[0, 0], [10, 0], [10, 10], [0, 10], [0, 0.2]]),
            line([[5, -2], [5, 12]]),
        ];
        const polygons = polygonsFromLines(features, 0.5);
        // the sides are not moved: the areas are exact
        expect(polygons.map(p => round(p.area))).to.deep.equal([50, 50]);
    });

    it('Two parallel free ends meet on one of them', function () {
        const snapped = snapLineEnds([
            [[0, 10], [0, 5]],
            [[0.05, 5], [0.05, 0]],
        ], 0.1);
        expect(snapped[0][1]).to.deep.equal(snapped[1][0]);
    });

    it('The smallest polygon containing the point', function () {
        const polygons = polygonsFromLines([
            // a square and a smaller square inside
            line([[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]]),
            line([[4, 4], [6, 4], [6, 6], [4, 6], [4, 4]]),
        ]);
        expect(polygons).to.have.length(2);
        const inner = smallestPolygonContaining(polygons, [5, 5]);
        expect(round(polygons[inner].area)).to.equal(4);
        // outside the inner square: the outer polygon, with a hole
        const outer = smallestPolygonContaining(polygons, [1, 1]);
        expect(round(polygons[outer].area)).to.equal(96);
        expect(polygons[outer].coordinates).to.have.length(2);
        expect(smallestPolygonContaining(polygons, [20, 20])).to.equal(-1);
    });

    it('Polygon at a point', function () {
        const features = [
            line([[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]]),
            line([[5, -2], [5, 12]]),
        ];
        const polygon = polygonAtPoint(features, [7, 5], { extent: [-100, -100, 100, 100] });
        expect(round(polygon.area)).to.equal(50);
        expect(polygon.extent.map(round)).to.deep.equal([5, 0, 10, 10]);
        expect(polygon.touchesExtent).to.be.false;
        const ring = polygon.coordinates[0];
        expect(ring[0]).to.deep.equal(ring[ring.length - 1]);

        // the polygon reaches the border of the area where the lines were fetched
        expect(polygonAtPoint(features, [7, 5], { extent: [0, 0, 10, 20] }).touchesExtent).to.be.true;

        // outside
        expect(polygonAtPoint(features, [20, 5])).to.be.null;
        // nothing
        expect(polygonAtPoint([], [0, 0])).to.be.null;
    });

    it('Polygon boundaries are used as lines', function () {
        const features = [
            { type: 'Feature', geometry: { type: 'Polygon', coordinates: [[[0, 0], [4, 0], [4, 10], [0, 10], [0, 0]]] } },
            { type: 'Feature', geometry: { type: 'Polygon', coordinates: [[[6, 0], [10, 0], [10, 10], [6, 10], [6, 0]]] } },
            line([[0, 10], [10, 10]]),
            line([[0, 0], [10, 0]]),
        ];
        // the gap between the two polygons
        const polygon = polygonAtPoint(features, [5, 5]);
        expect(round(polygon.area)).to.equal(20);
    });

    it('Clip lines to an extent', function () {
        const clipped = clipLines([
            [[-5, 5], [5, 5], [5, 15], [15, 15], [15, 5]],
            [[2, 2], [8, 8]],
            [[20, 20], [30, 30]],
        ], [0, 0, 10, 10]);
        expect(clipped).to.deep.equal([
            [[0, 5], [5, 5], [5, 10]],
            [[2, 2], [8, 8]],
        ]);
    });

    it('A big polygon among small ones is found whole', function () {
        // grid of 1x1 cells on 0..40, without the lines inside the square 10..30
        const features = [];
        for (let i = 0; i <= 40; i++) {
            if (i > 10 && i < 30) {
                features.push(line([[i, 0], [i, 10]]), line([[i, 30], [i, 40]]));
                features.push(line([[0, i], [10, i]]), line([[30, i], [40, i]]));
            } else {
                features.push(line([[i, 0], [i, 40]]), line([[0, i], [40, i]]));
            }
        }
        const polygon = polygonAtPoint(features, [20.5, 20.5]);
        expect(round(polygon.area)).to.equal(400);
        expect(polygon.extent).to.deep.equal([10, 10, 30, 30]);
        const small = polygonAtPoint(features, [0.5, 0.5]);
        expect(round(small.area)).to.equal(1);
    });

    it('Free ends near a point', function () {
        const features = [
            // a square open at the top left corner, the gap is bigger than the tolerance
            line([[0, 9], [0, 0], [10, 0], [10, 10], [1, 10]]),
            // a line far away
            line([[50, 50], [60, 50]]),
            // a line crossing the border of the window
            line([[10, 5], [30, 5]]),
        ];
        expect(polygonAtPoint(features, [2, 2], { tolerance: 0.1 })).to.be.null;
        const ends = freeEndsNear(features, [2, 2], { tolerance: 0.1, window: [-20, -20, 20, 20] });
        // the ends of the gap first, the end of the line crossing the border is not free
        expect(ends.slice(0, 2)).to.have.deep.members([[0, 9], [1, 10]]);
        expect(ends).to.not.deep.include([20, 5]);
        expect(ends).to.not.deep.include([10, 5]);
        expect(ends).to.not.deep.include([50, 50]);
        expect(freeEndsNear(features, [2, 2], { max: 1 })).to.have.length(1);
    });
});
