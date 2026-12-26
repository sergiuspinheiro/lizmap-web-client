/**
 * Script of the page of the alerts by email: choose a zone and subscribe
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import PlacePicker from './modules/PlacePicker.js';

const { url, params, searches, bbox, proj, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).lizmapAlert;
const form = document.getElementById('alert-form');
const place = document.getElementById('alert-place');
const status = document.getElementById('alert-status');
const button = form.querySelector('button[type=submit]');

const showStatus = (text, isError) => {
    status.textContent = text;
    status.classList.toggle('siteinfo-error', isError);
};

const picker = new PlacePicker({
    iframe: document.getElementById('siteinfo-map'),
    form: document.getElementById('siteinfo-form'),
    input: document.getElementById('siteinfo-query'),
    locate: document.getElementById('siteinfo-locate'),
    places: document.getElementById('siteinfo-places'),
    answer: document.querySelector('.siteinfo-answer'),
}, {
    params, searches, bbox, proj, texts,
    onChoose: ([lon, lat]) => {
        place.textContent = texts.place.replace('%s', `${lat.toFixed(5)}, ${lon.toFixed(5)}`);
        showStatus('', false);
    },
});

picker.radius = Number(form.elements.radius.value);
form.elements.radius.addEventListener('change', () => {
    picker.radius = Number(form.elements.radius.value);
});

form.addEventListener('submit', async event => {
    event.preventDefault();
    const sources = [...form.querySelectorAll('input[name=source]:checked')].map(input => input.value);
    if (!picker.place || !sources.length) {
        showStatus(texts[picker.place ? 'nosource' : 'noplace'], true);
        return;
    }
    button.disabled = true;
    showStatus(texts.sending, false);
    try {
        const response = await fetch(url, {
            method: 'POST',
            body: new URLSearchParams({
                email: form.elements.email.value,
                lon: picker.place[0],
                lat: picker.place[1],
                radius: form.elements.radius.value,
                sources: sources.join(','),
                consent: form.elements.consent.checked ? '1' : '0',
            }),
        });
        if (response.ok) {
            form.querySelector('fieldset').hidden = true;
            showStatus(texts.sent, false);
            return;
        }
        showStatus(texts[{ 400: 'invalid', 429: 'limit' }[response.status] ?? 'error'], true);
    } catch {
        showStatus(texts.error, true);
    }
    button.disabled = false;
});
