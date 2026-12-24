/**
 * @module components/DatavizSummary.js
 * @name DatavizSummary
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, render } from 'lit-html';
import { mainLizmap } from '../modules/Globals.js';

/** Time without move of the map before the features are counted, in milliseconds */
const COUNT_DELAY = 400;

/**
 * Counters of the features of the layers with charts, and the filters set with
 * a click on these charts.
 * @class
 * @name DatavizSummary
 * @augments HTMLElement
 */
export default class DatavizSummary extends HTMLElement {
    constructor() {
        super();
        /** The number of features by layer name, null if they can not be counted */
        this._counts = {};
        this._requestId = 0;
        this._outdated = true;
        this._visible = false;
        this._timeout = null;
    }

    connectedCallback() {
        this._onChange = () => this._update();
        this._onFilterChange = () => {
            this._render();
            this._update();
        };
        mainLizmap.state.map.addListener(this._onChange, 'map.state.changed');
        mainLizmap.state.chartFilters.addListener(this._onFilterChange, 'chart.filters.changed');
        mainLizmap.state.layersAndGroupsCollection.addListener(this._onChange, 'layer.filter.changed');
        this._onVisibilityChange = () => this._render();
        mainLizmap.state.layersAndGroupsCollection.addListener(this._onVisibilityChange, 'layer.visibility.changed');
        this._lizmapEvents = {
            lizmapeditionfeaturecreated: this._onChange,
            lizmapeditionfeaturemodified: this._onChange,
            lizmapeditionfeaturedeleted: this._onChange,
        };
        mainLizmap.lizmap3.events.on(this._lizmapEvents);

        // Do not count the features while the dock is closed
        this._observer = new IntersectionObserver(entries => {
            this._visible = entries[entries.length - 1].isIntersecting;
            if (this._visible && this._outdated) {
                this._count();
            }
        });
        this._render();
        this._observer.observe(this);
    }

    disconnectedCallback() {
        clearTimeout(this._timeout);
        this._observer.disconnect();
        mainLizmap.state.map.removeListener(this._onChange, 'map.state.changed');
        mainLizmap.state.chartFilters.removeListener(this._onFilterChange, 'chart.filters.changed');
        mainLizmap.state.layersAndGroupsCollection.removeListener(this._onChange, 'layer.filter.changed');
        mainLizmap.state.layersAndGroupsCollection.removeListener(this._onVisibilityChange, 'layer.visibility.changed');
        mainLizmap.lizmap3.events.un(this._lizmapEvents);
    }

    /**
     * Count the features again once the map does not move, if the element is visible
     * @private
     */
    _update() {
        this._outdated = true;
        clearTimeout(this._timeout);
        this._timeout = setTimeout(() => {
            if (this._visible) {
                this._count();
            }
        }, COUNT_DELAY);
    }

    /**
     * Count the features of the layers
     * @private
     */
    async _count() {
        this._outdated = false;
        const requestId = ++this._requestId;
        await Promise.all(mainLizmap.datavizFilter.layerNames.map(async (layerName) => {
            let count = null;
            try {
                count = await mainLizmap.datavizFilter.countFeatures(layerName);
            } catch (error) {
                console.error(error);
            }
            // The map moved or the filter changed since the request
            if (requestId === this._requestId) {
                this._counts[layerName] = count;
                this._render();
            }
        }));
    }

    /**
     * Display the counters and the filters
     * @private
     */
    _render() {
        const datavizFilter = mainLizmap.datavizFilter;
        const layerNames = datavizFilter.layerNames;
        render(html`
            ${layerNames.some(name => datavizFilter.isFilterable(name))
        ? html`<p class="dataviz-summary-help">${lizDict['dataviz.filter.help']}</p>` : ''}
            <ul>
                ${layerNames.map(name => this._layerTemplate(name))}
            </ul>
        `, this);
    }

    /**
     * Template of a layer
     * @param {string} layerName - the layer name
     * @returns {import('lit-html').TemplateResult} the counter and the filters of a layer
     * @private
     */
    _layerTemplate(layerName) {
        const count = this._counts[layerName];
        const filters = mainLizmap.datavizFilter.getFilterLabels(layerName);
        const locale = mainLizmap.initialConfig.datavizLocale?.replace('_', '-');
        const format = number => number.toLocaleString(locale);
        // Without geometry, there is only the number of features of the layer
        const total = count && count.inMap === null;
        return html`
            <li data-layer="${layerName}">
                <span class="dataviz-summary-count" aria-live="polite">
                    <strong>${count ? format(total ? count.total : count.inMap) : '–'}</strong>
                    ${count && !total ? lizDict['dataviz.count.map'].replace('%s', format(count.total)) : ''}
                    ${total ? lizDict['dataviz.count.total'] : ''}
                </span>
                <span class="dataviz-summary-layer">${mainLizmap.lizmap3.config.layers[layerName].title || layerName}</span>
                ${filters.length ? html`
                    <span class="dataviz-summary-filters">
                        ${filters.map(filter => html`
                            <button type="button" class="btn btn-sm btn-primary"
                                title="${lizDict['dataviz.filter.remove']}"
                                @click=${() => mainLizmap.state.chartFilters.clear(layerName, filter.plotId)}>
                                ${filter.title}: ${filter.label} <span aria-hidden="true">×</span>
                            </button>
                        `)}
                    </span>` : ''}
                ${filters.length && mainLizmap.datavizFilter.isHidden(layerName) ? html`
                    <span class="dataviz-summary-hidden">
                        ${lizDict['dataviz.layer.hidden']}
                        <button type="button" class="btn btn-sm"
                            @click=${() => mainLizmap.datavizFilter.showLayer(layerName)}>
                            ${lizDict['dataviz.layer.show']}
                        </button>
                    </span>` : ''}
            </li>
        `;
    }
}
