/**
 * Editor of a story map
 * @module story-editor.js
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, nothing, render } from 'lit-html';
import { live } from 'lit-html/directives/live.js';
import { repeat } from 'lit-html/directives/repeat.js';
import { format, moveItem } from './modules/Story.js';
import StoryMaps from './modules/StoryMaps.js';

const data = JSON.parse(document.getElementById('lizmap-vars').textContent).lizmapStory;
const { id, urls, texts, maps } = data;

/** Largest side of the images sent, in pixels */
const IMAGE_SIZE = 1600;

/** Largest size of the images sent, in bytes, as in lizmap~story:addImage */
const IMAGE_BYTES = 2097152;

/** The errors of the server which can be explained */
const ERRORS = { 400: 'error.content', 401: 'error.session', 403: 'error.right', 409: 'error.conflict' };

let nextKey = 0;
// A key for each step, to keep its fields when the steps are moved
const withKey = step => ({ ...step, key: nextKey++ });
const emptyStep = map => withKey({
    title: '', text: '', note: '', source: '', link: { label: '', url: '' }, image: null, map,
});

const story = {
    title: data.title,
    published: data.published,
    summary: data.content.summary,
    credits: data.content.credits,
    steps: data.content.steps.map(withKey),
};
let version = data.version;
let current = 0;
let status = '';
let isError = false;
let isDirty = false;
let isSaving = false;
let mapStatus = '';

const editor = document.getElementById('story-editor');
const mapBar = document.getElementById('story-map-bar');
const storyMaps = new StoryMaps(document.getElementById('story-frames'), { title: texts.map });

const mapKey = map => `${map.repository}/${map.project}`;
const isKnown = map => maps.some(known => mapKey(known) === mapKey(map));
// Several projects can have the same title
const mapTitle = map => maps.filter(other => other.title === map.title).length > 1 ? `${map.title} (${map.project})` : map.title;
const mapUrl = map => `${urls.map}?${new URLSearchParams({ repository: map.repository, project: map.project })}`;
const imageUrl = image => `${urls.image}?${new URLSearchParams({ image })}`;

const post = (url, params) => fetch(url, { method: 'POST', body: new URLSearchParams({ id, ...params }) });

const refresh = () => {
    render(editorTemplate(), editor);
    render(mapBarTemplate(), mapBar);
};

/** Tell that something has to be saved */
const changed = () => {
    isDirty = true;
    isError = false;
    status = texts.unsaved;
    refresh();
};

/**
 * Show the map and the view of the current step
 * @returns {Promise<void>}
 */
const showMap = async () => {
    const map = story.steps[current]?.map;
    if (!map || !isKnown(map)) {
        storyMaps.hide();
        mapStatus = map ? texts['map.unknown'] : texts[current > 0 ? 'map.previous' : 'map.empty'];
        refresh();
        return;
    }
    mapStatus = storyMaps.isOpen(mapUrl(map)) ? texts['map.nocapture'] : texts['map.loading'];
    refresh();
    try {
        if (await storyMaps.show(mapUrl(map), map.view)) {
            mapStatus = texts['map.nocapture'];
            refresh();
        }
    } catch {
        mapStatus = texts['map.error'];
        refresh();
    }
};

const open = index => {
    current = index;
    showMap();
};

const captureView = () => {
    story.steps[current].map.view = storyMaps.currentView();
    changed();
    mapStatus = format(texts['map.captured'], current + 1);
    refresh();
};

const chooseMap = (step, value) => {
    const map = maps.find(known => mapKey(known) === value);
    // The view of another project has other layers
    step.map = map ? { repository: map.repository, project: map.project, view: '', legend: step.map?.legend ?? true } : null;
    changed();
    showMap();
};

const addStep = () => {
    // The next step often starts from the view of the last one
    const last = story.steps[story.steps.length - 1]?.map;
    story.steps.push(emptyStep(last && isKnown(last) ? { ...last } : null));
    changed();
    open(story.steps.length - 1);
    editor.querySelector('.story-step-form input')?.focus();
};

const moveStep = to => {
    story.steps = moveItem(story.steps, current, to);
    current = to;
    changed();
};

const deleteStep = () => {
    if (!confirm(texts['step.delete.confirm'])) return;
    story.steps.splice(current, 1);
    changed();
    open(Math.min(current, story.steps.length - 1));
};

/**
 * Reduce an image. Drawing it again also removes its metadata, as the place of a photo.
 * @param {File} file - the image chosen
 * @returns {Promise<string>} the image, in base64
 */
const reduceImage = async file => {
    const bitmap = await createImageBitmap(file);
    const ratio = Math.min(1, IMAGE_SIZE / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * ratio));
    canvas.height = Math.max(1, Math.round(bitmap.height * ratio));
    const context = canvas.getContext('2d');
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    const toBlob = type => new Promise(resolve => canvas.toBlob(resolve, type, 0.85));
    let blob = file.type === 'image/jpeg' ? null : await toBlob('image/png');
    if (!blob || blob.size > IMAGE_BYTES) {
        // JPEG has no transparency
        context.globalCompositeOperation = 'destination-over';
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        blob = await toBlob('image/jpeg');
    }
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.addEventListener('load', () => resolve(reader.result.split(',')[1]));
        reader.addEventListener('error', reject);
        reader.readAsDataURL(blob);
    });
};

const addImage = async (step, input) => {
    const file = input.files[0];
    input.value = '';
    if (!file) return;
    try {
        const response = await post(urls.addImage, { image: await reduceImage(file) });
        if (!response.ok) throw new Error(response.statusText);
        step.image = { id: (await response.json()).id, alt: '' };
        changed();
    } catch {
        isError = true;
        status = texts['image.error'];
        refresh();
    }
};

const save = async event => {
    event?.preventDefault();
    if (isSaving) return;
    isSaving = true;
    isDirty = false;
    isError = false;
    status = texts.saving;
    refresh();
    try {
        const { summary, credits } = story;
        // eslint-disable-next-line no-unused-vars
        const steps = story.steps.map(({ key, ...step }) => step);
        const response = await post(urls.save, {
            version,
            title: story.title,
            published: story.published ? 1 : 0,
            content: JSON.stringify({ summary, credits, steps }),
        });
        if (!response.ok) throw response;
        version = (await response.json()).version;
        // Something may have been written meanwhile
        status = isDirty ? texts.unsaved : texts.saved;
    } catch (error) {
        isDirty = true;
        isError = true;
        status = texts[ERRORS[error.status] ?? 'error'];
    }
    isSaving = false;
    refresh();
};

const deleteStory = async () => {
    if (!confirm(texts['delete.confirm'])) return;
    const response = await post(urls.delete, {}).catch(() => null);
    if (response?.ok) {
        isDirty = false;
        location.href = urls.list;
        return;
    }
    isError = true;
    status = texts.error;
    refresh();
};

/**
 * A text field of the story or of a step
 * @param {string} label - the label
 * @param {object} object - the object with the value
 * @param {string} name - the name of its property
 * @param {object} [options] - the options
 * @param {number} [options.rows] - the number of lines, for a text area
 * @param {number} [options.max] - the maximum length
 * @param {string} [options.type] - the type of the input
 * @param {string} [options.help] - the help
 * @param {boolean} [options.required] - is a value required
 * @returns {object} the template
 */
const field = (label, object, name, { rows = 0, max = 500, type = 'text', help = '', required = false } = {}) => {
    const input = event => {
        object[name] = event.target.value;
        changed();
    };
    return html`<label class="story-field"><span>${label}</span>
        ${rows
            ? html`<textarea class="form-control" rows=${rows} maxlength=${max} .value=${live(object[name])} @input=${input}></textarea>`
            : html`<input class="form-control" type=${type} maxlength=${max} ?required=${required} .value=${live(object[name])} @input=${input}>`}
        ${help ? html`<small class="form-text">${help}</small>` : ''}
    </label>`;
};

const imageTemplate = step => html`<fieldset>
    <legend>${texts.image}</legend>
    ${step.image ? html`
        <img src=${imageUrl(step.image.id)} alt="">
        ${field(texts['image.alt'], step.image, 'alt', { help: texts['image.alt.help'] })}
        <button type="button" class="btn" @click=${() => { step.image = null; changed(); }}>${texts['image.remove']}</button>
    ` : html`<label class="story-field"><span>${texts['image.add']}</span>
        <input class="form-control" type="file" accept="image/jpeg,image/png,image/webp" @change=${event => addImage(step, event.target)}>
    </label>`}
</fieldset>`;

const mapTemplate = step => {
    const groups = [...new Set(maps.map(map => map.group))];
    const value = step.map ? mapKey(step.map) : '';
    return html`<fieldset>
        <legend>${texts.map}</legend>
        <label class="story-field"><span>${texts['map.choose']}</span>
            <select class="form-select" @change=${event => chooseMap(step, event.target.value)}>
                <option value="" ?selected=${!value}>${texts[current > 0 ? 'map.none' : 'map.empty']}</option>
                ${step.map && !isKnown(step.map) ? html`<option value=${value} selected disabled>${texts['map.unknown']}</option>` : ''}
                ${groups.map(group => html`<optgroup label=${group}>
                    ${maps.filter(map => map.group === group).map(map => html`
                        <option value=${mapKey(map)} ?selected=${mapKey(map) === value}>${mapTitle(map)}</option>`)}
                </optgroup>`)}
            </select>
        </label>
        ${step.map ? html`<label class="form-check story-check">
            <input class="form-check-input" type="checkbox" .checked=${live(step.map.legend)}
                @change=${event => { step.map.legend = event.target.checked; changed(); }}>
            ${texts['map.legend']}</label>` : ''}
    </fieldset>`;
};

const stepTemplate = (step, index) => html`<li class=${index === current ? 'story-step-open' : ''}>
    <button type="button" class="btn story-step-title" aria-expanded=${index === current} @click=${() => open(index)}>
        <span>${format(texts.step, index + 1)}</span> ${step.title || texts['step.untitled']}
    </button>
    ${index === current ? html`<div class="story-step-form">
        ${field(texts['step.title'], step, 'title', { max: 200, help: texts['step.title.help'] })}
        ${field(texts['step.text'], step, 'text', { rows: 7, max: 6000, help: texts['step.text.help'] })}
        ${mapTemplate(step)}
        ${imageTemplate(step)}
        ${field(texts['step.note'], step, 'note', { rows: 2, max: 1000, help: texts['step.note.help'] })}
        ${field(texts['step.source'], step, 'source', { help: texts['step.source.help'] })}
        <div class="story-row">
            ${field(texts['step.link.label'], step.link, 'label', { max: 200, help: texts['step.link.help'] })}
            ${field(texts['step.link.url'], step.link, 'url', { max: 2000, type: 'url' })}
        </div>
        <div class="story-row">
            <button type="button" class="btn" ?disabled=${index === 0} @click=${() => moveStep(index - 1)}>${texts['step.up']}</button>
            <button type="button" class="btn" ?disabled=${index === story.steps.length - 1} @click=${() => moveStep(index + 1)}>${texts['step.down']}</button>
            <button type="button" class="btn btn-danger" @click=${deleteStep}>${texts['step.delete']}</button>
        </div>
    </div>` : nothing}
</li>`;

const editorTemplate = () => html`<form @submit=${save}>
    <div class="story-save">
        <button type="submit" class="btn btn-primary" ?disabled=${isSaving}>${texts.save}</button>
        <a href=${urls.view} target="_blank">${texts.preview}</a>
        <span role="status" class=${isError ? 'text-danger' : ''}>${status}</span>
    </div>
    ${field(texts['title.label'], story, 'title', { max: 200, required: true })}
    ${field(texts.summary, story, 'summary', { rows: 2, max: 1000, help: texts['summary.help'] })}
    <label class="form-check story-check">
        <input class="form-check-input" type="checkbox" .checked=${live(story.published)}
            @change=${event => { story.published = event.target.checked; changed(); }}>
        <span>${texts.published}<small class="form-text">${texts['published.help']}</small></span>
    </label>
    <h2 class="h4">${texts.steps}</h2>
    <ol class="story-steps">${repeat(story.steps, step => step.key, stepTemplate)}</ol>
    <button type="button" class="btn" @click=${addStep}>${texts['step.add']}</button>
    ${field(texts.credits, story, 'credits', { rows: 3, max: 1000, help: texts['credits.help'] })}
    <button type="button" class="btn btn-danger" @click=${deleteStory}>${texts.delete}</button>
</form>`;

const mapBarTemplate = () => html`
    ${story.steps[current]?.map && storyMaps.isShown(mapUrl(story.steps[current].map)) ? html`
        <button type="button" class="btn btn-primary" @click=${captureView}>${format(texts['map.capture'], current + 1)}</button>
        ${story.steps[current].map.view ? html`<button type="button" class="btn" @click=${showMap}>${texts['map.show']}</button>` : ''}
    ` : ''}
    <p role="status">${mapStatus}</p>`;

addEventListener('beforeunload', event => {
    if (isDirty) event.preventDefault();
});
showMap();
