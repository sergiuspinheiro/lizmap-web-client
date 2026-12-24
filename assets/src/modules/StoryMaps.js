/**
 * @module modules/StoryMaps.js
 * @name StoryMaps
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { applyLayers, parseView, writeView } from './Story.js';

/** Time given to a map to start, in milliseconds */
const START_TIMEOUT = 30000;

/** Duration of the move from a view to another, in milliseconds */
const MOVE_DURATION = 1100;

/** Part of the width and of the height of a view which can be cut on each side */
const MARGIN = 0.05;

/** Number of maps kept open: a story going back and forth does not load them again */
const MAX_MAPS = 3;

/** The parts of Lizmap which are not needed to read a story */
const READER_STYLE = `
#headermenu, #mapmenu, #menuToggle, #docks-wrapper, #mini-dock, #overview-box { display: none !important; }
@media (max-width: 800px) { #navbar { display: none !important; } }`;

/**
 * The Lizmap maps of a story, each one in its own frame, shown one at a time.
 * The maps are on the same server as the story: their state is read and changed directly.
 * @class
 */
export default class StoryMaps {

    /**
     * Create the maps of a story
     * @param {HTMLElement} container - the element receiving the frames
     * @param {object} options - the options
     * @param {string} options.title - the title of the frames
     * @param {boolean} [options.reader] - hide the tools of Lizmap
     * @param {(mainLizmap: object) => void} [options.onSymbology] - called with mainLizmap when the symbols of a layer are loaded
     */
    constructor(container, options) {
        this._container = container;
        this._options = options;
        /** @type {Map<string, {frame: HTMLIFrameElement, ready: Promise<object>, isReady: boolean}>} */
        this._maps = new Map();
        this._request = 0;
        this._current = null;
    }

    /**
     * The map shown (mainLizmap of its frame), null while it is loading or when there is none
     * @type {?object}
     */
    get current() {
        return this._current;
    }

    /**
     * Is a map the one shown, and ready
     * @param {string} url - the URL of the map
     * @returns {boolean} true when it is
     */
    isShown(url) {
        return this._current !== null && this._maps.get(url)?.frame.classList.contains('story-frame-shown') === true;
    }

    /**
     * Is a map open, and ready to change its view
     * @param {string} url - the URL of the map
     * @returns {boolean} true when it is ready
     */
    isOpen(url) {
        return this._maps.get(url)?.isReady ?? false;
    }

    /** Hide the maps */
    hide() {
        this._request++;
        this._current = null;
        this._show(null);
    }

    /**
     * Show a map, with a view
     * @param {string} url - the URL of the map
     * @param {string} view - the view, empty to keep the one of the map
     * @returns {Promise<?object>} mainLizmap of the frame, null when another map was asked meanwhile
     * @throws {Error} when the map does not start
     */
    async show(url, view) {
        const request = ++this._request;
        this._current = null;
        const map = this._maps.get(url) ?? this._open(url, view);
        // The last one is the most recently used
        this._maps.delete(url);
        this._maps.set(url, map);
        for (const [oldUrl, old] of [...this._maps].slice(0, -MAX_MAPS)) {
            old.frame.remove();
            this._maps.delete(oldUrl);
        }
        this._show(map.frame);

        let mainLizmap;
        try {
            mainLizmap = await map.ready;
        } catch (error) {
            // Try again the next time
            map.frame.remove();
            this._maps.delete(url);
            if (request !== this._request) {
                return null;
            }
            throw error;
        }
        if (request !== this._request) {
            return null;
        }
        this._current = mainLizmap;
        this._apply(mainLizmap, view, map.isReady);
        map.isReady = true;
        return mainLizmap;
    }

    /**
     * The view of the map shown
     * @returns {?string} the view, null when no map is ready
     */
    currentView() {
        if (!this._current) {
            return null;
        }
        const projection = this._current.map.getView().getProjection();
        return writeView(
            this._current.transformExtent(this._current.extent, projection, 'EPSG:4326'),
            this._current.state
        );
    }

    _show(frame) {
        for (const map of this._maps.values()) {
            // Not display: none, a hidden map would lose its size and its view
            map.frame.classList.toggle('story-frame-shown', map.frame === frame);
            map.frame.inert = map.frame !== frame;
        }
    }

    _apply(mainLizmap, view, animate) {
        const parsed = view ? parseView(view) : null;
        if (!parsed) {
            return;
        }
        applyLayers(parsed, mainLizmap.state);
        const olView = mainLizmap.map.getView();
        olView.cancelAnimations();
        const extent = mainLizmap.transformExtent(parsed.extent, 'EPSG:4326', olView.getProjection());
        // The conversion makes the extent larger: without this margin, the view
        // could go to the scale below
        const margins = [(extent[2] - extent[0]) * MARGIN, (extent[3] - extent[1]) * MARGIN];
        extent[0] += margins[0];
        extent[1] += margins[1];
        extent[2] -= margins[0];
        extent[3] -= margins[1];
        olView.fit(extent, {
            duration: animate && !matchMedia('(prefers-reduced-motion: reduce)').matches ? MOVE_DURATION : 0,
        });
    }

    _open(url, view) {
        const frame = document.createElement('iframe');
        frame.title = this._options.title;
        // As a permalink, to start with the right layers
        frame.src = view ? `${url}#${view}` : url;
        this._container.append(frame);
        return { frame, ready: this._start(frame), isReady: false };
    }

    /**
     * Wait for Lizmap, which starts after the load of its page
     * @param {HTMLIFrameElement} frame - the frame of the map
     * @returns {Promise<object>} mainLizmap of the frame
     */
    async _start(frame) {
        const end = Date.now() + START_TIMEOUT;
        while (Date.now() < end) {
            await new Promise(resolve => setTimeout(resolve, 200));
            const mainLizmap = frame.contentWindow?.lizMap?.mainLizmap;
            if (mainLizmap?.map && mainLizmap.state.map.isReady) {
                if (this._options.reader) {
                    const style = frame.contentDocument.createElement('style');
                    style.textContent = READER_STYLE;
                    frame.contentDocument.head.append(style);
                }
                // The size of the map changes with its tools
                mainLizmap.map.updateSize();
                if (this._options.onSymbology) {
                    mainLizmap.state.layerTree.addListener(
                        () => this._options.onSymbology(mainLizmap),
                        ['layer.symbology.changed']
                    );
                }
                return mainLizmap;
            }
        }
        throw new Error('The map did not start');
    }
}
