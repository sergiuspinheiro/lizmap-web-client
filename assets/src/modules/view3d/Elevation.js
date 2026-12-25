/**
 * @module modules/view3d/Elevation.js
 * @name Elevation
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * Largest side of the window read to get heights, in pixels
 * @type {number}
 */
const MAX_WINDOW = 1024;

/**
 * Points at the same distance from each other, between two points
 * @param {number[]} start - x and y
 * @param {number[]} end   - x and y
 * @param {number}   count - number of points, at least 2
 * @returns {number[][]} the points, the ends included
 */
export function pointsBetween(start, end, count) {
    return Array.from({ length: count }, (_, index) => {
        const ratio = index / (count - 1);
        return [start[0] + (end[0] - start[0]) * ratio, start[1] + (end[1] - start[1]) * ratio];
    });
}

/**
 * The smallest square made of squares of the given size, doubled some times, which contains an extent
 * @param {number[]} extent - west, south, east and north
 * @param {number}   square - size of the squares
 * @returns {{west: number, south: number, size: number, level: number}} the corner, the size and the number of times
 */
export function squareGrid([west, south, east, north], square) {
    const left = Math.floor(west / square) * square;
    const bottom = Math.floor(south / square) * square;
    const count = Math.max(1, Math.ceil(Math.max(east - left, north - bottom) / square));
    const level = Math.ceil(Math.log2(count));
    return { west: left, south: bottom, size: square * 2 ** level, level };
}

/**
 * Number of points of a profile: one by pixel, between 2 and 400
 * @param {number} length     - length of the profile, in map units
 * @param {number} resolution - size of a pixel, in map units
 * @returns {number} the number of points
 */
export function profileCount(length, resolution) {
    return Math.max(2, Math.min(400, Math.ceil(length / (resolution || 1)) + 1));
}

/**
 * Lowest and highest heights
 * @param {Array<number|null>} heights - the heights along a profile
 * @returns {{min: number, max: number}|null} null without any height
 */
export function heightRange(heights) {
    const values = heights.filter(value => value !== null);
    return values.length ? { min: Math.min(...values), max: Math.max(...values) } : null;
}

/**
 * Parts of a line with heights, for the d attribute of a SVG path: the points without height are skipped
 * @param {Array<number|null>} heights            - the heights, at the same distance from each other
 * @param {{min: number, max: number}} range      - the heights at the bottom and at the top
 * @param {number} width  - width of the drawing
 * @param {number} height - height of the drawing
 * @returns {string} the path
 */
export function profilePath(heights, range, width, height) {
    const span = (range.max - range.min) || 1;
    let drawing = false;
    let path = '';
    heights.forEach((value, index) => {
        if (value === null) {
            drawing = false;
            return;
        }
        const x = (index / (heights.length - 1)) * width;
        const y = height - ((value - range.min) / span) * height;
        path += `${drawing ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`;
        drawing = true;
    });
    return path;
}

/**
 * The heights of a GeoTIFF, read by small parts at the best resolution which fits
 * @class
 * @name ElevationModel
 */
export class ElevationModel {
    /**
     * @param {function(): Promise<object>} open - opens the GeoTIFF (geotiff.js)
     */
    constructor(open) {
        this._open = open;
        this._levels = null;
    }

    /**
     * The images of the file, from the most to the least detailed
     * @returns {Promise<object[]>} the images with their resolutions
     */
    _getLevels() {
        this._levels ??= this._readLevels().catch(error => {
            // Try again at the next call
            this._levels = null;
            throw error;
        });
        return this._levels;
    }

    /**
     * Read the headers of the file
     * @returns {Promise<object[]>} the images with their resolutions
     */
    async _readLevels() {
        const tiff = await this._open();
        const first = await tiff.getImage(0);
        const [originX, originY] = first.getOrigin();
        const [resolution] = first.getResolution();
        const levels = [];
        for (let index = 0; index < await tiff.getImageCount(); index++) {
            const image = index ? await tiff.getImage(index) : first;
            levels.push({
                image,
                originX,
                originY,
                width: image.getWidth(),
                height: image.getHeight(),
                resolution: resolution * first.getWidth() / image.getWidth(),
                noData: first.getGDALNoData(),
            });
        }
        return levels.sort((a, b) => a.resolution - b.resolution);
    }

    /**
     * Heights of points
     * @param {number[][]} points - x and y of the points, in the coordinate system of the file
     * @returns {Promise<Array<number|null>>} the heights, null where there is none
     */
    async heights(points) {
        const levels = await this._getLevels();
        const xs = points.map(point => point[0]);
        const ys = points.map(point => point[1]);
        const size = Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys));
        const level = levels.find(item => size / item.resolution < MAX_WINDOW) ?? levels[levels.length - 1];

        const pixels = points.map(([x, y]) => [
            Math.floor((x - level.originX) / level.resolution),
            Math.floor((level.originY - y) / level.resolution),
        ]);
        const inside = pixels.filter(([column, row]) =>
            column >= 0 && row >= 0 && column < level.width && row < level.height);
        if (!inside.length) {
            return points.map(() => null);
        }
        const columns = inside.map(pixel => pixel[0]);
        const rows = inside.map(pixel => pixel[1]);
        const box = [Math.min(...columns), Math.min(...rows), Math.max(...columns) + 1, Math.max(...rows) + 1];
        const [values] = await level.image.readRasters({ window: box });

        return pixels.map(([column, row]) => {
            if (column < box[0] || row < box[1] || column >= box[2] || row >= box[3]) {
                return null;
            }
            const value = values[(row - box[1]) * (box[2] - box[0]) + column - box[0]];
            return Number.isFinite(value) && value !== level.noData ? value : null;
        });
    }
}
