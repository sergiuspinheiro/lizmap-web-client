/**
 * @module modules/NeighbourList.js
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/** Number of columns of the list at first */
export const DEFAULT_COLUMNS = 6;

/**
 * The attributes shown in the list: the ones already chosen for these fields, or the first ones
 * @param {Array<{name: string}>} fields - the fields of the layer
 * @param {Array<string>} [chosen] - the names of the fields chosen before
 * @returns {Array<string>} the names, in the order of the layer
 */
export function listColumns(fields, chosen) {
    const names = fields.map(field => field.name);
    const kept = names.filter(name => chosen?.includes(name));
    return kept.length ? kept : names.slice(0, DEFAULT_COLUMNS);
}

/**
 * The table of the neighbours, one row by neighbour, without the starting features
 * @param {{fields: Array, features: Array}} result - the answer of the server
 * @param {Array<string>} columns - the names of the fields to give
 * @param {string} distanceTitle - the title of the distance
 * @returns {{header: Array<string>, rows: Array<Array>}} the table, the distance in its last column
 */
export function neighbourTable(result, columns, distanceTitle) {
    const fields = result.fields.filter(field => columns.includes(field.name));
    return {
        header: [...fields.map(field => field.alias), distanceTitle],
        rows: result.features.filter(feature => !feature.own).map(feature => [
            ...fields.map(field => feature.properties[field.name] ?? ''),
            feature.distance,
        ]),
    };
}

/**
 * The parameter of a WFS request for the features selected
 * @param {string} typeName - the WFS name of the layer
 * @param {Array<string>} ids - the ids of the features
 * @returns {string} the FEATUREID parameter
 */
export function featureIds(typeName, ids) {
    return ids.map(id => typeName + '.' + id).join(',');
}
