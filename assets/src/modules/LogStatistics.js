/**
 * @module modules/LogStatistics.js
 * @name LogStatistics
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

const DAY = 86400000;

/** Bars shown at most by unit, before using a longer one */
const MAX_DAYS = 45;
const MAX_WEEKS = 30;

/**
 * The days of the log are read and written in UTC, to not depend on the time zone of the browser
 * @param {string} day - A day as YYYY-MM-DD
 * @returns {Date} The date
 */
export function parseDay(day) {
    return new Date(`${day}T00:00:00Z`);
}

/**
 * The first day of the week (Monday) or of the month of a date
 * @param {Date} date - The date
 * @param {string} unit - day, week or month
 * @returns {Date} The first day
 */
function startOf(date, unit) {
    if (unit === 'week') {
        return new Date(date.getTime() - (date.getUTCDay() + 6) % 7 * DAY);
    }
    return unit === 'month' ? new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1)) : date;
}

/**
 * The bars of the evolution: by day, week or month according to the length of the period, the empty ones included
 * @param {{[day: string]: number}} days - The records of the days having some
 * @param {?string} from - The first day of the period
 * @param {?string} to - The last day of the period
 * @returns {{unit: string, bars: Array<{day: string, count: number}>}} The unit, and the bars with their first day
 */
export function timeline(days, from, to) {
    if (!from || !to) {
        return { unit: 'day', bars: [] };
    }
    const first = parseDay(from);
    const last = parseDay(to);
    const length = (last - first) / DAY + 1;
    let unit = 'month';
    if (length <= MAX_DAYS) {
        unit = 'day';
    } else if (length <= MAX_WEEKS * 7) {
        unit = 'week';
    }
    const counts = new Map();
    for (let date = startOf(first, unit); date <= last;) {
        counts.set(date.toISOString().slice(0, 10), 0);
        date = unit === 'month'
            ? new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 1))
            : new Date(date.getTime() + (unit === 'week' ? 7 : 1) * DAY);
    }
    for (const [day, count] of Object.entries(days)) {
        const key = startOf(parseDay(day), unit).toISOString().slice(0, 10);
        if (counts.has(key)) {
            counts.set(key, counts.get(key) + count);
        }
    }
    return { unit, bars: Array.from(counts, ([day, count]) => ({ day, count })) };
}

/**
 * The top of an axis starting at 0 with two equal parts: a round number, over or equal to the highest value
 * @param {number} max - The highest value
 * @returns {number} The top, even so that its half is a whole number
 */
export function axisTop(max) {
    const power = 10 ** Math.floor(Math.log10(Math.max(max, 1)));
    for (const step of [1, 2, 4, 6, 8, 10]) {
        const top = step * power;
        if (top >= max && top % 2 === 0) {
            return top;
        }
    }
    return 20 * power;
}

/**
 * The first items of a list, and the sum of the other ones
 * @param {Array<{count: number}>} items - The items, the highest first
 * @param {number} limit - The number of items shown
 * @returns {{shown: Array<object>, others: number, othersCount: number}} The items shown, the number of other ones and their records
 */
export function topItems(items, limit) {
    // "Others (1)" takes the same room as the item itself
    const shown = items.length <= limit + 1 ? items : items.slice(0, limit);
    const others = items.slice(shown.length);
    return { shown, others: others.length, othersCount: others.reduce((sum, item) => sum + item.count, 0) };
}

/**
 * The step of color of a cell, 0 only without records
 * @param {number} count - The records of the cell
 * @param {number} max - The records of the highest cell
 * @param {number} steps - The number of steps
 * @returns {number} From 0 to steps
 */
export function colorStep(count, max, steps) {
    return count ? Math.max(1, Math.ceil(count / max * steps)) : 0;
}

/**
 * The first places having most of the records, for the extent of the map
 * @param {Array<{count: number}>} places - The places, the highest first
 * @param {number} part - The part of the records, from 0 to 1
 * @returns {Array<object>} The places
 */
export function mainPlaces(places, part = 0.8) {
    const total = places.reduce((sum, place) => sum + place.count, 0);
    let before = 0;
    return places.filter(({ count }) => {
        const kept = before < total * part;
        before += count;
        return kept;
    });
}
