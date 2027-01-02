/**
 * @module modules/filter/ChartSelection.js
 * @name ChartSelection
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * What the user clicked in a chart: either some values of the field of the
 * categories (bars, slices) or a range of numbers (bin of a histogram).
 * @typedef {object} ChartSelection
 * @property {Array<string|number|boolean>} [values] - the values selected
 * @property {number} [min] - the lowest value of the range
 * @property {number} [max] - the highest value of the range
 */

/**
 * The field of the categories of a plot, which filters the layer when the user
 * clicks on the chart.
 *
 * The types without one category by mark are not supported: box, polar,
 * sunburst (a click opens its branch), 2D histogram, HTML, and scatter plot
 * without aggregation.
 * @param {object} plot - the plot configuration (type, x_field, aggregation)
 * @returns {?string} the field, or null if a click can not filter the layer
 */
export function getCategoryField(plot) {
    const field = plot?.x_field;
    // Old configurations can contain several fields separated by commas
    if (!field || field.includes(',')) {
        return null;
    }
    if (['bar', 'pie', 'histogram'].includes(plot.type)) {
        return field;
    }
    const aggregated = !['', 'no', undefined, null].includes(plot.aggregation);
    return plot.type === 'scatter' && aggregated ? field : null;
}

/**
 * Are the categories of a chart on the Y axis.
 *
 * Only the bars have an orientation: the lines combined with horizontal bars
 * have their categories on the Y axis too, without telling it.
 * @param {Array<object>} [traces] - all the Plotly traces of the chart
 * @returns {boolean} true if the chart has horizontal bars
 */
export function isHorizontal(traces) {
    return (traces ?? []).some(trace => trace.orientation === 'h');
}

/**
 * The categories of a Plotly trace, one by mark.
 * @param {object} trace - the Plotly trace
 * @param {boolean} [horizontal] - true if the categories of the chart are on the Y axis
 * @returns {Array<string|number|boolean|null>} the categories
 */
export function getTraceCategories(trace, horizontal = isHorizontal([trace])) {
    if (trace.type === 'pie') {
        return trace.labels ?? [];
    }
    return (horizontal ? trace.y : trace.x) ?? [];
}

/**
 * Get the selection from the points of the Plotly click event.
 *
 * The values are read in the data of the trace, as given by the server: the
 * ones of the event are formatted for the axis.
 * @param {Array<object>} points - the points of the event
 * @param {boolean} [horizontal] - true if the categories of the chart are on the Y axis
 * @returns {?ChartSelection} the selection, or null if there is nothing to select
 */
export function getSelectionFromPoints(points, horizontal) {
    const point = points?.[0];
    if (!point?.data) {
        return null;
    }
    const categories = getTraceCategories(point.data, horizontal);
    // A slice or a bin gathers several values
    const indexes = point.pointNumbers ?? [point.pointNumber];
    const values = [...new Set(indexes.map(index => categories[index]))]
        .filter(value => value !== null && value !== undefined);
    if (!values.length) {
        return null;
    }
    if (point.data.type === 'histogram' && values.every(value => typeof value === 'number')) {
        // No spread operator: a bin can contain a very large number of values
        const min = values.reduce((a, b) => Math.min(a, b));
        const max = values.reduce((a, b) => Math.max(a, b));
        return { min, max };
    }
    return { values };
}

/**
 * Is a value selected
 * @param {ChartSelection} selection - the selection
 * @param {string|number|boolean|null} value - the value
 * @returns {boolean} true if the value is selected
 */
export function isSelected(selection, value) {
    if (selection.values) {
        return selection.values.includes(value);
    }
    return typeof value === 'number' && value >= selection.min && value <= selection.max;
}

/**
 * Are two selections the same
 * @param {ChartSelection} a - a selection
 * @param {ChartSelection} b - another selection
 * @returns {boolean} true if they are the same
 */
export function isSameSelection(a, b) {
    return JSON.stringify(a) === JSON.stringify(b);
}

/**
 * Write a value in a QGIS expression
 * @param {string|number|boolean} value - the value
 * @returns {string} the literal
 */
function toLiteral(value) {
    if (typeof value === 'number') {
        return String(value);
    }
    // QGIS Server rejects true and false without quotes
    return `'${String(value).replace(/'/g, "''")}'`;
}

/**
 * Get the QGIS expression of a selection.
 *
 * QGIS Server only accepts some tokens in the FILTER parameter: the spaces
 * around the parentheses, commas and operators are needed. It also splits the
 * parameter at each semicolon, even inside a text: LIKE is then used, with the
 * wildcard of one character instead of the semicolon.
 * @param {string} field - the field name
 * @param {ChartSelection} selection - the selection
 * @returns {string} the expression
 */
export function getSelectionExpression(field, selection) {
    const name = `"${field.replace(/"/g, '""')}"`;
    if (!selection.values) {
        return `${name} >= ${selection.min} AND ${name} <= ${selection.max}`;
    }
    const hasSemicolon = value => typeof value === 'string' && value.includes(';');
    const conditions = selection.values.filter(hasSemicolon)
        .map(value => `${name} LIKE ${toLiteral(value.replaceAll(';', '_'))}`);
    const values = selection.values.filter(value => !hasSemicolon(value)).map(toLiteral);
    if (values.length) {
        conditions.unshift(values.length === 1 ? `${name} = ${values[0]}` : `${name} IN ( ${values.join(' , ')} )`);
    }
    return conditions.join(' OR ');
}

/**
 * Get the text of a selection, for the user
 * @param {ChartSelection} selection - the selection
 * @param {string} [locale] - the locale of the numbers, as "pt-PT"
 * @returns {string} the text
 */
export function getSelectionLabel(selection, locale) {
    if (!selection.values) {
        const format = value => value.toLocaleString(locale);
        return selection.min === selection.max
            ? format(selection.min) : `${format(selection.min)} – ${format(selection.max)}`;
    }
    return selection.values.join(', ');
}
