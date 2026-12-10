/**
 * @module modules/LazyElements.js
 * @name LazyElements
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * A custom element whose code is read only when its dock is opened
 * @typedef {object} LazyElement
 * @property {string}   tag  - the custom element name, like lizmap-layercompare
 * @property {string}   dock - the id of its dock, like layercompare
 * @property {function(): Promise<{default: CustomElementConstructor}>} load - returns a promise of the module of the element
 */

/**
 * The events of the docks
 * @type {string[]}
 */
const DOCK_EVENTS = ['dockopened', 'minidockopened', 'rightdockopened', 'bottomdockopened'];

/**
 * Define the element, then give it the event of the opening of its dock:
 * the element was not there yet to listen to it.
 * @param {LazyElement} element - the element
 * @param {object} event - the event of the opening of the dock
 * @returns {Promise<void>}
 */
async function defineElement(element, event) {
    if (!window.customElements.get(element.tag)) {
        const module = await element.load();
        if (!window.customElements.get(element.tag)) {
            window.customElements.define(element.tag, module.default);
        }
    }
    for (const node of document.querySelectorAll(element.tag)) {
        // The listener of the docks, set by connectedCallback
        node._dockHandler?.(event);
    }
}

/**
 * Read the code of the elements only when their dock is opened, to start
 * the map with less JavaScript. An element that is not in the page is never read.
 * @param {LazyElement[]} elements - the elements
 * @param {object} events - the OpenLayers 2 events of lizMap
 */
export function defineOnDockOpened(elements, events) {
    for (const element of elements) {
        if (!document.querySelector(element.tag)) {
            continue;
        }
        // The dock may already be open, e.g. at the start of the map
        const active = document.querySelector(`#mapmenu li.active > a[data-dockid="${element.dock}"]`);
        if (active) {
            const type = Array.from(active.parentElement.classList)
                .find(name => name.startsWith('nav-'))?.substring(4).replace('right-dock', 'rightdock');
            defineElement(element, { id: element.dock, type: (type || 'dock') + 'opened' })
                .catch(error => console.error(error));
            continue;
        }
        const listeners = {};
        const handler = (event) => {
            if (event.id !== element.dock) {
                return;
            }
            events.un(listeners);
            defineElement(element, event).catch(error => console.error(error));
        };
        for (const type of DOCK_EVENTS) {
            listeners[type] = handler;
        }
        events.on(listeners);
    }
}
