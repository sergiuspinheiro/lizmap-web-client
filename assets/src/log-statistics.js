/**
 * Script of the page of the log statistics, in the administration: charts,
 * report and map of the records chosen.
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing, svg } from 'lit-html';
import { elementToPng, fileName } from './modules/ElementImage.js';
import {
    assignColors, axisTop, calendar, colorStep, parseDay, periodLength, shiftDays, sumDays, timeline, topItems, treemap, weekdayCounts,
} from './modules/LogStatistics.js';

const { url, moreUrl, exportUrl, keys, lang, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).logStatistics;

/** Items of a list before "Show all", and in the report */
const LIST_LIMIT = 8;
const REPORT_LIMIT = 50;
const PLACES_LIMIT = 20;
/** Width of the charts of the report, in pixels */
const CHART_WIDTH = 900;
/** Width between the margins of an A4 page, in pixels */
const PAPER_WIDTH = 680;
const COLOR_STEPS = 5;
/** Zoom of the map when there is only one place */
const REGION_ZOOM = 9;
const COUNTRY_ZOOM = 5;
/** Parts of a ring: one by color, the other items are together in gray */
const PIE_LIMIT = 7;
const COLORS_COUNT = 8;
/** Columns of a list in the report: more of them would not be read */
const COLUMNS_LIMIT = 8;
const TILES_LIMIT = 20;
/** Width of the tiles divided by their height, and the smallest ones with a text, in percents */
const TILES_RATIO = 1.6;
const TILE_TEXT = { width: 15, height: 13 };
/** Weeks by line of the calendar: half a year */
const CALENDAR_WEEKS = 27;
/** The types of charts whose bars can go from the left or from the base */
const TURNING_TYPES = ['bars', 'columns', 'key', 'previous', 'hour', 'weekday'];
/** The types of the charts are kept in the browser */
const TYPES_KEY = 'lizmap-log-statistics-charts';
const DIRECTIONS_KEY = 'lizmap-log-statistics-directions';
const PARTS_KEY = 'lizmap-log-statistics-left-out';
const COLORS_KEY = 'lizmap-log-statistics-colors';
const WEEK = 7;
const HOURS = 24;
const LISTS = ['key', 'repository', 'map', 'user'];

const element = name => document.getElementById(`log-${name}`);
const page = document.getElementById('log-statistics');
const form = element('filters');
const tooltip = element('tooltip');
const reportButtons = Array.from(form.querySelectorAll('[name="format"]'));
/** The parts of the report, by the name of their element */
const partInputs = Array.from(form.querySelectorAll('[data-part]'));

const number = new Intl.NumberFormat(lang);
const decimal = new Intl.NumberFormat(lang, { maximumFractionDigits: 1 });
const percent = new Intl.NumberFormat(lang, { style: 'percent', maximumFractionDigits: 0 });
const change = new Intl.NumberFormat(lang, { style: 'percent', maximumFractionDigits: 0, signDisplay: 'exceptZero' });
const fullDay = new Intl.DateTimeFormat(lang, { dateStyle: 'medium', timeZone: 'UTC' });
const shortDay = new Intl.DateTimeFormat(lang, { day: 'numeric', month: 'short', timeZone: 'UTC' });
const shortMonth = new Intl.DateTimeFormat(lang, { month: 'short', timeZone: 'UTC' });
const dayName = new Intl.DateTimeFormat(lang, { dateStyle: 'full', timeZone: 'UTC' });
const month = new Intl.DateTimeFormat(lang, { month: 'short', year: 'numeric', timeZone: 'UTC' });
// 2024-01-01 is a Monday
const weekdays = Array.from({ length: 7 }, (_, index) => {
    const date = new Date(Date.UTC(2024, 0, 1 + index));
    return ['short', 'long'].map(weekday => new Intl.DateTimeFormat(lang, { weekday, timeZone: 'UTC' }).format(date));
});

/** The choices of the colors, each one for a variable of the style sheet */
const colors = Array.from(page.querySelectorAll('[data-color]'));
const mainColor = colors.find(input => input.dataset.color === 'color');

/** The last answer of the server */
let data = null;
/** The lists with all their items */
const expanded = new Set();
/** The color of each value, the same whatever the filters */
const listColors = Object.fromEntries(LISTS.map(name => [name, new Map()]));
assignColors(listColors.key, keys, COLORS_COUNT);
/** Is the page drawn for the report */
let printing = false;
let lastRequest = 0;
/** The requests in progress, stopped by the next ones */
let requests = null;
/** The places and the maps without opening, which arrive after the charts */
let moreLoaded = Promise.resolve();
/** The lists of types, by chart */
const types = Object.fromEntries(Array.from(document.querySelectorAll('#log-statistics [data-chart]'), select => [select.dataset.chart, select]));
/** The buttons of the direction of the bars, by chart, and the charts turned */
const turnButtons = Array.from(document.querySelectorAll('#log-statistics [data-turn]'));
const turned = new Set();
let placesMap = null;
/** The last drawing of the map, whose script may still be loading */
let mapDrawn = Promise.resolve();
let selectedPlace = null;

/**
 * Put values in a text
 * @param {string} name - Name of the text, with a %s by value
 * @param {Array<string|number>} values - The values
 * @returns {string} The text
 */
function text(name, ...values) {
    return values.reduce((result, value) => result.replace('%s', () => value), texts[name]);
}

/**
 * An average: a decimal only matters for the small ones
 * @param {number} value - The average
 * @returns {string} The text
 */
function averageText(value) {
    return value < 10 ? decimal.format(value) : number.format(Math.round(value));
}

/**
 * Attributes of the elements with a tooltip are read by delegation, see below
 * @param {string} title - The title
 * @param {number} count - The records
 * @returns {string} The tooltip
 */
function tip(title, count) {
    return `${title}: ${text('records', number.format(count))}`;
}

/**
 * The tooltip of an average
 * @param {string} title - The title
 * @param {number} value - The average
 * @returns {string} The tooltip
 */
function averageTip(title, value) {
    return `${title}: ${text('average', averageText(value))}`;
}

/**
 * The parameters of the filters, without the empty ones
 * @returns {globalThis.URLSearchParams} The parameters
 */
function formParams() {
    const params = new URLSearchParams();
    for (const [name, value] of new FormData(form)) {
        if (value && (!['from', 'to'].includes(name) || form.elements.period.value === 'custom')) {
            params.set(name, value);
        }
    }
    return params;
}

/**
 * An address with parameters
 * @param {string} base - The address
 * @param {globalThis.URLSearchParams} params - The parameters
 * @returns {string} The address
 */
function withParams(base, params) {
    return `${base}${base.includes('?') ? '&' : '?'}${params}`;
}

/**
 * The period in words
 * @returns {string} The text
 */
function periodText() {
    if (data.from && data.from === data.to) {
        return fullDay.format(parseDay(data.from));
    }
    return data.from && data.to
        ? `${fullDay.format(parseDay(data.from))} – ${fullDay.format(parseDay(data.to))}` : '';
}

/**
 * A filter in words
 * @param {string} name - Name of the filter
 * @returns {string} The text
 */
function filterText(name) {
    const select = form.elements[name];
    return `${select.labels[0].textContent}: ${select.selectedOptions[0].textContent}`;
}

/**
 * The period and the filters in words, for the report and the images
 * @returns {string} The text
 */
function captionText() {
    return [periodText(), ...LISTS.filter(name => data.chosen[name]).map(filterText)].filter(Boolean).join(' · ');
}

/**
 * The filters chosen, each one with its button to remove it
 * @returns {import('lit-html').TemplateResult[]} The templates
 */
function chipsTemplate() {
    return LISTS.filter(name => form.elements[name].value).map(name => html`
        <button type="button" class="log-chip" aria-label=${text('filter.remove', filterText(name))} @click=${() => keepOnly(name, '')}>
            <span>${filterText(name)}</span> <span aria-hidden="true">✕</span></button>`);
}

/**
 * A number with its title
 * @param {string} title - The title
 * @param {number} value - The number
 * @param {string} help - The text below
 * @param {boolean} main - Is it the main number
 * @returns {import('lit-html').TemplateResult} The template
 */
function totalTemplate(title, value, help, main = false) {
    return html`<div class="card card-body${main ? ' log-main' : ''}"><div>${title}</div>
        <div class="log-total">${number.format(value)}</div><small>${help}</small></div>`;
}

/**
 * The comparison with the period before, without the current day which is not over
 * @param {string} name - Name of the total
 * @returns {string} The text
 */
function previousText(name) {
    if (!data.comparison) {
        return '';
    }
    const { current, previous } = data.comparison;
    if (!previous[name]) {
        return current[name] ? texts['previous.none'] : '';
    }
    const difference = current[name] / previous[name] - 1;
    return Math.abs(difference) < 0.005 ? texts['previous.same'] : text('previous', change.format(difference));
}

/**
 * The records of each day of the week, in the days which are over
 * @returns {{sums: number[], days: number[]}} The sums of Monday, Tuesday... and how many of them there are
 */
function weekdaySums() {
    const { from, to, counts } = data.hours;
    return { sums: counts.map(hours => hours.reduce((sum, count) => sum + count, 0)), days: weekdayCounts(from, to) };
}

/**
 * The totals of the period
 * @returns {Array<{title: string, value: number, help: string}>} The totals, the main one first
 */
function totals() {
    const { total, maps, mapsAnonymous, users } = data.totals;
    const average = weekdaySums().sums.reduce((sum, count) => sum + count, 0) / periodLength(data.hours.from, data.hours.to);
    const list = [
        { title: texts.users, value: users, help: previousText('users') || texts['users.help'] },
        { title: texts['total.all'], value: total, help: [text('total.by.day', averageText(average)), previousText('total')].filter(Boolean).join(' · ') },
    ];
    // The other subjects have no opening
    return maps || !data.chosen.key ? [
        { title: texts.maps, value: maps, help: previousText('maps') },
        { title: texts['maps.anonymous'], value: mapsAnonymous, help: maps ? text('maps.anonymous.help', percent.format(mapsAnonymous / maps)) : '' },
        ...list,
    ] : list.reverse();
}

/**
 * What the charts show, in sentences
 * @returns {string[]} The sentences
 */
function sentences() {
    const { maps } = data.totals;
    const days = Object.entries(sumDays(Object.values(data.days))).sort((a, b) => b[1] - a[1]);
    const { sums, days: weekdaysCount } = weekdaySums();
    const length = periodLength(data.hours.from, data.hours.to);
    const list = [];
    if (maps) {
        const compared = previousText('maps');
        list.push(`${text('summary.maps', number.format(maps))}${compared ? ` (${compared})` : ''}.`);
    }
    if (data.mostOpened && maps && !data.chosen.map) {
        list.push(text('summary.map', data.mostOpened.label, percent.format(data.mostOpened.count / maps)));
    }
    if (days.length > 1) {
        list.push(text('summary.day', fullDay.format(parseDay(days[0][0])), number.format(days[0][1])));
    }
    // One week is not enough to compare its days
    if (length >= 2 * WEEK && sums.some(Boolean)) {
        const averages = sums.map((sum, day) => sum / weekdaysCount[day]);
        const hours = Array.from({ length: HOURS }, (_, hour) => data.hours.counts.reduce((sum, counts) => sum + counts[hour], 0));
        const hour = hours.indexOf(Math.max(...hours));
        list.push(text('summary.hours', weekdays[averages.indexOf(Math.max(...averages))][1], `${hour}h`, `${(hour + 1) % HOURS}h`));
    }
    if (data.unopened?.length) {
        list.push(text('summary.unopened', number.format(data.unopened.length)));
    }
    return list;
}

/**
 * The parts of a column or of a bar
 * @param {Array<{color: string|number, count: number}>} parts - The parts
 * @returns {import('lit-html').TemplateResult[]} The templates
 */
function partsTemplate(parts) {
    return parts.filter(part => part.count).map(part => html`<span class="log-color-${part.color}" style="flex-grow: ${part.count}"></span>`);
}

/**
 * The same chart as axisTemplate, with the bars from the left and their values
 * @param {string} title - What is counted
 * @param {Array<object>} items - The items of axisTemplate, whose value is the text of the count
 * @returns {import('lit-html').TemplateResult} The template
 */
function rowsTemplate(title, items) {
    const max = Math.max(...items.map(({ count, before }) => Math.max(count, before ?? 0))) || 1;
    return html`
        <p>${title}</p>
        <div class="log-rows" role="img" tabindex="0" data-steps="1 1" aria-label="${title}. ${texts.keyboard}">
            ${items.map(({ name, count, value, partial, parts, before, tip: help }) => html`<div data-tip=${help}>
                <span>${name}</span>
                <span class="log-track">
                    <span class="log-fill${parts ? ' log-stack' : ''}${partial ? ' log-partial' : ''}" style="width: ${count / max * 100}%">${parts ? partsTemplate(parts) : nothing}</span>
                    ${before === undefined ? nothing : html`<i style="left: ${before / max * 100}%"></i>`}</span>
                <span class="log-value">${value ?? number.format(count)}</span></div>`)}
        </div>`;
}

/**
 * A chart over an axis, in columns, line or area
 * @param {string} title - What is counted
 * @param {Array<{name: string, label: string, count: number, tip: string, partial: ?boolean, parts: ?Array<{color: string|number, count: number}>, before: ?number}>} items
 * The items, with their name, the short one below the axis, their tooltip, their parts from the bottom and the count of the period before
 * @param {string} type - columns, line or area
 * @param {boolean} fromLeft - Are the columns bars from the left
 * @returns {import('lit-html').TemplateResult} The template
 */
function axisTemplate(title, items, type, fromLeft = false) {
    if (fromLeft) {
        return rowsTemplate(title, items);
    }
    const top = axisTop(Math.max(...items.map(({ count, before }) => Math.max(count, before ?? 0))));
    // At most eight texts below the axis, about five for the long ones
    const step = Math.max(1, Math.ceil(items.length / (items.some(({ label }) => label.length > 4) ? 5 : 8)));
    const height = count => count / top * 100;
    const line = counts => counts.map((count, index) => `${index + 0.5},${100 - height(count)}`).join(' ');
    const points = line(items.map(({ count }) => count));
    const compared = items.some(({ before }) => before !== undefined);
    const column = ({ count, partial, parts }) => parts
        ? html`<span class="log-stack${partial ? ' log-partial' : ''}" style="height: ${height(count)}%">${partsTemplate(parts)}</span>`
        : html`<span class=${partial ? 'log-partial' : ''} style="height: ${height(count)}%"></span>`;
    return html`
        <p>${title}</p>
        <div class="log-chart">
            <div class="log-axis" aria-hidden="true"><span>${decimal.format(top)}</span><span>${decimal.format(top / 2)}</span><span>0</span></div>
            <div class="log-bars" role="img" tabindex="0" data-steps="1 1" aria-label="${title}. ${texts.keyboard}">
                ${type === 'columns' && !compared ? nothing : html`<svg viewBox="0 0 ${items.length} 100" preserveAspectRatio="none" aria-hidden="true">
                    ${type === 'area' ? svg`<polygon points="0.5,100 ${points} ${items.length - 0.5},100"></polygon>` : nothing}
                    ${type === 'columns' ? nothing : svg`<polyline points=${points}></polyline>`}
                    ${compared ? svg`<polyline class="log-before" points=${line(items.map(({ before }) => before))}></polyline>` : nothing}</svg>`}
                ${items.map(item => html`<div data-tip=${item.tip}>
                    ${type === 'columns' ? column(item) : html`<i class=${item.partial ? 'log-partial' : ''} style="bottom: ${height(item.count)}%"></i>`}</div>`)}
            </div>
            <div class="log-dates" aria-hidden="true">
                ${items.filter((_, index) => index % step === 0).map(({ label }, index) => html`
                    <span style="left: ${index * step / items.length * 100}%">${label}</span>`)}
            </div>
        </div>`;
}

/**
 * The subjects shown in the evolution, with their records by day: the first ones, and the other ones together
 * @returns {Array<{label: string, color: string|number, days: {[day: string]: number}}>} The subjects, the highest first
 */
function subjects() {
    const items = data.by.key.filter(({ value }) => data.days[value]);
    const { shown, others } = topItems(items, PIE_LIMIT);
    const given = assignColors(listColors.key, shown.map(({ value }) => value), COLORS_COUNT);
    const list = shown.map(({ value, label }) => ({ label, color: given.get(value), days: data.days[value] }));
    if (others) {
        const rest = items.filter(item => !shown.includes(item));
        list.push({ label: text('others', number.format(others)), color: 'others', days: sumDays(rest.map(({ value }) => data.days[value])) });
    }
    return list;
}

/**
 * The records of each day, as in a calendar
 * @returns {import('lit-html').TemplateResult} The template
 */
function calendarTemplate() {
    const days = sumDays(Object.values(data.days));
    const max = Math.max(...Object.values(days));
    const title = texts['unit.calendar'];
    return html`
        <p>${title}</p>
        ${calendar(days, data.from, data.to, CALENDAR_WEEKS).map(weeks => html`
            <div class="log-calendar" role="img" tabindex="0" data-steps="7 1" aria-label="${title}. ${texts.keyboard}" style="--log-weeks: ${weeks.length}">
                <span></span>${weekdays.map(([short]) => html`<span>${short}</span>`)}
                ${weeks.map((week, index) => {
                    // The month is written above its first week
                    const name = shortMonth.format(parseDay(week[6].day));
                    const shown = !index || name !== shortMonth.format(parseDay(weeks[index - 1][6].day));
                    return html`<span class="log-month">${shown ? name : ''}</span>
                        ${week.map(({ day, count }) => count === null ? html`<span></span>` : html`<span
                            class="log-cell log-step-${colorStep(count, max, COLOR_STEPS)}${day === data.today ? ' log-today' : ''}"
                            data-tip=${tip(dayName.format(parseDay(day)), count) + (day === data.today ? `\n${texts['partial.short']}` : '')}></span>`)}`;
                })}
            </div>`)}
        ${legendTemplate(number.format(max))}`;
}

/**
 * The colors of the cells
 * @param {string} max - The highest value
 * @returns {import('lit-html').TemplateResult} The template
 */
function legendTemplate(max) {
    return html`<p class="log-legend"><small>${texts.less}</small>
        ${Array.from({ length: COLOR_STEPS + 1 }, (_, step) => html`<span class="log-cell log-step-${step}"></span>`)}
        <small>${texts.more} (${max})</small></p>`;
}

/**
 * The records over time
 * @returns {import('lit-html').TemplateResult} The template
 */
function timelineTemplate() {
    const type = types.timeline.value;
    const { from, to, today } = data;
    const { unit, bars } = timeline(sumDays(Object.values(data.days)), from, to, today);
    const list = type === 'key' ? subjects().map(subject => ({ ...subject, bars: timeline(subject.days, from, to).bars })) : [];
    const before = type === 'previous' && data.previousDays
        ? timeline(shiftDays(sumDays(Object.values(data.previousDays)), data.previousFrom, from), from, to).bars : null;
    const items = bars.map(({ day, count, partial }, index) => {
        const name = (unit === 'month' ? month : fullDay).format(parseDay(day));
        const parts = list.map(({ label, color, bars: counts }) => ({ label, color, count: counts[index].count }));
        const lines = [tip(name, count), ...parts.filter(part => part.count).map(part => `${part.label}: ${number.format(part.count)}`)];
        if (before) {
            lines.push(tip(texts.before, before[index].count));
        }
        if (partial) {
            lines.push(texts['partial.short']);
        }
        return {
            name, count, partial, tip: lines.join('\n'),
            label: (unit === 'month' ? month : shortDay).format(parseDay(day)),
            parts: list.length ? parts : undefined,
            before: before?.[index].count,
        };
    });
    const drawn = ['line', 'area'].includes(type) ? type : 'columns';
    let partialColor = 'log-partial';
    if (list.length) {
        partialColor = 'log-pale';
    } else if (drawn !== 'columns') {
        partialColor = 'log-dot log-partial';
    }
    return html`
        ${type === 'calendar' ? calendarTemplate() : axisTemplate(texts[`unit.${unit}`], items, drawn, isTurned('timeline'))}
        <ul class="log-key">
            ${list.map(({ label, color }) => html`<li><span class="log-swatch log-color-${color}"></span>${label}</li>`)}
            ${before ? html`<li><span class="log-swatch log-now"></span>${texts.now}</li><li><span class="log-dash"></span>${texts.before}</li>` : nothing}
            ${type === 'previous' && !before ? html`<li>${texts['before.none']}</li>` : nothing}
            ${type !== 'calendar' && items.some(({ partial }) => partial) ? html`<li><span class="log-swatch ${partialColor}"></span>${texts.partial}</li>` : nothing}
        </ul>
        <details class="no-print"><summary>${texts.table}</summary><div class="table-responsive">
            <table class="table table-sm"><thead><tr><th>${texts.date}</th><th class="text-end">${texts.total}</th>
                ${list.map(({ label }) => html`<th class="text-end">${label}</th>`)}${before ? html`<th class="text-end">${texts.before}</th>` : nothing}</tr></thead>
                <tbody>${items.map(({ name, count, partial, parts, before: count2 }) => html`<tr><td>${name}${partial ? ` (${texts['partial.short']})` : ''}</td>
                    <td class="text-end">${number.format(count)}</td>
                    ${(parts ?? []).map(part => html`<td class="text-end">${number.format(part.count)}</td>`)}
                    ${before ? html`<td class="text-end">${number.format(count2)}</td>` : nothing}</tr>`)}</tbody>
            </table></div>
        </details>`;
}

/**
 * The ring of a list. Its colors are explained by the list beside
 * @param {Array<{label: string, count: number, color: string|number, faded: boolean}>} parts - The parts, the other items included
 * @returns {import('lit-html').TemplateResult} The template
 */
function pieTemplate(parts) {
    const total = parts.reduce((sum, { count }) => sum + count, 0);
    let before = 0;
    return html`<svg class="log-pie" viewBox="0 0 42 42" aria-hidden="true">
        ${parts.map(({ label, count, color, faded }) => {
            const length = count / total * 100;
            // A space between the parts, except for the smallest ones
            const drawn = parts.length > 1 && length > 1 ? length - 0.5 : length;
            const offset = -before;
            before += length;
            return svg`<circle class="log-color-${color}${faded ? ' log-faded' : ''}" cx="21" cy="21" r="16" pathLength="100"
                stroke-dasharray="${drawn} ${100 - drawn}" stroke-dashoffset=${offset} data-tip=${tip(label, count)}></circle>`;
        })}</svg>`;
}

/**
 * The records by subject, repository, map or user. All the items stay when one is chosen, to compare it and to choose another one
 * @param {string} name - Name of the filter
 * @returns {import('lit-html').TemplateResult} The template
 */
function listTemplate(name) {
    const items = data.by[name];
    const chosen = data.chosen[name];
    const type = types[name].value;
    const pie = type === 'pie';
    let limit = expanded.has(name) ? Infinity : LIST_LIMIT;
    const columns = type === 'bars' && isTurned(name);
    if (printing) {
        limit = columns ? COLUMNS_LIMIT : REPORT_LIMIT;
    }
    if (type === 'tiles') {
        limit = TILES_LIMIT;
    }
    const { shown, others, othersCount } = topItems(items, pie ? PIE_LIMIT : limit, chosen);
    const given = pie ? assignColors(listColors[name], shown.map(({ value }) => value), COLORS_COUNT) : null;
    const max = items[0]?.count;
    const total = items.reduce((sum, { count }) => sum + count, 0);
    const othersText = text('others', number.format(others));
    const part = count => percent.format(count / total);
    const state = value => {
        if (!chosen) {
            return '';
        }
        return value === chosen ? 'log-chosen' : 'log-faded';
    };
    const help = (value, label) => value === chosen ? text('filter.remove', label) : text('filter.by', label);
    const pressed = value => value === chosen ? 'true' : 'false';
    const values = count => html`<span class="log-value">${number.format(count)} <small>${part(count)}</small></span>`;
    const swatch = color => pie ? html`<span class="log-swatch log-color-${color}"></span>` : nothing;
    const more = !pie && type !== 'tiles' && (others || expanded.has(name)) ? html`
        <button type="button" class="btn btn-sm no-print" @click=${() => toggle(name)}>
            ${expanded.has(name) ? texts['show.less'] : text('show.all', number.format(items.length))}
        </button>` : nothing;
    if (type === 'table') {
        return html`<table class="table table-sm">
            <thead><tr><th>${form.elements[name].labels[0].textContent}</th><th class="text-end">${texts.total}</th><th class="text-end">%</th></tr></thead>
            <tbody>${shown.map(({ value, label, count }) => html`<tr class=${state(value)}>
                <td><button type="button" class="log-cell-button" title=${help(value, label)} aria-pressed=${pressed(value)} @click=${() => keepOnly(name, value)}>${label}</button></td>
                <td class="text-end">${number.format(count)}</td><td class="text-end">${part(count)}</td></tr>`)}
                ${others ? html`<tr class=${state('')}><td>${othersText}</td><td class="text-end">${number.format(othersCount)}</td><td class="text-end">${part(othersCount)}</td></tr>` : nothing}</tbody>
        </table>${more}`;
    }
    if (columns || type === 'tiles') {
        const all = others ? [...shown, { label: othersText, count: othersCount }] : shown;
        const highest = Math.max(...all.map(({ count }) => count));
        const tiles = columns ? [] : treemap(all.map(({ count }) => count), TILES_RATIO);
        return html`<div class=${columns ? 'log-uprights' : 'log-tiles'}>
            ${all.map(({ value, label, count }, index) => {
                const tile = tiles[index];
                const content = columns ? html`
                    <span class="log-value">${number.format(count)} <small>${part(count)}</small></span>
                    <span class="log-pole"><span style="height: ${count / highest * 100}%"></span></span>
                    <span class="log-label">${label}</span>` : html`
                    ${tile.width > TILE_TEXT.width && tile.height > TILE_TEXT.height ? html`<span class="log-label">${label}</span>
                        <span class="log-value">${number.format(count)} <small>${part(count)}</small></span>` : nothing}`;
                const place = tile ? `left: ${tile.left}%; top: ${tile.top}%; width: ${tile.width}%; height: ${tile.height}%` : '';
                // The other items cannot be chosen together
                return value === undefined
                    ? html`<div class="log-others ${state('')}" style=${place} data-tip=${tip(label, count)}>${content}</div>`
                    : html`<button type="button" class=${state(value)} style=${place} data-tip=${tip(label, count)}
                        aria-label="${help(value, label)} (${number.format(count)})" aria-pressed=${pressed(value)} @click=${() => keepOnly(name, value)}>${content}</button>`;
            })}</div>${more}`;
    }
    const parts = shown.map(item => ({ ...item, color: given?.get(item.value), faded: Boolean(chosen) && item.value !== chosen }));
    return html`
        ${pie ? pieTemplate(others ? [...parts, { label: othersText, count: othersCount, color: 'others', faded: Boolean(chosen) }] : parts) : nothing}
        <ul class="log-list">
            ${parts.map(({ value, label, count, color }) => html`<li class=${state(value)}>
                <button type="button" title=${help(value, label)} aria-pressed=${pressed(value)} @click=${() => keepOnly(name, value)}>
                    <span class="log-label">${swatch(color)}${label}</span>${values(count)}
                    ${pie ? nothing : html`<span class="log-bar"><span style="width: ${count / max * 100}%"></span></span>`}
                </button></li>`)}
            ${others ? html`<li class="log-others ${state('')}"><span class="log-label">${swatch('others')}${othersText}</span>${values(othersCount)}</li>` : nothing}
        </ul>
        ${more}`;
}

/**
 * The average of the records by day of the week and hour, in the days which are over
 * @returns {import('lit-html').TemplateResult} The template
 */
function hoursTemplate() {
    const { from, to, counts } = data.hours;
    const { sums, days } = weekdaySums();
    const type = types.hours.value;
    if (type === 'hour') {
        const length = periodLength(from, to);
        return axisTemplate(texts['unit.hour'], Array.from({ length: HOURS }, (_, hour) => {
            const count = counts.reduce((sum, hours) => sum + hours[hour], 0) / length;
            return { name: `${hour}h`, label: `${hour}h`, count, value: averageText(count), tip: averageTip(`${hour}h`, count) };
        }), 'columns', isTurned('hours'));
    }
    if (type === 'weekday') {
        return axisTemplate(texts['unit.weekday'], sums.map((sum, day) => {
            const count = days[day] ? sum / days[day] : 0;
            return { name: weekdays[day][1], label: weekdays[day][0].slice(0, 3), count, value: averageText(count), tip: averageTip(weekdays[day][1], count) };
        }), 'columns', isTurned('hours'));
    }
    const averages = counts.map((hours, day) => hours.map(count => days[day] ? count / days[day] : 0));
    const max = Math.max(...averages.flat());
    return html`
        <p>${texts['unit.grid']}</p>
        <div class="log-hours" role="img" tabindex="0" data-steps="1 ${HOURS}" aria-label="${texts['unit.grid']}. ${texts.keyboard}">
            ${averages.map((hours, day) => html`<span>${weekdays[day][0]}</span>
                ${hours.map((count, hour) => html`<span class="log-cell log-step-${colorStep(count, max, COLOR_STEPS)}"
                    data-tip=${averageTip(`${weekdays[day][1]}, ${hour}h`, count)}></span>`)}`)}
            <span></span>${[0, 6, 12, 18].map(hour => html`<span class="log-hour">${hour}h</span>`)}
        </div>
        ${legendTemplate(averageText(max))}
        <details class="no-print"><summary>${texts.table}</summary><div class="table-responsive">
            <table class="table table-sm"><thead><tr><th>${texts.hour}</th>${weekdays.map(([short]) => html`<th class="text-end">${short}</th>`)}</tr></thead>
                <tbody>${Array.from({ length: HOURS }, (_, hour) => html`<tr><th>${hour}h</th>
                    ${averages.map(hours => html`<td class="text-end">${averageText(hours[hour])}</td>`)}</tr>`)}</tbody>
            </table></div>
        </details>`;
}

/**
 * The maps nobody opened in the period
 * @returns {import('lit-html').TemplateResult} The template
 */
function unopenedTemplate() {
    const maps = data.unopened;
    if (!maps) {
        return html`<p class="mb-0">${texts.loading}</p>`;
    }
    if (!maps.length) {
        return html`<p class="mb-0">${texts['unopened.none']}</p>`;
    }
    let limit = expanded.has('unopened') ? Infinity : LIST_LIMIT;
    if (printing) {
        limit = REPORT_LIMIT;
    }
    const { shown, others } = topItems(maps, limit);
    return html`<table class="table table-sm">
            <thead><tr><th>${texts['unopened.map']}</th><th class="text-end">${texts['unopened.last']}</th></tr></thead>
            <tbody>${shown.map(({ id, title, last }) => html`<tr><td class="log-label">${title ? html`${title} <small>(${id})</small>` : id}</td>
                <td class="text-end">${last ? fullDay.format(parseDay(last)) : texts['unopened.never']}</td></tr>`)}
                ${others ? html`<tr><td colspan="2">${text('others', number.format(others))}</td></tr>` : nothing}</tbody>
        </table>
        ${others || expanded.has('unopened') ? html`<button type="button" class="btn btn-sm no-print" @click=${() => toggle('unopened')}>
            ${expanded.has('unopened') ? texts['show.less'] : text('show.all', number.format(maps.length))}</button>` : nothing}`;
}

/**
 * The places, by region or by country
 * @returns {Array<object>} The places, the highest first
 */
function shownPlaces() {
    return data?.places?.[types.places.value] ?? [];
}

/**
 * The name of a place
 * @param {object} place - The place
 * @returns {string} The name
 */
function placeName(place) {
    return [place.region, place.country].filter(Boolean).join(', ') || texts['country.only'];
}

/**
 * The places of the addresses, or why there is none
 * @returns {import('lit-html').TemplateResult} The template
 */
function placesTemplate() {
    if (data.ipCount === undefined) {
        return html`<p class="mb-0">${texts.loading}</p>`;
    }
    if (!data.ipCount) {
        return html`<p class="mb-0">${texts['map.none']}</p>`;
    }
    if (!data.places) {
        return html`<p class="mb-0">${text('map.nofile', number.format(data.ipCount))}</p>`;
    }
    const { internal, unknown } = data.places;
    const places = shownPlaces();
    let placesLimit = expanded.has('place') ? Infinity : LIST_LIMIT;
    if (printing) {
        placesLimit = PLACES_LIMIT;
    }
    const { shown, others, othersCount } = topItems(places, placesLimit);
    return html`
        ${places.length ? html`<p class="no-print"><small>${texts['map.click']}</small></p>` : html`<p>${texts['map.nodata']}</p>`}
        ${selectedPlace && !printing ? html`
            <div class="alert alert-info no-print">
                <strong>${placeName(selectedPlace)}</strong>: ${text('records', number.format(selectedPlace.count))}
                <ul class="mb-0">${selectedPlace.ips.map(({ ip, count }) => html`<li>${ip} (${number.format(count)})</li>`)}
                    ${selectedPlace.ipCount > selectedPlace.ips.length ? html`<li>${text('others', number.format(selectedPlace.ipCount - selectedPlace.ips.length))}</li>` : nothing}</ul>
            </div>` : nothing}
        ${places.length ? html`<table class="table table-sm">
            <thead><tr><th>${texts.place}</th><th class="text-end">${texts.ips}</th><th class="text-end">${texts.total}</th></tr></thead>
            <tbody>${shown.map(place => html`<tr><td>${placeName(place)}</td><td class="text-end">${number.format(place.ipCount)}</td><td class="text-end">${number.format(place.count)}</td></tr>`)}
                ${others ? html`<tr><td>${text('others', number.format(others))}</td><td></td><td class="text-end">${number.format(othersCount)}</td></tr>` : nothing}</tbody>
        </table>
        ${others || expanded.has('place') ? html`<button type="button" class="btn btn-sm no-print" @click=${() => toggle('place')}>
            ${expanded.has('place') ? texts['show.less'] : text('show.all', number.format(places.length))}</button>` : nothing}` : nothing}
        ${internal ? html`<p class="mb-0">${text('map.internal', number.format(internal))}</p>` : nothing}
        ${unknown ? html`<p class="mb-0">${text('map.unknown', number.format(unknown))}</p>` : nothing}`;
}

/**
 * Is a chart turned: the lists are then from the base, and the other charts from the left
 * @param {string} name - Name of the chart
 * @returns {boolean} The answer
 */
function isTurned(name) {
    return turned.has(name) && TURNING_TYPES.includes(types[name].value);
}

/** Show the buttons of the charts with bars, with what they do */
function drawTurnButtons() {
    for (const button of turnButtons) {
        const name = button.dataset.turn;
        button.hidden = !TURNING_TYPES.includes(types[name].value);
        button.textContent = LISTS.includes(name) === turned.has(name) ? texts['turn.left'] : texts['turn.base'];
    }
}

/** Draw the page with the last answer */
function draw() {
    const empty = !data.totals.total;
    element('summary').textContent = [periodText(), empty ? texts.empty : text('records', number.format(data.totals.total))].filter(Boolean).join(' · ');
    element('caption').textContent = captionText();
    render(chipsTemplate(), element('chips'));
    drawTurnButtons();
    element('result').hidden = empty;
    if (empty) {
        return;
    }
    render(totals().map(({ title, value, help }, index) => totalTemplate(title, value, help, index === 0)), element('totals'));
    render(sentences().map(sentence => html`<li>${sentence}</li>`), element('sentences'));
    render(timelineTemplate(), element('timeline'));
    for (const name of LISTS) {
        render(listTemplate(name), element(`by-${name}`));
    }
    render(hoursTemplate(), element('hours'));
    render(unopenedTemplate(), element('unopened'));
    render(placesTemplate(), element('places'));
    element('credit').hidden = !data.places;
}

/** Draw the circles of the places. OpenLayers is only loaded when there are some */
async function drawMap() {
    const places = shownPlaces();
    const target = element('places-map');
    target.hidden = !places.length || !data.totals.total;
    if (target.hidden) {
        element('no-base').hidden = true;
        return;
    }
    const { default: LogPlacesMap } = await import(/* webpackChunkName: 'log-places-map' */ './modules/LogPlacesMap.js');
    placesMap ??= new LogPlacesMap(target, place => {
        selectedPlace = place;
        draw();
    }, missing => {
        element('no-base').hidden = !missing;
    });
    // The filters can change while loading
    placesMap.show(shownPlaces(), mainColor.value, types.places.value === 'countries' ? COUNTRY_ZOOM : REGION_ZOOM);
}

/**
 * Is a part in the report
 * @param {string} name - Name of its element
 * @returns {boolean} The answer
 */
function isPart(name) {
    return partInputs.find(input => input.dataset.part === name).checked;
}

/**
 * Allow the report, when it has something
 * @param {boolean} hasRecords - Are there records in the page
 */
function enableReport(hasRecords) {
    const empty = !partInputs.some(({ checked }) => checked);
    for (const button of [element('print'), ...reportButtons]) {
        button.disabled = !hasRecords || empty;
    }
}

/** Use the parts chosen: the printed page is the page itself, without the other ones */
function useParts() {
    for (const input of partInputs) {
        element(input.dataset.part).classList.toggle('log-left-out', !input.checked);
    }
    // A title is not printed alone
    for (const section of page.querySelectorAll('section')) {
        const names = partInputs.filter(({ dataset }) => section.contains(element(dataset.part)));
        section.classList.toggle('log-left-out', !names.some(({ checked }) => checked));
    }
    element('parts-count').textContent = text('parts.count', partInputs.filter(({ checked }) => checked).length, partInputs.length);
    enableReport(Boolean(data?.totals.total));
}

/** Wait for the places and the base map, before printing or saving them */
async function mapReady() {
    await moreLoaded;
    await mapDrawn;
    if (!element('places-map').hidden && isPart('places-map')) {
        await placesMap.ready();
    }
}

/**
 * Read an answer of the server
 * @param {string} address - The address
 * @param {globalThis.AbortSignal} signal - Stops the request
 * @returns {Promise<?object>} The answer, null when there is none
 */
async function read(address, signal) {
    try {
        const response = await fetch(address, { credentials: 'same-origin', signal });
        return response.ok ? await response.json() : null;
    } catch {
        // Said in the page
        return null;
    }
}

/** Read the counts of the filters */
async function load() {
    const params = formParams();
    const request = ++lastRequest;
    requests?.abort();
    requests = new AbortController();
    const { signal } = requests;
    history.replaceState(null, '', `${location.pathname}?${params}`);
    element('export').href = withParams(exportUrl, params);
    // The choice is seen at once, before the charts
    render(chipsTemplate(), element('chips'));
    element('loading').hidden = false;
    element('result').classList.add('log-loading');
    const more = read(withParams(moreUrl, params), signal);
    const answer = await read(withParams(url, params), signal);
    // Only the answer of the last request is shown
    if (request !== lastRequest) {
        return;
    }
    element('loading').hidden = true;
    element('result').classList.remove('log-loading');
    enableReport(Boolean(answer?.totals.total));
    if (!answer) {
        element('summary').textContent = texts.error;
        element('result').hidden = true;
        return;
    }
    data = answer;
    selectedPlace = null;
    showTip(null);
    if (form.elements.period.value !== 'custom') {
        form.elements.from.value = data.from ?? '';
        form.elements.to.value = data.to ?? '';
    }
    draw();
    moreLoaded = loadMore(more, request);
}

/**
 * Add the places and the maps without opening to the page
 * @param {Promise<?object>} more - The answer of the server
 * @param {number} request - The request of the charts
 */
async function loadMore(more, request) {
    const answer = await more;
    if (request !== lastRequest) {
        return;
    }
    Object.assign(data, answer ?? { unopened: [], ipCount: 0, places: null });
    draw();
    mapDrawn = drawMap();
    await mapDrawn;
}

/**
 * Filter with an item of a list
 * @param {string} name - Name of the filter
 * @param {string} value - The value
 */
function keepOnly(name, value) {
    const select = form.elements[name];
    // A second click removes the filter
    select.value = select.value === value ? '' : value;
    load();
}

/**
 * Show all the items of a list, or only the first ones
 * @param {string} name - Name of the list
 */
function toggle(name) {
    if (!expanded.delete(name)) {
        expanded.add(name);
    }
    draw();
}

form.addEventListener('change', ({ target }) => {
    if (target.dataset.color || target.dataset.part) {
        return;
    }
    if (['from', 'to'].includes(target.name)) {
        form.elements.period.value = 'custom';
    }
    // A map of another repository would have no record
    const { repository, map } = form.elements;
    if (repository.value && map.value && !map.value.startsWith(`${repository.value}/`)) {
        (target === map ? repository : map).value = '';
    }
    load();
});
form.addEventListener('submit', event => event.preventDefault());
element('clear').addEventListener('click', () => {
    for (const name of LISTS) {
        form.elements[name].value = '';
    }
    form.elements.period.value = '30';
    load();
});

// The report is the page itself, printed with the whole lists and without the filters
element('print').addEventListener('click', async () => {
    element('print').disabled = true;
    try {
        await mapReady();
    } catch (error) {
        // The other parts of the report do not need the map
        console.error(error);
    }
    enableReport(Boolean(data.totals.total));
    window.print();
});
for (const [name, value] of [['beforeprint', true], ['afterprint', false]]) {
    window.addEventListener(name, () => {
        printing = value;
        // The map is not drawn again for the paper: it is made smaller
        const width = element('places-map').offsetWidth;
        if (value && width) {
            page.style.setProperty('--log-map-width', `${width}px`);
            page.style.setProperty('--log-map-zoom', Math.min(1, PAPER_WIDTH / width));
        }
        if (data) {
            draw();
        }
    });
}

/**
 * Download a file
 * @param {Blob} blob - The file
 * @param {string} title - Its title, whose period is added to make its name
 * @param {string} extension - Its extension
 */
function download(blob, title, extension) {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${fileName(title)}-${data.from}-${data.to}.${extension}`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

/**
 * Tell that a file was not made
 * @param {Error} error - Why, for the console
 * @param {string} name - Name of the text
 */
function showError(error, name) {
    console.error(error);
    element('summary').textContent = texts[name];
    element('summary').scrollIntoView({ block: 'center' });
}

/**
 * Save a chart or the map in an image, as it is shown, with its period and its filters
 * @param {HTMLButtonElement} button - The button of the chart
 */
async function saveImage(button) {
    const card = button.closest('section');
    button.disabled = true;
    try {
        if (card.contains(element('places-map'))) {
            await mapReady();
        }
        const blob = await elementToPng(card, { hide: '.no-print, .ol-zoom', caption: captionText() });
        download(blob, card.querySelector('h2').textContent, 'png');
    } catch (error) {
        showError(error, 'image.error');
    }
    button.disabled = false;
}
for (const button of document.querySelectorAll('#log-statistics .log-save')) {
    button.addEventListener('click', () => saveImage(button));
}

/**
 * A chart for the report
 * @param {HTMLElement} chart - The element
 * @param {string} alt - What it shows
 * @param {object} size - The size, for the image and for the report
 * @param {number} [size.width] - Its width in pixels, the same one on a phone and on a large screen
 * @param {number} [size.maxHeight] - Its highest height in the page, in centimeters
 * @returns {Promise<object>} The block of the report
 */
async function chartBlock(chart, alt, { width, maxHeight } = {}) {
    const blob = await elementToPng(chart, { hide: '.no-print, .ol-zoom', width });
    const { width: imageWidth, height } = await createImageBitmap(blob);
    return { type: 'image', data: new Uint8Array(await blob.arrayBuffer()), width: imageWidth, height, maxHeight, alt };
}

/**
 * A list for the report: a table, whose bars have the colors of the ring when it is the type chosen
 * @param {string} name - Name of the filter
 * @returns {Promise<object[]>} The blocks of the report
 */
async function listBlocks(name) {
    const items = data.by[name];
    const type = types[name].value;
    const ring = type === 'pie';
    // The columns and the tiles are an image, and their table has no bar
    const image = element(`by-${name}`).querySelector('.log-pie, .log-uprights, .log-tiles');
    const withBars = ring || type === 'bars' && !image;
    const { shown, others, othersCount } = topItems(items, ring ? PIE_LIMIT : REPORT_LIMIT, data.chosen[name]);
    const given = ring ? assignColors(listColors[name], shown.map(({ value }) => value), COLORS_COUNT) : null;
    const style = getComputedStyle(page);
    const color = part => style.getPropertyValue(`--log-color-${part}`).trim();
    const total = items.reduce((sum, { count }) => sum + count, 0);
    const row = (label, count, barColor) => [
        label, ...withBars ? [{ bar: count / items[0].count, color: barColor }] : [], number.format(count), percent.format(count / total),
    ];
    const title = form.elements[name].labels[0].textContent;
    return [
        ...image ? [await chartBlock(image, title, ring ? { maxHeight: 5 } : { width: CHART_WIDTH / 2, maxHeight: 8 })] : [],
        {
            type: 'table',
            columns: [
                { title, width: withBars ? 0.4 : 0.7 }, ...withBars ? [{ width: 0.3 }] : [],
                { title: texts.total, width: 0.18, right: true }, { title: '%', width: 0.12, right: true },
            ],
            rows: [
                ...shown.map(({ value, label, count }) => row(label, count, given ? color(given.get(value)) : mainColor.value)),
                ...others ? [row(text('others', number.format(others)), othersCount, given ? color('others') : mainColor.value)] : [],
            ],
        },
    ];
}

/**
 * The places for the report, never with the addresses
 * @returns {Promise<object[]>} The blocks of the report
 */
async function placesBlocks() {
    const places = shownPlaces();
    const withTable = isPart('places');
    if (!places.length || !withTable && !isPart('places-map')) {
        return [];
    }
    const { internal, unknown } = data.places;
    const { shown, others, othersCount } = topItems(places, PLACES_LIMIT);
    return [
        { type: 'heading', text: element('places').closest('section').querySelector('h2').textContent },
        ...isPart('places-map') ? [await chartBlock(element('places-map'), texts.place, { maxHeight: 9 })] : [],
        ...withTable ? [{
            type: 'table',
            columns: [{ title: texts.place, width: 0.6 }, { title: texts.ips, width: 0.2, right: true }, { title: texts.total, width: 0.2, right: true }],
            rows: [
                ...shown.map(place => [placeName(place), number.format(place.ipCount), number.format(place.count)]),
                ...others ? [[text('others', number.format(others)), '', number.format(othersCount)]] : [],
            ],
        }] : [],
        ...withTable && internal ? [{ type: 'text', text: text('map.internal', number.format(internal)) }] : [],
        ...withTable && unknown ? [{ type: 'text', text: text('map.unknown', number.format(unknown)) }] : [],
        { type: 'small', text: 'IP Geolocation by DB-IP (https://db-ip.com)' },
    ];
}

/**
 * The report, with the same content as the printed one. The charts are images and the lists are tables which can be changed
 * @returns {Promise<import('./modules/ReportFile.js').Report>} The report
 */
async function makeReport() {
    const sectionTitle = name => ({ type: 'heading', text: element(name).closest('section').querySelector('h2').textContent });
    const title = page.querySelector('h1').textContent;
    const blocks = [
        { type: 'title', text: title },
        { type: 'text', text: [element('site').textContent, captionText()].filter(Boolean).join(' · ') },
    ];
    if (isPart('totals') || isPart('sentences')) {
        blocks.push(sectionTitle('sentences'));
    }
    if (isPart('totals')) {
        blocks.push({
            type: 'table',
            columns: [{ width: 0.35 }, { width: 0.2, right: true }, { width: 0.45 }],
            rows: totals().map(({ title: name, value, help }) => [name, number.format(value), help]),
        });
    }
    if (isPart('sentences')) {
        blocks.push({ type: 'list', items: sentences() });
    }
    if (isPart('timeline')) {
        blocks.push(sectionTitle('timeline'), await chartBlock(element('timeline'), texts.total, { width: CHART_WIDTH }));
    }
    for (const name of LISTS.filter(list => isPart(`by-${list}`))) {
        blocks.push(sectionTitle(`by-${name}`), ...await listBlocks(name));
    }
    if (isPart('unopened')) {
        const { shown, others } = topItems(data.unopened, REPORT_LIMIT);
        blocks.push(sectionTitle('unopened'), shown.length ? {
            type: 'table',
            columns: [{ title: texts['unopened.map'], width: 0.75 }, { title: texts['unopened.last'], width: 0.25, right: true }],
            rows: [
                ...shown.map(({ id, title: name, last }) => [name ? `${name} (${id})` : id, last ? fullDay.format(parseDay(last)) : texts['unopened.never']]),
                ...others ? [[text('others', number.format(others)), '']] : [],
            ],
        } : { type: 'text', text: texts['unopened.none'] });
    }
    if (isPart('hours')) {
        blocks.push(sectionTitle('hours'), await chartBlock(element('hours'), texts['unit.grid'], { width: CHART_WIDTH }));
    }
    blocks.push(...await placesBlocks());
    return { title, lang, page: texts['report.page'], blocks };
}

/**
 * Download the report in a text document
 * @param {HTMLButtonElement} button - The button of the format
 */
async function saveReport(button) {
    button.disabled = true;
    try {
        const { toDocx, toOdt } = await import(/* webpackChunkName: 'report-file' */ './modules/ReportFile.js');
        await mapReady();
        const report = await makeReport();
        download(button.value === 'odt'
            ? new Blob([toOdt(report)], { type: 'application/vnd.oasis.opendocument.text' })
            : new Blob([toDocx(report)], { type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' }), report.title, button.value);
    } catch (error) {
        showError(error, 'report.error');
    }
    enableReport(Boolean(data.totals.total));
}
for (const button of reportButtons) {
    button.addEventListener('click', () => saveReport(button));
}

/**
 * Read a choice kept in the browser
 * @param {string} key - The name of the choice
 * @returns {{[name: string]: string}} The choice, empty without one
 */
function readChoice(key) {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? {};
    } catch {
        return {};
    }
}

/**
 * Keep a choice in the browser. When it refuses, the choice is only for this page
 * @param {string} key - The name of the choice
 * @param {{[name: string]: string}} choice - The choice
 */
function keepChoice(key, choice) {
    try {
        localStorage.setItem(key, JSON.stringify(choice));
    } catch {
        // Nothing is kept
    }
}

for (const [name, type] of Object.entries(readChoice(TYPES_KEY))) {
    if (Array.from(types[name]?.options ?? []).some(option => option.value === type)) {
        types[name].value = type;
    }
}
// Only the parts left out are kept: a new part is in the report
const leftOut = readChoice(PARTS_KEY);
for (const input of partInputs) {
    input.checked = !leftOut[input.dataset.part];
}
useParts();

/** Keep the parts chosen, and use them */
function changeParts() {
    keepChoice(PARTS_KEY, Object.fromEntries(partInputs.filter(({ checked }) => !checked).map(({ dataset }) => [dataset.part, 'out'])));
    useParts();
}
for (const input of partInputs) {
    input.addEventListener('change', changeParts);
}
for (const button of form.querySelectorAll('[data-parts]')) {
    button.addEventListener('click', () => {
        for (const input of partInputs) {
            input.checked = button.dataset.parts === 'all';
        }
        changeParts();
    });
}
for (const name of Object.keys(readChoice(DIRECTIONS_KEY))) {
    turned.add(name);
}
for (const button of turnButtons) {
    button.addEventListener('click', () => {
        const name = button.dataset.turn;
        if (!turned.delete(name)) {
            turned.add(name);
        }
        keepChoice(DIRECTIONS_KEY, Object.fromEntries(Array.from(turned, item => [item, 'turned'])));
        if (data) {
            draw();
        }
    });
}
for (const select of Object.values(types)) {
    select.addEventListener('change', () => {
        keepChoice(TYPES_KEY, Object.fromEntries(Object.entries(types).map(([name, { value }]) => [name, value])));
        if (!data) {
            return;
        }
        if (select === types.places) {
            selectedPlace = null;
            mapDrawn = drawMap();
        }
        draw();
    });
}

/**
 * Use colors, and the ones of the style sheet for the other ones
 * @param {{[name: string]: string}} choice - The colors chosen, as #rrggbb
 */
function useColors(choice) {
    for (const input of colors) {
        const variable = `--log-${input.dataset.color}`;
        page.style.removeProperty(variable);
        if (/^#[0-9a-f]{6}$/i.test(choice[input.dataset.color] ?? '')) {
            page.style.setProperty(variable, choice[input.dataset.color]);
        }
        input.value = getComputedStyle(page).getPropertyValue(variable).trim();
    }
}
useColors(readChoice(COLORS_KEY));
for (const input of colors) {
    input.addEventListener('input', () => page.style.setProperty(`--log-${input.dataset.color}`, input.value));
    input.addEventListener('change', () => {
        // Only the colors changed: the other ones follow the style sheet
        keepChoice(COLORS_KEY, { ...readChoice(COLORS_KEY), [input.dataset.color]: input.value });
        placesMap?.show(shownPlaces(), mainColor.value, types.places.value === 'countries' ? COUNTRY_ZOOM : REGION_ZOOM);
    });
}
element('colors-reset').addEventListener('click', () => {
    keepChoice(COLORS_KEY, {});
    useColors({});
    placesMap?.show(shownPlaces(), mainColor.value, types.places.value === 'countries' ? COUNTRY_ZOOM : REGION_ZOOM);
});

/**
 * One tooltip for the bars and the cells, by mouse, by touch or by keyboard
 * @param {?HTMLElement} item - The element, null to hide the tooltip
 */
function showTip(item) {
    page.querySelector('.log-active')?.classList.remove('log-active');
    tooltip.hidden = !item;
    if (!item) {
        return;
    }
    tooltip.textContent = item.dataset.tip;
    const box = item.getBoundingClientRect();
    const left = box.left + box.width / 2 - tooltip.offsetWidth / 2;
    tooltip.style.left = `${Math.max(4, Math.min(left, document.documentElement.clientWidth - tooltip.offsetWidth - 4))}px`;
    tooltip.style.top = `${Math.max(4, box.top - tooltip.offsetHeight - 6)}px`;
}
page.addEventListener('pointerover', ({ target }) => showTip(target.closest('[data-tip]')));
document.addEventListener('scroll', () => showTip(null), { passive: true });
page.addEventListener('pointerleave', () => showTip(null));
page.addEventListener('focusout', () => showTip(null));

// The arrows go from a value to another one
page.addEventListener('keydown', event => {
    const { target, key } = event;
    if (!target.dataset.steps) {
        return;
    }
    // From a column to the next one, and from a line to the next one
    const [across, down] = target.dataset.steps.split(' ').map(Number);
    const items = Array.from(target.querySelectorAll('[data-tip]'));
    const current = items.findIndex(item => item.classList.contains('log-active'));
    const next = {
        ArrowLeft: current < 0 ? items.length - 1 : current - across,
        ArrowRight: current < 0 ? 0 : current + across,
        ArrowUp: current < 0 ? items.length - 1 : current - down,
        ArrowDown: current < 0 ? 0 : current + down,
        Home: 0,
        End: items.length - 1,
        Escape: -1,
    }[key];
    if (next === undefined) {
        return;
    }
    event.preventDefault();
    if (key === 'Escape') {
        showTip(null);
    } else if (items[next]) {
        showTip(items[next]);
        items[next].classList.add('log-active');
    }
});

/** The period and the filters stay below the header of the page, when it does not scroll */
function placeCurrent() {
    const header = document.getElementById('header');
    const fixed = header && ['fixed', 'sticky'].includes(getComputedStyle(header).position);
    page.style.setProperty('--log-top', `${fixed ? header.offsetHeight : 0}px`);
}
placeCurrent();
window.addEventListener('resize', placeCurrent);

// The other filters take the whole screen of a phone: there, they are opened on demand
element('more').open = window.matchMedia('(min-width: 768px)').matches;

load();
