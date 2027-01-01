/**
 * Script of the "What applies here?" page: choose a place and read the layers
 * of the map covering it.
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing } from 'lit-html';
import PlacePicker from './modules/PlacePicker.js';
import { MAIN_ATTRIBUTES, groupLayers, placeToHash } from './modules/SiteInfo.js';

const { url, alertUrl, params, searches, bbox, proj, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).siteInfo;
const resultElement = document.getElementById('siteinfo-result');

/** Only the answer of the last request is shown */
let lastRequest = 0;

/**
 * The value of an attribute, a link when it is a web address
 * @param {string} value - The value
 * @returns {string|import('lit-html').TemplateResult} The template
 */
function valueTemplate(value) {
    return /^https?:\/\/\S+$/i.test(value) ? html`<a href=${value} target="_blank" rel="noopener">${value}</a>` : value;
}

/**
 * The attributes of a feature
 * @param {Array<{label: string, value: string}>} attributes - Attributes of a feature
 * @returns {import('lit-html').TemplateResult} The template
 */
function attributesTemplate(attributes) {
    return html`<dl>${attributes.map(({ label, value }) => html`<div><dt>${label}</dt><dd>${valueTemplate(value)}</dd></div>`)}</dl>`;
}

/**
 * A layer covering the place, with its features
 * @param {object} layer - A layer covering the place
 * @returns {import('lit-html').TemplateResult} The template
 */
function layerTemplate(layer) {
    return html`
        <article class="card card-body mb-3">
            <h3 class="h5">${layer.title}</h3>
            ${layer.features.map(attributes => html`
                ${attributesTemplate(attributes.slice(0, MAIN_ATTRIBUTES))}
                ${attributes.length > MAIN_ATTRIBUTES ? html`
                    <details><summary>${texts.more}</summary>${attributesTemplate(attributes.slice(MAIN_ATTRIBUTES))}</details>` : nothing}
            `)}
            ${layer.truncated ? html`<p>${texts.truncated}</p>` : nothing}
            ${layer.abstract ? html`<p class="siteinfo-abstract">${layer.abstract}</p>` : nothing}
            ${layer.link ? html`<p><a href=${layer.link} target="_blank" rel="noopener">${texts.link}</a></p>` : nothing}
        </article>`;
}

/**
 * Show the layers checked
 * @param {number[]} place - The longitude and the latitude
 * @param {Array<object>} layers - The layers given by the server
 */
function showResult(place, layers) {
    const { applies, absent, unchecked } = groupLayers(layers);
    const placeText = texts.place.replace('%s', `${place[1].toFixed(5)}, ${place[0].toFixed(5)}`);
    const list = items => html`<ul>${items.map(layer => html`<li>${layer.title}</li>`)}</ul>`;
    render(html`
        <p class="form-text">${placeText}</p>
        ${layers.length === 0 ? html`<p>${texts.nolayer}</p>` : nothing}
        ${applies.length ? html`<h2 class="h4">${texts.applies}</h2>${applies.map(layerTemplate)}` : nothing}
        ${!applies.length && absent.length ? html`<h2 class="h4">${texts.nothing}</h2>` : nothing}
        ${unchecked.length ? html`
            <div class="alert alert-warning"><h2 class="h4">${texts.unchecked}</h2><p>${texts['unchecked.help']}</p>${list(unchecked)}</div>` : nothing}
        ${absent.length ? html`<details><summary>${texts.absent} (${absent.length})</summary>${list(absent)}</details>` : nothing}
        ${alertUrl ? html`<p><a href=${alertUrl + placeToHash(place)}>${texts.alert}</a></p>` : nothing}
    `, resultElement);
}

/**
 * Check the layers covering a place
 * @param {number[]} place - The longitude and the latitude
 * @returns {Promise<void>}
 */
async function check(place) {
    const request = ++lastRequest;
    render(html`<p>${texts.loading}</p>`, resultElement);
    let message = texts.error;
    try {
        const response = await fetch(url, {
            method: 'POST',
            body: new URLSearchParams({ ...params, lon: String(place[0]), lat: String(place[1]) }),
        });
        if (response.status === 429) {
            message = texts['error.limit'];
        }
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }
        const { layers } = await response.json();
        if (request === lastRequest) {
            showResult(place, layers);
        }
    } catch (error) {
        console.error(error);
        if (request === lastRequest) {
            render(html`<p class="text-danger">${message}</p>`, resultElement);
        }
    }
}

new PlacePicker({
    iframe: document.getElementById('siteinfo-map'),
    form: document.getElementById('siteinfo-form'),
    input: document.getElementById('siteinfo-query'),
    locate: document.getElementById('siteinfo-locate'),
    places: document.getElementById('siteinfo-places'),
    answer: document.querySelector('.siteinfo-answer'),
}, { params, searches, bbox, proj, texts, onChoose: check });
