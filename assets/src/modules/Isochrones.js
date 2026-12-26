/**
 * @module modules/Isochrones.js
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import GeoJSON from 'ol/format/GeoJSON.js';

/** The means of transport known by the server */
export const MODES = ['walk', 'bicycle', 'car'];

/** Maximum number of minutes: the one of the server */
export const MAX_MINUTES = 60;

/** Maximum number of areas: the one of the server */
export const MAX_AREAS = 4;

/**
 * Read the minutes typed by the user
 * @param {string} text - numbers separated by commas, semicolons or spaces
 * @returns {?Array<number>} the minutes, ascending and without duplicates, null if they are not valid
 */
export function parseMinutes(text) {
    const items = text.split(/[\s,;]+/).filter(Boolean);
    const minutes = [...new Set(items.map(Number))].sort((a, b) => a - b);
    const valid = minutes.length > 0 && minutes.length <= MAX_AREAS
        && minutes.every(value => Number.isInteger(value) && value >= 1 && value <= MAX_MINUTES);
    return valid ? minutes : null;
}

/**
 * The starting place of the areas: the last point drawn, else the middle of the last geometry
 * @param {Array<object>} geometries - the GeoJSON geometries drawn
 * @returns {?Array<number>} the coordinates, null without geometry
 */
export function startPlace(geometries) {
    const last = geometries.findLast(geometry => geometry.type === 'Point') ?? geometries.at(-1);
    if (!last) {
        return null;
    }
    const geometry = new GeoJSON().readGeometry(last);
    switch (geometry.getType()) {
        case 'Point':
            return geometry.getCoordinates().slice(0, 2);
        case 'Polygon':
            return geometry.getInteriorPoint().getCoordinates().slice(0, 2);
        case 'LineString':
            return geometry.getCoordinateAt(0.5).slice(0, 2);
        default: {
            const [xmin, ymin, xmax, ymax] = geometry.getExtent();
            return geometry.getClosestPoint([(xmin + xmax) / 2, (ymin + ymax) / 2]).slice(0, 2);
        }
    }
}
