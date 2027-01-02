/**
 * Script of the page of the log statistics, in the administration: charts,
 * report and map of the records chosen.
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing, svg } from 'lit-html';
import { elementToPng, fileName } from './modules/ElementImage.js';
import { axisTop, colorStep, parseDay, timeline, topItems } from './modules/LogStatistics.js';

const { url, exportUrl, lang, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).logStatistics;

/** Items of a list before "Show all", and in the report */
const LIST_LIMIT = 8;
const REPORT_LIMIT = 50;
const PLACES_LIMIT = 20;
const COLOR_STEPS = 5;
/** Parts of a ring: one by color, the other items are together in gray */
const PIE_LIMIT = 7;
/** The types of the charts are kept in the browser */
const TYPES_KEY = 'lizmap-log-statistics-charts';
const COLORS_KEY = 'lizmap-log-statistics-colors';
const LISTS = ['key', 'repository', 'map', 'user'];

const element = name => document.getElementById(`log-${name}`);
const page = document.getElementById('log-statistics');
const form = element('filters');
const tooltip = element('tooltip');

const number = new Intl.NumberFormat(lang);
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
/** Is the page drawn for the report */
let printing = false;
let lastRequest = 0;
/** The lists of types, by chart */
const types = Object.fromEntries(Array.from(document.querySelectorAll('#log-statistics [data-chart]'), select => [select.dataset.chart, select]));
let placesMap = null;
let selectedPlace = null;

/**
 * Put a value in a text
 * @param {string} name - Name of the text, with %s
 * @param {string|number} value - The value
 * @returns {string} The text
 */
function text(name, value) {
    return texts[name].replace('%s', () => value);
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
    return data.from && data.to
        ? `${fullDay.format(parseDay(data.from))} – ${fullDay.format(parseDay(data.to))}` : '';
}

/**
 * The filters in words, for the title of the results and of the report
 * @returns {string} The text
 */
function filtersText() {
    return LISTS.filter(name => form.elements[name].value).map(name => {
        const select = form.elements[name];
        return `${select.labels[0].textContent}: ${select.selectedOptions[0].textContent}`;
    }).join(' · ');
}

/**
 * A number with its title
 * @param {string} title - The title
 * @param {number} value - The number
 * @param {string} help - The text below
 * @returns {import('lit-html').TemplateResult} The template
 */
function totalTemplate(title, value, help) {
    return html`<div class="card card-body"><div>${title}</div><div class="log-total">${number.format(value)}</div><small>${help}</small></div>`;
}

/**
 * The comparison with the period before
 * @param {string} name - Name of the total
 * @returns {string} The text
 */
function previousText(name) {
    if (!data.previous) {
        return '';
    }
    const before = data.previous[name];
    return before ? text('previous', change.format(data.totals[name] / before - 1)) : texts['previous.none'];
}

/**
 * The totals of the period
 * @returns {import('lit-html').TemplateResult} The template
 */
function totalsTemplate() {
    const { total, maps, users, anonymous } = data.totals;
    const days = (parseDay(data.to) - parseDay(data.from)) / 86400000 + 1;
    const average = new Intl.NumberFormat(lang, { maximumFractionDigits: total / days < 10 ? 1 : 0 }).format(total / days);
    return html`
        ${totalTemplate(texts.total, total, previousText('total') || text('total.by.day', average))}
        ${totalTemplate(texts.maps, maps, previousText('maps'))}
        ${totalTemplate(texts.users, users, previousText('users'))}
        ${totalTemplate(texts.anonymous, anonymous, text('anonymous.help', percent.format(anonymous / total)))}`;
}

/**
 * A chart over an axis, in columns, line or area
 * @param {string} title - What is counted
 * @param {Array<{name: string, label: string, count: number}>} items - The items, with their name and the short one below the axis
 * @param {string} type - columns, line or area
 * @returns {import('lit-html').TemplateResult} The template
 */
function axisTemplate(title, items, type) {
    const top = axisTop(Math.max(...items.map(item => item.count)));
    // At most eight texts below the axis, about five for the long ones
    const step = Math.max(1, Math.ceil(items.length / (items.some(({ label }) => label.length > 4) ? 5 : 8)));
    const height = count => count / top * 100;
    const points = items.map(({ count }, index) => `${index + 0.5},${100 - height(count)}`).join(' ');
    return html`
        <p>${title}</p>
        <div class="log-chart" role="img" aria-label=${title}>
            <div class="log-axis"><span>${number.format(top)}</span><span>${number.format(top / 2)}</span><span>0</span></div>
            <div class="log-bars">
                ${type === 'columns' ? nothing : html`<svg viewBox="0 0 ${items.length} 100" preserveAspectRatio="none" aria-hidden="true">
                    ${type === 'area' ? svg`<polygon points="0.5,100 ${points} ${items.length - 0.5},100"></polygon>` : nothing}
                    <polyline points=${points}></polyline></svg>`}
                ${items.map(({ name, count }) => html`<div data-tip=${tip(name, count)}>
                    ${type === 'columns' ? html`<span style="height: ${height(count)}%"></span>` : html`<i style="bottom: ${height(count)}%"></i>`}</div>`)}
            </div>
            <div class="log-dates">
                ${items.filter((_, index) => index % step === 0).map(({ label }, index) => html`
                    <span style="left: ${index * step / items.length * 100}%">${label}</span>`)}
            </div>
        </div>`;
}

/**
 * The records over time
 * @returns {import('lit-html').TemplateResult} The template
 */
function timelineTemplate() {
    const { unit, bars } = timeline(data.times.days, data.from, data.to);
    const items = bars.map(({ day, count }) => ({
        name: (unit === 'month' ? month : fullDay).format(parseDay(day)),
        label: (unit === 'month' ? month : shortDay).format(parseDay(day)),
        count,
    }));
    return html`
        ${axisTemplate(texts[`unit.${unit}`], items, types.timeline.value)}
        <details class="no-print"><summary>${texts.table}</summary>
            <table class="table table-sm"><thead><tr><th>${texts.date}</th><th class="text-end">${texts.total}</th></tr></thead>
                <tbody>${items.map(({ name, count }) => html`<tr><td>${name}</td><td class="text-end">${number.format(count)}</td></tr>`)}</tbody>
            </table>
        </details>`;
}

/**
 * The ring of a list. Its colors are explained by the list beside
 * @param {Array<{label: string, count: number}>} parts - The parts, the other items included
 * @param {number} others - The number of other items, in the last part
 * @returns {import('lit-html').TemplateResult} The template
 */
function pieTemplate(parts, others) {
    const { total } = data.totals;
    let before = 0;
    return html`<svg class="log-pie" viewBox="0 0 42 42" aria-hidden="true">
        ${parts.map(({ label, count }, index) => {
            const length = count / total * 100;
            // A space between the parts, except for the smallest ones
            const drawn = parts.length > 1 && length > 1 ? length - 0.5 : length;
            const offset = -before;
            before += length;
            return svg`<circle class="log-color-${others && index === parts.length - 1 ? 'others' : index + 1}" cx="21" cy="21" r="16" pathLength="100"
                stroke-dasharray="${drawn} ${100 - drawn}" stroke-dashoffset=${offset} data-tip=${tip(label, count)}></circle>`;
        })}</svg>`;
}

/**
 * The records by subject, repository, map or user
 * @param {string} name - Name of the filter
 * @returns {import('lit-html').TemplateResult} The template
 */
function listTemplate(name) {
    const items = data.by[name];
    const type = types[name].value;
    const pie = type === 'pie';
    let limit = expanded.has(name) ? Infinity : LIST_LIMIT;
    if (printing) {
        limit = REPORT_LIMIT;
    }
    const { shown, others, othersCount } = topItems(items, pie ? PIE_LIMIT : limit);
    const max = items[0]?.count;
    const othersText = text('others', number.format(others));
    const part = count => percent.format(count / data.totals.total);
    const values = count => html`<span class="log-value">${number.format(count)} <small>${part(count)}</small></span>`;
    const swatch = color => pie ? html`<span class="log-swatch log-color-${color}"></span>` : nothing;
    const more = !pie && (others || expanded.has(name)) ? html`
        <button type="button" class="btn btn-sm no-print" @click=${() => toggle(name)}>
            ${expanded.has(name) ? texts['show.less'] : text('show.all', number.format(items.length))}
        </button>` : nothing;
    if (type === 'table') {
        return html`<table class="table table-sm">
            <thead><tr><th>${form.elements[name].labels[0].textContent}</th><th class="text-end">${texts.total}</th><th class="text-end">%</th></tr></thead>
            <tbody>${shown.map(({ value, label, count }) => html`<tr>
                <td><button type="button" class="log-cell-button" title=${text('filter.by', label)} @click=${() => keepOnly(name, value)}>${label}</button></td>
                <td class="text-end">${number.format(count)}</td><td class="text-end">${part(count)}</td></tr>`)}
                ${others ? html`<tr><td>${othersText}</td><td class="text-end">${number.format(othersCount)}</td><td class="text-end">${part(othersCount)}</td></tr>` : nothing}</tbody>
        </table>${more}`;
    }
    return html`
        ${pie ? pieTemplate(others ? [...shown, { label: othersText, count: othersCount }] : shown, others) : nothing}
        <ul class="log-list">
            ${shown.map(({ value, label, count }, index) => html`<li>
                <button type="button" title=${text('filter.by', label)} @click=${() => keepOnly(name, value)}>
                    <span class="log-label">${swatch(index + 1)}${label}</span>${values(count)}
                    ${pie ? nothing : html`<span class="log-bar"><span style="width: ${count / max * 100}%"></span></span>`}
                </button></li>`)}
            ${others ? html`<li class="log-others"><span class="log-label">${swatch('others')}${othersText}</span>${values(othersCount)}</li>` : nothing}
        </ul>
        ${more}`;
}

/**
 * The records by day of the week and hour
 * @returns {import('lit-html').TemplateResult} The template
 */
function hoursTemplate() {
    const { hours } = data.times;
    const max = Math.max(...hours.flat());
    const type = types.hours.value;
    if (type === 'hour') {
        const items = hours[0].map((_, hour) => ({ name: `${hour}h`, label: `${hour}h`, count: hours.reduce((sum, counts) => sum + counts[hour], 0) }));
        return axisTemplate(texts['unit.hour'], items, 'columns');
    }
    if (type === 'weekday') {
        const items = hours.map((counts, day) => ({ name: weekdays[day][1], label: weekdays[day][0].slice(0, 3), count: counts.reduce((sum, count) => sum + count, 0) }));
        return axisTemplate(texts['unit.weekday'], items, 'columns');
    }
    return html`
        <div class="log-hours">
            ${hours.map((counts, day) => html`<span>${weekdays[day][0]}</span>
                ${counts.map((count, hour) => html`<span class="log-cell log-step-${colorStep(count, max, COLOR_STEPS)}"
                    data-tip=${tip(`${weekdays[day][1]}, ${hour}h`, count)}></span>`)}`)}
            <span></span>${[0, 6, 12, 18].map(hour => html`<span class="log-hour">${hour}h</span>`)}
        </div>
        <p class="log-legend"><small>${texts.less}</small>
            ${Array.from({ length: COLOR_STEPS + 1 }, (_, step) => html`<span class="log-cell log-step-${step}"></span>`)}
            <small>${texts.more} (${number.format(max)})</small></p>
        <details class="no-print"><summary>${texts.table}</summary><div class="table-responsive">
            <table class="table table-sm"><thead><tr><th>${texts.hour}</th>${weekdays.map(([short]) => html`<th class="text-end">${short}</th>`)}</tr></thead>
                <tbody>${Array.from({ length: 24 }, (_, hour) => html`<tr><th>${hour}h</th>
                    ${hours.map(counts => html`<td class="text-end">${number.format(counts[hour])}</td>`)}</tr>`)}</tbody>
            </table></div>
        </details>`;
}

/**
 * The name of a place
 * @param {object} place - The place
 * @returns {string} The name
 */
function placeName(place) {
    const { city, region, country } = place;
    return [city, region === city ? '' : region, country].filter(Boolean).join(', ') || texts['country.only'];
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
    const { places, internal, unknown } = data.places;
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
    element('summary').textContent = [periodText(), filtersText(), empty ? texts.empty : ''].filter(Boolean).join(' · ');
    element('result').hidden = empty;
    if (empty) {
        return;
    }
    render(totalsTemplate(), element('totals'));
    render(timelineTemplate(), element('timeline'));
    for (const name of LISTS) {
        render(listTemplate(name), element(`by-${name}`));
    }
    render(hoursTemplate(), element('hours'));
    render(placesTemplate(), element('places'));
}

/** Draw the circles of the places. OpenLayers is only loaded when there are some */
async function drawMap() {
    const places = data.places?.places ?? [];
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
    placesMap.show(data.places?.places ?? [], mainColor.value);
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
        const blob = await elementToPng(card, { hide: '.no-print, .ol-zoom', caption: element('summary').textContent });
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
        if (data) {
            draw();
        }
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
        placesMap?.show(data?.places?.places ?? [], mainColor.value);
    });
}
element('colors-reset').addEventListener('click', () => {
    keepChoice(COLORS_KEY, {});
    useColors({});
    placesMap?.show(data?.places?.places ?? [], mainColor.value);
});

// One tooltip for the bars and the cells, by mouse or by touch
page.addEventListener('pointerover', ({ target }) => {
    const item = target.closest('[data-tip]');
    tooltip.hidden = !item;
    if (!item) {
        return;
    }
    tooltip.textContent = item.dataset.tip;
    const box = item.getBoundingClientRect();
    const left = box.left + box.width / 2 - tooltip.offsetWidth / 2;
    tooltip.style.left = `${Math.max(4, Math.min(left, document.documentElement.clientWidth - tooltip.offsetWidth - 4))}px`;
    tooltip.style.top = `${box.top - tooltip.offsetHeight - 6}px`;
});
document.addEventListener('scroll', () => tooltip.hidden = true, { passive: true });
page.addEventListener('pointerleave', () => tooltip.hidden = true);

load();
