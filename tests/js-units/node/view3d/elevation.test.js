import { expect } from 'chai';

import {
    ElevationModel, heightRange, pointsBetween, profileCount, profilePath, squareGrid,
} from 'assets/src/modules/view3d/Elevation.js';

/**
 * A GeoTIFF whose value is column + 10000 * row, at the given sizes
 * @param {number[]} sizes - width and height of the images
 * @param {object[]} reads - receives the windows read
 * @returns {object} the file
 */
function fakeTiff(sizes, reads) {
    const image = size => ({
        getWidth: () => size,
        getHeight: () => size,
        getOrigin: () => [1000, 5000, 0],
        getResolution: () => [0.5, -0.5, 0],
        getGDALNoData: () => -9999,
        readRasters: async ({ window: [left, top, right, bottom] }) => {
            reads.push({ size, window: [left, top, right, bottom] });
            const values = [];
            for (let row = top; row < bottom; row++) {
                for (let column = left; column < right; column++) {
                    values.push(column === 7 ? -9999 : column + 10000 * row);
                }
            }
            return [values];
        },
    });
    return { getImageCount: async () => sizes.length, getImage: async index => image(sizes[index]) };
}

describe('3D view: elevation', function () {
    it('gives the height of a place at the full resolution', async function () {
        const reads = [];
        const model = new ElevationModel(async () => fakeTiff([4000, 2000], reads));
        expect(await model.heights([[1001.2, 4999.2]])).to.deep.equal([10002]);
        expect(reads).to.deep.equal([{ size: 4000, window: [2, 1, 3, 2] }]);
    });

    it('gives null out of the data and where there is no value', async function () {
        const reads = [];
        const model = new ElevationModel(async () => fakeTiff([4000], reads));
        expect(await model.heights([[1003.6, 5000], [1000.1, 4999.9], [999, 4999]])).to.deep.equal([null, 0, null]);
        expect(await model.heights([[0, 0]])).to.deep.equal([null]);
        expect(reads).to.have.length(1);
    });

    it('reads a less detailed image for a long profile', async function () {
        const reads = [];
        const model = new ElevationModel(async () => fakeTiff([4000, 2000, 1000], reads));
        await model.heights([[1000, 5000], [1900, 4500]]);
        expect(reads[0].size).to.equal(2000);
        await model.heights([[1000, 5000], [2999, 3001]]);
        expect(reads[1].size).to.equal(1000);
    });

    it('opens the file again after an error', async function () {
        let calls = 0;
        const model = new ElevationModel(async () => {
            if (!calls++) {
                throw new Error('offline');
            }
            return fakeTiff([10], []);
        });
        let failed = false;
        await model.heights([[1000, 5000]]).catch(() => { failed = true; });
        expect(failed).to.equal(true);
        expect(await model.heights([[1000, 5000]])).to.deep.equal([0]);
    });

    it('places the points of a profile', function () {
        expect(pointsBetween([0, 0], [10, 20], 3)).to.deep.equal([[0, 0], [5, 10], [10, 20]]);
        expect(profileCount(0, 0.5)).to.equal(2);
        expect(profileCount(10, 0.5)).to.equal(21);
        expect(profileCount(100000, 0.5)).to.equal(400);
    });

    it('draws a profile, with holes', function () {
        expect(heightRange([null, 5, 1])).to.deep.equal({ min: 1, max: 5 });
        expect(heightRange([null])).to.equal(null);
        expect(profilePath([0, 10, null, 5, 0], { min: 0, max: 10 }, 40, 10))
            .to.equal('M0.0 10.0L10.0 0.0M30.0 5.0L40.0 10.0');
        expect(profilePath([3, 3], { min: 3, max: 3 }, 10, 10)).to.equal('M0.0 10.0L10.0 10.0');
    });

    it('covers the data with squares of the files', function () {
        expect(squareGrid([-91000, -37000, -85000, -31000], 1000))
            .to.deep.equal({ west: -91000, south: -37000, size: 8000, level: 3 });
        expect(squareGrid([-90500, 100, -90400, 200], 1000)).to.deep.equal({ west: -91000, south: 0, size: 1000, level: 0 });
    });
});
