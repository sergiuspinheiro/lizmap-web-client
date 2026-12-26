/**
 * @module modules/SiteInfo.js
 * @name SiteInfo
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import proj4 from 'proj4';

/** PT-TM06/ETRS89 (EPSG:3763), the projection of the official maps of mainland Portugal */
const PT_TM06 = '+proj=tmerc +lat_0=39.66825833333333 +lon_0=-8.133108333333334 +k=1 +x_0=0 +y_0=0 +ellps=GRS80 +units=m +no_defs';

/** The limits of mainland Portugal in PT-TM06, in meters: xmin, ymin, xmax, ymax */
const PT_TM06_EXTENT = [-130000, -302000, 165000, 280000];

/** Number of attributes shown before the "More details" part of a result */
export const MAIN_ATTRIBUTES = 5;

/** Maximum number of places proposed by a search */
export const MAX_PLACES = 8;

/**
 * Check the longitude and the latitude of a place
 * @param {number} lon - The longitude, EPSG:4326
 * @param {number} lat - The latitude, EPSG:4326
 * @returns {number[]|null} The longitude and the latitude, null when they are not valid
 */
function validPlace(lon, lat) {
    return Number.isFinite(lon) && Number.isFinite(lat) && Math.abs(lon) <= 180 && Math.abs(lat) <= 90 ? [lon, lat] : null;
}

/**
 * Read a latitude and a longitude having their hemisphere, in degrees or in
 * degrees, minutes and seconds. West is W or O, the letter used in Portuguese.
 * @param {string} text - The text typed, for example `39°21'43"N 9°9'25"W` or `39.36N, 9.15W`
 * @returns {number[]|null} The longitude and the latitude, null when the text is something else
 */
function parseHemispheres(text) {
    const angle = String.raw`(\d{1,3}(?:[.,]\d+)?)\s*(?:[°º]\s*|\s)?(?:(\d{1,2}(?:[.,]\d+)?)\s*(?:['′’]\s*|\s)?)?(?:(\d{1,2}(?:[.,]\d+)?)\s*(?:"|″|”|''|′′)?\s*)?`;
    const match = text.trim().match(new RegExp(`^${angle}([NS])\\s*[,;]?\\s*${angle}([EWOL])$`, 'i'));
    if (!match) {
        return null;
    }
    const degrees = ([value, minutes, seconds, hemisphere]) => {
        const [d, m, s] = [value, minutes, seconds].map(part => Number((part || '0').replace(',', '.')));
        return m < 60 && s < 60 ? (d + m / 60 + s / 3600) * (/[SWO]/i.test(hemisphere) ? -1 : 1) : NaN;
    };
    return validPlace(degrees(match.slice(5, 9)), degrees(match.slice(1, 5)));
}

/**
 * Read coordinates in PT-TM06/ETRS89 (EPSG:3763): X (or M) then Y (or P), in
 * meters. Without these letters, both must have at least 4 digits, so that a
 * number and a street are not taken for coordinates.
 * @param {string} text - The text typed, for example `-87654.32, -34567.1` or `X: -87 654,32 Y: -34 567,1`
 * @returns {number[]|null} The longitude and the latitude, null when the text is something else
 */
export function parseTm06(text) {
    const number = String.raw`[+-]?(?:\d{1,3}(?:[ \u00a0\u202f]\d{3})+|\d+)(?:[.,]\d+)?`;
    const dotted = String.raw`[+-]?\d{4,6}(?:\.\d+)?`;
    const plain = String.raw`[+-]?\d{4,6}(?:[.,]\d+)?`;
    const unit = String.raw`\s*(?:m\b)?`;
    // The minus of the texts copied from a document
    const typed = text.trim().replace(/[−–]/g, '-').replace(/^(?:PT-?TM06|EPSG:3763)[\s:]*/i, '');
    const match = typed.match(new RegExp(`^[XM]\\s*[:=]?\\s*(${number})${unit}\\s*[,;]?\\s*[YP]\\s*[:=]?\\s*(${number})${unit}$`, 'i'))
        || typed.match(new RegExp(`^(${dotted})${unit}\\s*,\\s*(${dotted})${unit}$`))
        || typed.match(new RegExp(`^(${plain})${unit}\\s*[;\\s]\\s*(${plain})${unit}$`))
        || typed.match(new RegExp(`^(${number})${unit}\\s*;\\s*(${number})${unit}$`));
    if (!match) {
        return null;
    }
    const [x, y] = [match[1], match[2]].map(value => Number(value.replace(/[ \u00a0\u202f]/g, '').replace(',', '.')));
    const [xmin, ymin, xmax, ymax] = PT_TM06_EXTENT;
    if (x < xmin || x > xmax || y < ymin || y > ymax) {
        return null;
    }
    return validPlace(...proj4(PT_TM06).inverse([x, y]));
}

/**
 * Read coordinates typed by the visitor: latitude then longitude, as given by
 * the phones and the web maps, or PT-TM06. The decimal separator can be a comma
 * when the numbers are separated by a space or a semicolon.
 * @param {string} text - The text typed, for example `39.36, -9.15` or `39,36 -9,15`
 * @returns {number[]|null} The longitude and the latitude, null when the text is not coordinates
 */
export function parseCoordinates(text) {
    return parseDegrees(text) || parseHemispheres(text) || parseTm06(text);
}

/**
 * Read a latitude and a longitude in decimal degrees
 * @param {string} text - The text typed
 * @returns {number[]|null} The longitude and the latitude, null when the text is something else
 */
function parseDegrees(text) {
    const number = String.raw`[+-]?\d{1,3}(?:[.,]\d+)?`;
    const dotted = String.raw`[+-]?\d{1,3}(?:\.\d+)?`;
    const match = text.trim().match(new RegExp(`^(${dotted})\\s*,\\s*(${dotted})$`))
        || text.trim().match(new RegExp(`^(${number})\\s*[;\\s]\\s*(${number})$`));
    if (!match) {
        return null;
    }
    const [lat, lon] = [match[1], match[2]].map(value => Number(value.replace(',', '.')));
    return validPlace(lon, lat);
}

/**
 * Read the place of the page address
 * @param {string} hash - The hash, for example `#-9.15,39.36`
 * @returns {number[]|null} The longitude and the latitude, null without a valid place
 */
export function placeFromHash(hash) {
    const match = hash.match(/^#(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/);
    return match ? validPlace(Number(match[1]), Number(match[2])) : null;
}

/**
 * Write a place in the page address
 * @param {number[]} place - The longitude and the latitude
 * @returns {string} The hash
 */
export function placeToHash(place) {
    return '#' + place.map(value => value.toFixed(6)).join(',');
}

/**
 * A circle around a place, good enough to be drawn
 * @param {number[]} place - The longitude and the latitude of the centre
 * @param {number} radius - The radius, in meters
 * @returns {Array<number[]>} The longitudes and latitudes of a closed ring
 */
export function circleAround([lon, lat], radius) {
    const degrees = radius / 111320;
    const count = 64;
    return Array.from({ length: count + 1 }, (_, i) => {
        const angle = 2 * Math.PI * (i % count) / count;
        return [lon + degrees * Math.cos(angle) / Math.cos(lat * Math.PI / 180), lat + degrees * Math.sin(angle)];
    });
}

/**
 * The centre of the extent of a WKT geometry
 * @param {string} wkt - The geometry
 * @returns {number[]|null} Its centre, null without coordinates
 */
export function wktCentre(wkt) {
    const positions = [...wkt.matchAll(/(-?\d+(?:\.\d+)?(?:e[+-]?\d+)?)\s+(-?\d+(?:\.\d+)?(?:e[+-]?\d+)?)[^,()]*/gi)]
        .map(match => [Number(match[1]), Number(match[2])]);
    if (positions.length === 0) {
        return null;
    }
    const middle = index => {
        const values = positions.map(position => position[index]);
        return (values.reduce((a, b) => Math.min(a, b)) + values.reduce((a, b) => Math.max(a, b))) / 2;
    };
    return [middle(0), middle(1)];
}

/**
 * The places found by a search service of Lizmap
 * @param {string} service - `nominatim`, `lizmapFts` or `lizmapQuickFinder`
 * @param {Array|object} data - The answer of the service
 * @returns {Array<{label: string, coordinates: number[], projection: string}>} The places
 */
export function readPlaces(service, data) {
    let places;
    if (service === 'nominatim') {
        places = (Array.isArray(data) ? data : []).map(place => ({
            label: place.display_name,
            coordinates: validPlace(Number(place.lon), Number(place.lat)),
            projection: 'EPSG:4326',
        }));
    } else {
        places = Object.values(data || {}).flatMap(layer => (layer.features || []).map(feature => ({
            label: feature.label,
            coordinates: wktCentre(feature.geometry || ''),
            projection: layer.srid,
        })));
    }
    return places.filter(place => place.label && place.coordinates).slice(0, MAX_PLACES);
}

/**
 * Group the layers checked by their status
 * @param {Array<{status: string}>} layers - The layers given by the server
 * @returns {{applies: Array, absent: Array, unchecked: Array}} The layers. An unknown status is never "absent"
 */
export function groupLayers(layers) {
    const groups = { applies: [], absent: [], unchecked: [] };
    for (const layer of layers) {
        groups[Object.hasOwn(groups, layer.status) ? layer.status : 'unchecked'].push(layer);
    }
    return groups;
}
