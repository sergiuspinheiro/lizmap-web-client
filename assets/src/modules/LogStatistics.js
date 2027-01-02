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
 * The first day of the next day, week or month
 * @param {Date} date - The first day of the current one
 * @param {string} unit - day, week or month
 * @returns {Date} The first day of the next one
 */
function nextOf(date, unit) {
    return unit === 'month'
        ? new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 1))
        : new Date(date.getTime() + (unit === 'week' ? 7 : 1) * DAY);
}

/**
 * The text of a day
 * @param {Date} date - The date
 * @returns {string} The day as YYYY-MM-DD
 */
function dayText(date) {
    return date.toISOString().slice(0, 10);
}

/**
 * The bars of the evolution: by day, week or month according to the length of the period, the empty ones included
 * @param {{[day: string]: number}} days - The records of the days having some
 * @param {?string} from - The first day of the period
 * @param {?string} to - The last day of the period
 * @param {?string} today - The current day, which is not over
 * @returns {{unit: string, bars: Array<{day: string, count: number, partial: boolean}>}} The unit, and the bars with their first day.
 * A bar is partial when some of its days are out of the period, or not over
 */
export function timeline(days, from, to, today = null) {
    if (!from || !to) {
        return { unit: 'day', bars: [] };
    }
    const first = parseDay(from);
    const last = parseDay(to);
    const length = periodLength(from, to);
    let unit = 'month';
    if (length <= MAX_DAYS) {
        unit = 'day';
    } else if (length <= MAX_WEEKS * 7) {
        unit = 'week';
    }
    const counts = new Map();
    for (let date = startOf(first, unit); date <= last;) {
        counts.set(dayText(date), 0);
        date = nextOf(date, unit);
    }
    for (const [day, count] of Object.entries(days)) {
        const key = dayText(startOf(parseDay(day), unit));
        if (counts.has(key)) {
            counts.set(key, counts.get(key) + count);
        }
    }
    const bars = Array.from(counts, ([day, count]) => {
        const end = dayText(new Date(nextOf(parseDay(day), unit).getTime() - DAY));
        return { day, count, partial: day < from || end > to || (today !== null && end >= today) };
    });
    return { unit, bars };
}

/**
 * The records of the period before, at the place of the same day of this period
 * @param {{[day: string]: number}} days - The records of the days of the period before
 * @param {string} before - The first day of the period before
 * @param {string} from - The first day of this period
 * @returns {{[day: string]: number}} The records by day of this period
 */
export function shiftDays(days, before, from) {
    const length = parseDay(from) - parseDay(before);
    return Object.fromEntries(Object.entries(days).map(([day, count]) => [dayText(new Date(parseDay(day).getTime() + length)), count]));
}

/**
 * The records by day of several subjects together
 * @param {Array<{[day: string]: number}>} list - The records by day of each one
 * @returns {{[day: string]: number}} The sums
 */
export function sumDays(list) {
    const sums = {};
    for (const days of list) {
        for (const [day, count] of Object.entries(days)) {
            sums[day] = (sums[day] ?? 0) + count;
        }
    }
    return sums;
}

/**
 * The number of days of a period
 * @param {string} from - The first day
 * @param {string} to - The last day
 * @returns {number} The number of days
 */
export function periodLength(from, to) {
    return (parseDay(to) - parseDay(from)) / DAY + 1;
}

/**
 * How many times each day of the week is in a period: 30 days have five of some of them, and four of the other ones
 * @param {string} from - The first day
 * @param {string} to - The last day
 * @returns {number[]} The number of Mondays, Tuesdays...
 */
export function weekdayCounts(from, to) {
    const length = periodLength(from, to);
    const first = (parseDay(from).getUTCDay() + 6) % 7;
    return Array.from({ length: 7 }, (_, weekday) => Math.max(0, Math.ceil((length - (weekday - first + 7) % 7) / 7)));
}

/**
 * The colors of values: a value keeps its color when the filters change its position
 * @param {Map<string, number>} memory - The colors already given, completed here
 * @param {string[]} values - The values shown together
 * @param {number} slots - The number of colors
 * @returns {Map<string, number>} The color of each value, from 1, never the same for two of them
 */
export function assignColors(memory, values, slots) {
    const given = new Map();
    const used = new Set();
    for (const value of values) {
        const color = memory.get(value);
        if (color && !used.has(color)) {
            given.set(value, color);
            used.add(color);
        }
    }
    for (const value of values.filter(item => !given.has(item))) {
        const color = Array.from({ length: slots }, (_, index) => index + 1).find(slot => !used.has(slot));
        given.set(value, color);
        used.add(color);
        if (!memory.has(value)) {
            memory.set(value, color);
        }
    }
    return given;
}

/**
 * The top of an axis starting at 0 with two equal parts: a round number, over or equal to the highest value
 * @param {number} max - The highest value
 * @returns {number} The top, even so that its half is a whole number (except for the averages under 1)
 */
export function axisTop(max) {
    if (max > 0 && max < 1) {
        return axisTop(max * 10) / 10;
    }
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
 * @param {string} chosen - The value of an item to always show
 * @returns {{shown: Array<object>, others: number, othersCount: number}} The items shown, the number of other ones and their records
 */
export function topItems(items, limit, chosen = '') {
    // "Others (1)" takes the same room as the item itself
    const shown = items.slice(0, items.length <= limit + 1 ? items.length : limit);
    const others = items.slice(shown.length);
    const index = chosen ? others.findIndex(({ value }) => value === chosen) : -1;
    if (index >= 0) {
        shown.push(...others.splice(index, 1));
    }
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
