/**
 * @module components/AiFilter.js
 * @name AiFilter
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { mainEventDispatcher, mainLizmap } from '../modules/Globals.js';
import { assistantErrorTemplate } from '../modules/Assistant.js';
import { conditionText } from '../modules/QuestionFilter.js';
import { html, render } from 'lit-html';

/**
 * Filter a layer of the map with a question to the AI assistant, in its dock:
 * the conditions understood are shown, to be checked by the user.
 * @class
 * @name AiFilter
 * @augments HTMLElement
 */
export default class AiFilter extends HTMLElement {
    constructor() {
        super();
        this._layerName = null;
        this._question = '';
        this._loading = false;
        this._error = null;
        /** @type {Map<string, {note: string, filtered: boolean}>} the last answer for each layer */
        this._answers = new Map();
        /** @type {Set<string>} the layers whose filter was replaced by another tool */
        this._replaced = new Set();
    }

    connectedCallback() {
        this._onFilterChange = (evt) => {
            this._replaced.delete(evt.layerName);
            if (evt.replaced) {
                this._replaced.add(evt.layerName);
            }
            this._render();
        };
        this._onReady = () => this._render();
        mainLizmap.state.questionFilters.addListener(this._onFilterChange, 'question.filter.changed');
        // The module is created after the first load of the map
        mainEventDispatcher.addListener(this._onReady, 'lizmap.modules.initialized');
        this._render();
    }

    disconnectedCallback() {
        mainLizmap.state.questionFilters.removeListener(this._onFilterChange, 'question.filter.changed');
        mainEventDispatcher.removeListener(this._onReady, 'lizmap.modules.initialized');
    }

    /** Filter the layer chosen with the question */
    async ask() {
        const layerName = this._layerName;
        const question = this._question.trim();
        if (!question || this._loading) {
            return;
        }
        this._loading = true;
        this._error = null;
        this._answers.delete(layerName);
        this._render();
        try {
            const answer = await mainLizmap.questionFilter.ask(this.getAttribute('url'), layerName, question);
            this._answers.set(layerName, { note: answer.note, filtered: !!answer.filter });
        } catch (error) {
            console.error(error);
            this._error = { reason: error.reason || 'error', message: error.message };
        }
        this._loading = false;
        this._render();
    }

    /**
     * Zoom to the features found
     * @param {string} layerName - the layer name
     */
    async zoom(layerName) {
        let found = false;
        try {
            found = await mainLizmap.questionFilter.zoom(layerName);
        } catch (error) {
            console.error(error);
        }
        if (!found) {
            lizMap.addMessage(lizDict['ai.filter.zoom.none'], 'info', true);
        }
    }

    /**
     * Remove the filter of the question
     * @param {string} layerName - the layer name
     */
    clear(layerName) {
        this._answers.delete(layerName);
        this._error = null;
        mainLizmap.state.questionFilters.clear(layerName);
    }

    _render() {
        const layers = mainLizmap.questionFilter?.filterableLayers ?? [];
        if (!layers.length) {
            render('', this);
            return;
        }
        this._layerName ??= layers[0].name;
        const filters = mainLizmap.state.questionFilters;
        // The layer chosen first, then the other ones still filtered
        const filtered = [this._layerName, ...filters.layerNames.filter(name => name !== this._layerName)];
        const answer = this._answers.get(this._layerName);
        render(html`
        <div class="ai-filter">
            <p class="ai-filter-title">${lizDict['ai.filter.title']}</p>
            <form class="ai-filter-form" @submit=${(e) => { e.preventDefault(); this.ask(); }}>
                <select class="ai-filter-layer form-select form-select-sm" aria-label="${lizDict['ai.filter.layer']}"
                    ?disabled=${this._loading}
                    @change=${(e) => { this._layerName = e.target.value; this._error = null; this._render(); }}>
                    ${layers.map(layer => html`<option value="${layer.name}"
                        ?selected=${layer.name === this._layerName}>${layer.title}</option>`)}
                </select>
                <textarea class="ai-filter-question form-control form-control-sm" rows="2" maxlength="500"
                    aria-label="${lizDict['ai.filter.title']}"
                    placeholder="${lizDict['ai.filter.placeholder']}" .value=${this._question}
                    @input=${(e) => { this._question = e.target.value; }}
                    @keydown=${(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.ask(); } }}
                ></textarea>
                <button type="submit" class="btn btn-sm btn-primary" ?disabled=${this._loading}>
                    ${lizDict['ai.filter.submit']}</button>
            </form>
            <p class="ai-filter-notice">${lizDict['ai.filter.notice']}</p>
            <div aria-live="polite">
                ${this._loading ? html`<p class="catalog-loading">${lizDict['ai.filter.asking']}</p>` : ''}
                ${this._error ? html`<div class="ai-filter-error">${assistantErrorTemplate(this._error, lizDict)}</div>` : ''}
                ${this._replaced.has(this._layerName)
                    ? html`<p class="ai-filter-replaced">${lizDict['ai.filter.replaced']}</p>` : ''}
                ${answer && !answer.filtered ? html`<p class="ai-filter-none">${lizDict['ai.filter.nofilter']}</p>` : ''}
                ${answer?.note ? html`<p class="ai-filter-note">${lizDict['ai.filter.note']} ${answer.note}</p>` : ''}
                ${filtered.filter(name => filters.get(name)).map(name =>
                    this._filterTemplate(name, layers.find(layer => layer.name === name)?.title ?? name, filters.get(name)))}
            </div>
        </div>`, this);
    }

    /**
     * The filter of a layer in plain language
     * @param {string} layerName - the layer name
     * @param {string} title - the title of the layer
     * @param {import('../modules/state/QuestionFilters.js').QuestionFilter} filter - the filter
     * @returns {import('lit-html').TemplateResult} the template
     */
    _filterTemplate(layerName, title, filter) {
        const locale = document.documentElement.lang?.replace('_', '-') || undefined;
        const { count, conditions, match } = filter;
        const countKey = count === 0 ? 'none' : count === 1 ? 'one' : 'many';
        const heading = conditions.length > 1 ? match : 'understood';
        return html`
        <div class="ai-filter-result">
            <p><strong>${title}</strong> — ${filter.question}</p>
            <p>${lizDict['ai.filter.' + heading]}</p>
            <ul>${conditions.map(condition => html`<li>${conditionText(condition, lizDict, locale)}</li>`)}</ul>
            <p class="ai-filter-count">${lizDict['ai.filter.count.' + countKey].replace('%s', count.toLocaleString(locale))}</p>
            ${mainLizmap.questionFilter.hasOtherFilter(layerName) ? html`<p>${lizDict['ai.filter.other']}</p>` : ''}
            <p class="ai-filter-check">${lizDict['ai.filter.check']}</p>
            <div class="ai-filter-buttons">
                ${count && lizMap.config.layers[layerName].geometryType !== 'none'
                    ? html`<button type="button" class="btn btn-sm ai-filter-zoom" @click=${() => this.zoom(layerName)}>
                        <i class="icon-zoom-in"></i> ${lizDict['ai.filter.zoom']}</button>` : ''}
                <button type="button" class="btn btn-sm ai-filter-clear" @click=${() => this.clear(layerName)}>
                    <i class="icon-remove"></i> ${lizDict['ai.filter.clear']}</button>
            </div>
        </div>`;
    }
}
