/**
 * Script of the page of a participation: send a contribution about a place and
 * read the ones published
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, render, nothing } from 'lit-html';
import ContributionsLayer from './modules/ContributionsLayer.js';
import PlacePicker from './modules/PlacePicker.js';

/** Number of contributions added to the list at once */
const PAGE = 30;

const { id, contributeUrl, publishedUrl, params, searches, bbox, proj, texts } = JSON.parse(
    document.getElementById('lizmap-vars').textContent
).lizmapParticipation;
const byId = name => document.getElementById(name);
/** There is no form when the participation is closed */
const form = byId('participation-form');
const status = byId('participation-status');
const listElement = byId('participation-list');

/** The text not sent yet, kept until the tab is closed: the computer may be shared */
const draftKey = 'lizmap-participation-' + id;
const count = byId('participation-count');

/**
 * Show how many characters are left
 */
function showCount() {
    const { maxLength, value } = form.elements.text;
    count.textContent = texts.left.replace('%s', maxLength - value.length);
}

/**
 * Keep what is typed, so that a reload or the back button does not lose it
 */
function saveDraft() {
    try {
        sessionStorage.setItem(draftKey, JSON.stringify({
            text: form.elements.text.value,
            category: form.elements.category?.value ?? '',
        }));
    } catch (error) {
        console.warn(error);
    }
}

/**
 * Put back what was typed before
 */
function restoreDraft() {
    try {
        const draft = JSON.parse(sessionStorage.getItem(draftKey) ?? 'null');
        if (draft) {
            form.elements.text.value = draft.text;
            if (form.elements.category) {
                form.elements.category.value = draft.category;
            }
        }
    } catch (error) {
        console.warn(error);
    }
}

/**
 * Copy the address to follow the contribution
 * @param {Event} event - The click
 */
async function copyAddress(event) {
    const button = event.currentTarget;
    const input = byId('participation-address');
    input.select();
    try {
        await navigator.clipboard.writeText(input.value);
    } catch {
        // Without HTTPS the address stays selected, ready to be copied
        return;
    }
    button.textContent = texts.copied;
}

/** The contributions published, the last one first */
let contributions = [];
let shown = PAGE;
let selected = null;
/** @type {?ContributionsLayer} */
let layer = null;

/**
 * Show the contributions published
 */
function showList() {
    const visible = contributions.slice(0, shown);
    render(html`
        <h2 class="h4">${texts.published} (${contributions.length})</h2>
        ${contributions.length === 0 ? html`<p>${texts.none}</p>` : nothing}
        ${visible.map(item => html`
            <article id=${'contribution-' + item.id} class=${'card card-body mb-3' + (item.id === selected ? ' participation-selected' : '')}>
                <p class="form-text">${item.date}${item.category ? ' · ' + item.category : nothing}</p>
                <p class="participation-text">${item.text}</p>
                ${item.edited ? html`<p class="form-text">${texts.edited}</p>` : nothing}
                ${item.answer ? html`<div class="participation-answer"><p><strong>${texts.answer}</strong></p><p class="participation-text">${item.answer}</p></div>` : nothing}
                <button type="button" class="btn" @click=${() => select(item.id, true)}>${texts.show}</button>
            </article>`)}
        ${contributions.length > shown ? html`
            <button type="button" class="btn" @click=${() => { shown += PAGE; showList(); }}>${texts.more}</button>` : nothing}
    `, listElement);
}

/**
 * Show a contribution in the list and on the map
 * @param {number} contribution - The identifier of the contribution
 * @param {boolean} isFromList - It was chosen in the list, otherwise on the map
 */
function select(contribution, isFromList) {
    selected = contribution;
    shown = Math.max(shown, contributions.findIndex(item => item.id === contribution) + 1);
    showList();
    layer?.select(contribution, isFromList);
    byId(isFromList ? 'siteinfo-map' : 'contribution-' + contribution).scrollIntoView({ block: 'nearest' });
}

/**
 * Show a message under the form
 * @param {string|import('lit-html').TemplateResult} content - The message
 * @param {boolean} isError - It is an error
 */
function showStatus(content, isError = false) {
    render(html`<p class=${isError ? 'text-danger' : ''}>${content}</p>`, status);
}

const published = fetch(publishedUrl).then(response => {
    if (!response.ok) {
        throw new Error('HTTP ' + response.status);
    }
    return response.json();
});
published.then(collection => {
    contributions = collection.features.map(feature => feature.properties);
    showList();
}).catch(error => {
    console.error(error);
    render(html`<p class="text-danger">${texts['list.error']}</p>`, listElement);
});

const picker = new PlacePicker({
    iframe: byId('siteinfo-map'),
    form: byId('siteinfo-form'),
    input: byId('siteinfo-query'),
    locate: byId('siteinfo-locate'),
    places: byId('siteinfo-places'),
    answer: document.querySelector('.siteinfo-answer'),
}, {
    params, searches, bbox, proj, texts,
    onChoose: ([lon, lat]) => {
        byId('participation-place').textContent = texts.place.replace('%s', `${lat.toFixed(5)}, ${lon.toFixed(5)}`);
        render(nothing, status);
    },
    onMap: async (map, ol) => {
        const collection = await published.catch(() => null);
        if (collection) {
            layer = new ContributionsLayer(map, ol, collection);
        }
    },
    onClick: pixel => {
        const contribution = layer?.at(pixel);
        if (contribution === undefined) {
            return false;
        }
        select(contribution, false);
        return true;
    },
});

if (form) {
    restoreDraft();
    showCount();
    form.addEventListener('input', () => {
        showCount();
        saveDraft();
    });
}

form?.addEventListener('submit', async event => {
    event.preventDefault();
    if (!picker.place) {
        showStatus(texts.noplace, true);
        return;
    }
    const button = form.querySelector('button[type=submit]');
    button.disabled = true;
    showStatus(texts.sending);
    let message = texts.error;
    try {
        const response = await fetch(contributeUrl, {
            method: 'POST',
            body: new URLSearchParams({
                id,
                lon: picker.place[0],
                lat: picker.place[1],
                category: form.elements.category?.value ?? '',
                text: form.elements.text.value,
                read: form.elements.read.checked ? '1' : '0',
            }),
        });
        if (response.ok) {
            const { url } = await response.json();
            form.hidden = true;
            try {
                sessionStorage.removeItem(draftKey);
            } catch (error) {
                console.warn(error);
            }
            render(html`
                <p class="alert alert-success">${texts.sent}</p>
                <label class="form-label" for="participation-address">${texts['follow.link']}</label>
                <div class="siteinfo-field">
                    <input id="participation-address" class="form-control" readonly .value=${url}>
                    <button type="button" class="btn" @click=${copyAddress}>${texts.copy}</button>
                </div>
                <p class="form-text">${texts['follow.keep']} <a href=${url} target="_blank">${texts.follow}</a></p>`, status);
            return;
        }
        message = { 400: texts.invalid, 429: texts.limit }[response.status] ?? message;
    } catch (error) {
        console.error(error);
    }
    showStatus(message, true);
    button.disabled = false;
});
