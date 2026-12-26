/**
 * @module components/GuidedTour.js
 * @name GuidedTour
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { availableSteps, cardPosition, isTourSeen, setTourSeen, TOUR_STEPS } from '../modules/GuidedTour.js';
import { html, render } from 'lit-html';

/** Space around the element shown, in pixels */
const HIGHLIGHT_MARGIN = 4;

/** Smallest part of an element in the window to show it, in pixels */
const MIN_VISIBLE = 10;

/**
 * The visible element of a selector: on a small screen, the closed panels are out of the window
 * @param {string} selector - the selector
 * @returns {?Element} the element, null when it is hidden
 */
function findVisible(selector) {
    const element = document.querySelector(selector);
    if (!element?.checkVisibility({ visibilityProperty: true })) {
        return null;
    }
    const { left, top, right, bottom } = element.getBoundingClientRect();
    return Math.min(right, window.innerWidth) - Math.max(left, 0) >= MIN_VISIBLE
        && Math.min(bottom, window.innerHeight) - Math.max(top, 0) >= MIN_VISIBLE ? element : null;
}

/**
 * Guided tour of the map: offered at the first use, without blocking the map,
 * and started again with the button of the information panel.
 * @class
 * @name GuidedTour
 * @augments HTMLElement
 */
export default class GuidedTour extends HTMLElement {
    constructor() {
        super();
        this._steps = [];
        this._index = 0;
        this._invited = false;
    }

    connectedCallback() {
        this._onStart = () => this.start();
        this._startButton = document.getElementById('guided-tour-start');
        this._startButton?.addEventListener('click', this._onStart);
        this._onResize = () => this._place();
        window.addEventListener('resize', this._onResize);

        // A map in the page of another site or in a story is not offered the tour
        this._invited = window.self === window.top && !isTourSeen(window.localStorage);
        this._render();
    }

    disconnectedCallback() {
        this._startButton?.removeEventListener('click', this._onStart);
        window.removeEventListener('resize', this._onResize);
    }

    /** Start the tour from its first step */
    start() {
        this._steps = availableSteps(TOUR_STEPS, findVisible);
        this._index = 0;
        this._invited = false;
        setTourSeen(window.localStorage);
        this._render();
        const dialog = this.querySelector('dialog');
        if (dialog && !dialog.open) {
            dialog.showModal();
        }
        this._place();
    }

    _dismiss() {
        this._invited = false;
        setTourSeen(window.localStorage);
        this._render();
    }

    _close() {
        this.querySelector('dialog')?.close();
    }

    _ended() {
        this._steps = [];
        this._render();
    }

    _go(index) {
        if (index >= this._steps.length) {
            this._close();
            return;
        }
        this._index = Math.max(0, index);
        this._render();
        this._place();
    }

    /**
     * The element shown by a step now
     * @param {{id: string}} step - the step
     * @returns {Element|undefined} the element, undefined when none is visible any more
     */
    _target(step) {
        return availableSteps(TOUR_STEPS.filter(({ id }) => id === step.id), findVisible)[0]?.target;
    }

    /** Put the card beside the element of the step */
    _place() {
        const step = this._steps[this._index];
        const card = this.querySelector('.guided-tour-card');
        if (!step || !card) {
            return;
        }
        const view = { width: document.documentElement.clientWidth, height: document.documentElement.clientHeight };
        // The panels may have changed since the start of the tour, e.g. for the answer to a click on the map
        const rect = (this._target(step) ?? document.documentElement).getBoundingClientRect();
        // The part of the element in the window
        const target = {
            left: Math.max(0, rect.left - HIGHLIGHT_MARGIN),
            top: Math.max(0, rect.top - HIGHLIGHT_MARGIN),
            right: Math.min(view.width, rect.right + HIGHLIGHT_MARGIN),
            bottom: Math.min(view.height, rect.bottom + HIGHLIGHT_MARGIN),
        };
        const highlight = this.querySelector('.guided-tour-highlight');
        highlight.style.left = target.left + 'px';
        highlight.style.top = target.top + 'px';
        highlight.style.width = Math.max(0, target.right - target.left) + 'px';
        highlight.style.height = Math.max(0, target.bottom - target.top) + 'px';
        const position = cardPosition(target, { width: card.offsetWidth, height: card.offsetHeight }, view);
        card.style.left = position.left + 'px';
        card.style.top = position.top + 'px';
    }

    _stepTemplate() {
        const step = this._steps[this._index];
        const last = this._index === this._steps.length - 1;
        return html`
            <div class="guided-tour-highlight"></div>
            <div class="guided-tour-card">
                <button type="button" class="btn-close guided-tour-close" aria-label="${lizDict['tour.close']}" @click=${() => this._close()}></button>
                <div aria-live="polite">
                    <h3 id="guided-tour-title">${lizDict[`tour.${step.id}.title`]}</h3>
                    <p id="guided-tour-text">${this._target(step)?.id === 'menuToggle' ? lizDict['tour.menu'] + ' ' : ''}${lizDict[`tour.${step.id}.text`]}</p>
                </div>
                <div class="guided-tour-actions">
                    <span>${lizDict['tour.progress'].replace('%n', this._index + 1).replace('%t', this._steps.length)}</span>
                    ${this._index ? html`<button type="button" class="btn btn-sm" @click=${() => this._go(this._index - 1)}>${lizDict['tour.previous']}</button>` : ''}
                    <button type="button" class="btn btn-sm btn-primary guided-tour-next" autofocus
                        @click=${() => this._go(this._index + 1)}>${last ? lizDict['tour.end'] : lizDict['tour.next']}</button>
                </div>
            </div>`;
    }

    _render() {
        render(html`
            ${this._invited ? html`<section class="guided-tour-invitation" aria-label="${lizDict['tour.title']}">
                <h3>${lizDict['tour.title']}</h3>
                <p>${lizDict['tour.invitation']}</p>
                <div class="guided-tour-actions">
                    <button type="button" class="btn btn-sm guided-tour-refuse" @click=${() => this._dismiss()}>${lizDict['tour.refuse']}</button>
                    <button type="button" class="btn btn-sm btn-primary guided-tour-accept" @click=${() => this.start()}>${lizDict['tour.start']}</button>
                </div>
            </section>` : ''}
            ${this._steps.length ? html`<dialog class="guided-tour-dialog" aria-labelledby="guided-tour-title" aria-describedby="guided-tour-text"
                @close=${() => this._ended()}>${this._stepTemplate()}</dialog>` : ''}`, this);
    }
}
