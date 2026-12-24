/**
 * @module modules/SiteInfo.js
 * @name SiteInfo
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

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
 * Read coordinates typed by the visitor: latitude then longitude, as given by
 * the phones and the web maps. The decimal separator can be a comma when the
 * numbers are separated by a space or a semicolon.
 * @param {string} text - The text typed, for example `39.36, -9.15` or `39,36 -9,15`
 * @returns {number[]|null} The longitude and the latitude, null when the text is not coordinates
 */
export function parseCoordinates(text) {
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
