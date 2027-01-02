/**
 * Script of the page of the log statistics, in the administration: charts,
 * report and map of the records chosen.
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing, svg } from 'lit-html';
import { elementToPng, fileName } from './modules/ElementImage.js';
import {
    assignColors, axisTop, colorStep, parseDay, periodLength, shiftDays, sumDays, timeline, topItems, weekdayCounts,
} from './modules/LogStatistics.js';

const { url, exportUrl, keys, lang, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).logStatistics;

/** Items of a list before "Show all", and in the report */
const LIST_LIMIT = 8;
const REPORT_LIMIT = 50;
const PLACES_LIMIT = 20;
const COLOR_STEPS = 5;
/** Zoom of the map when there is only one place */
const REGION_ZOOM = 9;
const COUNTRY_ZOOM = 5;
/** Parts of a ring: one by color, the other items are together in gray */
const PIE_LIMIT = 7;
const COLORS_COUNT = 8;
/** The types of the charts are kept in the browser */
const TYPES_KEY = 'lizmap-log-statistics-charts';
const COLORS_KEY = 'lizmap-log-statistics-colors';
const WEEK = 7;
const HOURS = 24;
const LISTS = ['key', 'repository', 'map', 'user'];

const element = name => document.getElementById(`log-${name}`);
const page = document.getElementById('log-statistics');
const form = element('filters');
const tooltip = element('tooltip');

const number = new Intl.NumberFormat(lang);
const decimal = new Intl.NumberFormat(lang, { maximumFractionDigits: 1 });
const percent = new Intl.NumberFormat(lang, { style: 'percent', maximumFractionDigits: 0 });
const change = new Intl.NumberFormat(lang, { style: 'percent', maximumFractionDigits: 0, signDisplay: 'exceptZero' });
const fullDay = new Intl.DateTimeFormat(lang, { dateStyle: 'medium', timeZone: 'UTC' });
const shortDay = new Intl.DateTimeFormat(lang, { day: 'numeric', month: 'short', timeZone: 'UTC' });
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
/** The lists of types, by chart */
const types = Object.fromEntries(Array.from(document.querySelectorAll('#log-statistics [data-chart]'), select => [select.dataset.chart, select]));
let placesMap = null;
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
    return LISTS.filter(name => data.chosen[name]).map(name => html`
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
 * @returns {import('lit-html').TemplateResult} The template
 */
function totalsTemplate() {
    const { total, maps, mapsAnonymous, users } = data.totals;
    const average = weekdaySums().sums.reduce((sum, count) => sum + count, 0) / periodLength(data.hours.from, data.hours.to);
    // The other subjects have no opening
    const withMaps = maps || !data.chosen.key;
    return html`
        ${withMaps ? html`
            ${totalTemplate(texts.maps, maps, previousText('maps'), true)}
            ${totalTemplate(texts['maps.anonymous'], mapsAnonymous, maps ? text('maps.anonymous.help', percent.format(mapsAnonymous / maps)) : '')}` : nothing}
        ${totalTemplate(texts.users, users, previousText('users') || texts['users.help'])}
        ${totalTemplate(texts['total.all'], total, [text('total.by.day', averageText(average)), previousText('total')].filter(Boolean).join(' · '), !withMaps)}`;
}

/**
 * What the charts show, in sentences
 * @returns {import('lit-html').TemplateResult} The template
 */
function sentencesTemplate() {
    const { maps } = data.totals;
    const days = Object.entries(sumDays(Object.values(data.days))).sort((a, b) => b[1] - a[1]);
    const { sums, days: weekdaysCount } = weekdaySums();
    const length = periodLength(data.hours.from, data.hours.to);
    const sentences = [];
    if (maps) {
        const compared = previousText('maps');
        sentences.push(`${text('summary.maps', number.format(maps))}${compared ? ` (${compared})` : ''}.`);
    }
    if (data.mostOpened && maps && !data.chosen.map) {
        sentences.push(text('summary.map', data.mostOpened.label, percent.format(data.mostOpened.count / maps)));
    }
    if (days.length > 1) {
        sentences.push(text('summary.day', fullDay.format(parseDay(days[0][0])), number.format(days[0][1])));
    }
    // One week is not enough to compare its days
    if (length >= 2 * WEEK && sums.some(Boolean)) {
        const averages = sums.map((sum, day) => sum / weekdaysCount[day]);
        const hours = Array.from({ length: HOURS }, (_, hour) => data.hours.counts.reduce((sum, counts) => sum + counts[hour], 0));
        const hour = hours.indexOf(Math.max(...hours));
        sentences.push(text('summary.hours', weekdays[averages.indexOf(Math.max(...averages))][1], `${hour}h`, `${(hour + 1) % HOURS}h`));
    }
    if (data.unopened.length) {
        sentences.push(text('summary.unopened', number.format(data.unopened.length)));
    }
    return html`${sentences.map(sentence => html`<li>${sentence}</li>`)}`;
}

/**
 * A chart over an axis, in columns, line or area
 * @param {string} title - What is counted
 * @param {Array<{name: string, label: string, count: number, tip: string, partial: ?boolean, parts: ?Array<{color: string|number, count: number}>, before: ?number}>} items
 * The items, with their name, the short one below the axis, their tooltip, their parts from the bottom and the count of the period before
 * @param {string} type - columns, line or area
 * @returns {import('lit-html').TemplateResult} The template
 */
function axisTemplate(title, items, type) {
    const top = axisTop(Math.max(...items.map(({ count, before }) => Math.max(count, before ?? 0))));
    // At most eight texts below the axis, about five for the long ones
    const step = Math.max(1, Math.ceil(items.length / (items.some(({ label }) => label.length > 4) ? 5 : 8)));
    const height = count => count / top * 100;
    const line = counts => counts.map((count, index) => `${index + 0.5},${100 - height(count)}`).join(' ');
    const points = line(items.map(({ count }) => count));
    const compared = items.some(({ before }) => before !== undefined);
    const column = ({ count, partial, parts }) => parts
        ? html`<span class="log-stack${partial ? ' log-partial' : ''}" style="height: ${height(count)}%">${parts.filter(part => part.count).map(part => html`
            <span class="log-color-${part.color}" style="flex-grow: ${part.count}"></span>`)}</span>`
        : html`<span class=${partial ? 'log-partial' : ''} style="height: ${height(count)}%"></span>`;
    return html`
        <p>${title}</p>
        <div class="log-chart">
            <div class="log-axis" aria-hidden="true"><span>${decimal.format(top)}</span><span>${decimal.format(top / 2)}</span><span>0</span></div>
            <div class="log-bars" role="img" tabindex="0" data-columns="1" aria-label="${title}. ${texts.keyboard}">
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
        ${axisTemplate(texts[`unit.${unit}`], items, drawn)}
        <ul class="log-key">
            ${list.map(({ label, color }) => html`<li><span class="log-swatch log-color-${color}"></span>${label}</li>`)}
            ${before ? html`<li><span class="log-swatch log-now"></span>${texts.now}</li><li><span class="log-dash"></span>${texts.before}</li>` : nothing}
            ${type === 'previous' && !before ? html`<li>${texts['before.none']}</li>` : nothing}
            ${items.some(({ partial }) => partial) ? html`<li><span class="log-swatch ${partialColor}"></span>${texts.partial}</li>` : nothing}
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
    if (printing) {
        limit = REPORT_LIMIT;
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
    const more = !pie && (others || expanded.has(name)) ? html`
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
            return { name: `${hour}h`, label: `${hour}h`, count, tip: averageTip(`${hour}h`, count) };
        }), 'columns');
    }
    if (type === 'weekday') {
        return axisTemplate(texts['unit.weekday'], sums.map((sum, day) => {
            const count = days[day] ? sum / days[day] : 0;
            return { name: weekdays[day][1], label: weekdays[day][0].slice(0, 3), count, tip: averageTip(weekdays[day][1], count) };
        }), 'columns');
    }
    const averages = counts.map((hours, day) => hours.map(count => days[day] ? count / days[day] : 0));
    const max = Math.max(...averages.flat());
    return html`
        <p>${texts['unit.grid']}</p>
        <div class="log-hours" role="img" tabindex="0" data-columns=${HOURS} aria-label="${texts['unit.grid']}. ${texts.keyboard}">
            ${averages.map((hours, day) => html`<span>${weekdays[day][0]}</span>
                ${hours.map((count, hour) => html`<span class="log-cell log-step-${colorStep(count, max, COLOR_STEPS)}"
                    data-tip=${averageTip(`${weekdays[day][1]}, ${hour}h`, count)}></span>`)}`)}
            <span></span>${[0, 6, 12, 18].map(hour => html`<span class="log-hour">${hour}h</span>`)}
        </div>
        <p class="log-legend"><small>${texts.less}</small>
            ${Array.from({ length: COLOR_STEPS + 1 }, (_, step) => html`<span class="log-cell log-step-${step}"></span>`)}
            <small>${texts.more} (${averageText(max)})</small></p>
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
        ${unknown ? html`<p class="mb-0">${text('map.unknown', number.format(unknown))}</p>` : nothing}
        <p class="mb-0"><small><a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a></small></p>`;
}

/** Draw the page with the last answer */
function draw() {
    const empty = !data.totals.total;
    element('summary').textContent = [periodText(), empty ? texts.empty : ''].filter(Boolean).join(' · ');
    element('caption').textContent = captionText();
    render(chipsTemplate(), element('chips'));
    element('result').hidden = empty;
    if (empty) {
        return;
    }
    render(totalsTemplate(), element('totals'));
    render(sentencesTemplate(), element('sentences'));
    render(timelineTemplate(), element('timeline'));
    for (const name of LISTS) {
        render(listTemplate(name), element(`by-${name}`));
    }
    render(hoursTemplate(), element('hours'));
    render(unopenedTemplate(), element('unopened'));
    render(placesTemplate(), element('places'));
}

/** Draw the circles of the places. OpenLayers is only loaded when there are some */
async function drawMap() {
    const places = shownPlaces();
    const target = element('places-map');
    target.hidden = !places.length || !data.totals.total;
    if (target.hidden) {
        return;
    }
    const { default: LogPlacesMap } = await import(/* webpackChunkName: 'log-places-map' */ './modules/LogPlacesMap.js');
    placesMap ??= new LogPlacesMap(target, place => {
        selectedPlace = place;
        draw();
    });
    // The filters can change while loading
    placesMap.show(shownPlaces(), mainColor.value, types.places.value === 'countries' ? COUNTRY_ZOOM : REGION_ZOOM);
}

/** Read the counts of the filters */
async function load() {
    const params = formParams();
    const request = ++lastRequest;
    history.replaceState(null, '', `${location.pathname}?${params}`);
    element('export').href = withParams(exportUrl, params);
    element('result').classList.add('log-loading');
    let answer = null;
    try {
        const response = await fetch(withParams(url, params), { credentials: 'same-origin' });
        answer = response.ok ? await response.json() : null;
    } catch {
        // Said below
    }
    // Only the answer of the last request is shown
    if (request !== lastRequest) {
        return;
    }
    element('result').classList.remove('log-loading');
    element('print').disabled = !answer;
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
    await drawMap();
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
    if (target.dataset.color) {
        return;
    }
    if (['from', 'to'].includes(target.name)) {
        form.elements.period.value = 'custom';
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
element('print').addEventListener('click', () => window.print());
for (const [name, value] of [['beforeprint', true], ['afterprint', false]]) {
    window.addEventListener(name, () => {
        printing = value;
        if (data) {
            draw();
        }
    });
}

/**
 * Save a chart or the map in an image, as it is shown, with its period and its filters
 * @param {HTMLButtonElement} button - The button of the chart
 */
async function saveImage(button) {
    const card = button.closest('section');
    button.disabled = true;
    try {
        const blob = await elementToPng(card, { hide: '.no-print, .ol-zoom', caption: captionText() });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `${fileName(card.querySelector('h2').textContent)}-${data.from}-${data.to}.png`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
    } catch (error) {
        console.error(error);
        element('summary').textContent = texts['image.error'];
        element('summary').scrollIntoView({ block: 'center' });
    }
    button.disabled = false;
}
for (const button of document.querySelectorAll('#log-statistics .log-save')) {
    button.addEventListener('click', () => saveImage(button));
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
for (const select of Object.values(types)) {
    select.addEventListener('change', () => {
        keepChoice(TYPES_KEY, Object.fromEntries(Object.entries(types).map(([name, { value }]) => [name, value])));
        if (!data) {
            return;
        }
        if (select === types.places) {
            selectedPlace = null;
            drawMap();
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
    const columns = Number(target.dataset.columns);
    if (!columns) {
        return;
    }
    const items = Array.from(target.querySelectorAll('[data-tip]'));
    const current = items.findIndex(item => item.classList.contains('log-active'));
    const next = {
        ArrowLeft: current < 0 ? items.length - 1 : current - 1,
        ArrowRight: current + 1,
        ArrowUp: columns > 1 && current >= 0 ? current - columns : undefined,
        ArrowDown: columns > 1 && current >= 0 ? current + columns : undefined,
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
