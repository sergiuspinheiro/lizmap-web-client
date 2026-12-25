/**
 * @module utils/Csv.js
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * A CSV cell. A text read as a formula by a spreadsheet is kept as text; the numbers stay numbers.
 * @param {*} value - the value
 * @returns {string} the quoted cell
 */
const cell = (value) => {
    let text = String(value ?? '');
    if (typeof value !== 'number' && /^[=+\-@\t\r]/.test(text)) {
        text = "'" + text;
    }
    return '"' + text.replace(/"/g, '""') + '"';
};

/**
 * The rows as a CSV file, read by the spreadsheets as UTF-8
 * @param {Array<Array>} rows - the rows, the header first
 * @returns {string} the content of the file
 */
export function toCsv(rows) {
    return '\ufeff' + rows.map(row => row.map(cell).join(';')).join('\r\n');
}
