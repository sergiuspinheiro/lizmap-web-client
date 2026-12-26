/**
 * @module components/LocationPlan.js
 * @name LocationPlan
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, nothing, render } from 'lit-html';
import GeoJSON from 'ol/format/GeoJSON.js';
import VectorLayer from 'ol/layer/Vector.js';
import VectorSource from 'ol/source/Vector.js';
import { Circle as CircleStyle, Fill, Stroke, Style } from 'ol/style.js';

import { mainLizmap, mainEventDispatcher } from '../modules/Globals.js';
import { LocationPlanDocument } from '../modules/LocationPlan.js';

/** The context of the drawing tools, which are shared with the other panels */
const CONTEXT = 'locationplan';

/**
 * Location plan: choose a parcel in the map, and get the plans at a fixed scale
 * and the report of what applies to the parcel, in one numbered PDF.
 * @class
 * @name LocationPlan
 * @augments HTMLElement
 */
export default class LocationPlan extends HTMLElement {
    connectedCallback() {
        this._applicant = '';
        this._purpose = '';
        this._reset();

        const stroke = new Stroke({ color: 'rgba(227, 0, 27, 1)', width: 3 });
        const fill = new Fill({ color: 'rgba(227, 0, 27, 0.1)' });
        this._layer = new VectorLayer({
            source: new VectorSource(),
            style: new Style({ stroke, fill, image: new CircleStyle({ radius: 7, stroke, fill }) }),
        });
        mainLizmap.map.addToolLayer(this._layer);

        this._dockHandler = event => {
            if (event.id !== 'locationplan') {
                return;
            }
            const digitizing = mainLizmap.digitizing;
            if (event.type === 'minidockopened') {
                digitizing.context = CONTEXT;
                digitizing.singlePartGeometry = true;
                digitizing.toggleVisibility(true);
                // A click on the parcel is enough
                if (!this._document && !this._geometry()) {
                    digitizing.toolSelected = 'point';
                }
                this._layer.setVisible(true);
            } else if (digitizing.context === CONTEXT) {
                digitizing.toolSelected = 'deactivate';
                digitizing.toggleVisibility(false);
                this._layer.setVisible(false);
            }
        };
        lizMap.events.on({ minidockopened: this._dockHandler, minidockclosed: this._dockHandler });
        this._stopHandler = () => document.getElementById('button-locationplan')?.click();
        document.getElementById('locationplan-stop')?.addEventListener('click', this._stopHandler);

        // Another parcel: the document is not the one of the parcel shown any more
        this._drawHandler = () => {
            if (mainLizmap.digitizing.context === CONTEXT && !this._running) {
                this._reset();
                this._layer.getSource().clear();
                this._render();
            }
        };
        this._drawEvents = ['digitizing.featureDrawn', 'digitizing.editionEnds', 'digitizing.erase', 'digitizing.erase.all'];
        mainEventDispatcher.addListener(this._drawHandler, this._drawEvents);
        this._render();
    }

    disconnectedCallback() {
        lizMap.events.off({ minidockopened: this._dockHandler, minidockclosed: this._dockHandler });
        document.getElementById('locationplan-stop')?.removeEventListener('click', this._stopHandler);
        mainEventDispatcher.removeListener(this._drawHandler, this._drawEvents);
        mainLizmap.map.removeToolLayer(this._layer);
        this._reset();
    }

    /** Forget the document, but not what the user typed */
    _reset() {
        if (this._url) {
            URL.revokeObjectURL(this._url);
        }
        this._url = null;
        this._document = null;
        this._running = false;
        this._progress = '';
        this._error = '';
    }

    /**
     * The parcel drawn
     * @returns {string|null} its geometry, as GeoJSON in EPSG:4326
     */
    _geometry() {
        const digitizing = mainLizmap.digitizing;
        const features = digitizing.context === CONTEXT ? digitizing.featureDrawn || [] : [];
        if (!features.length) {
            return null;
        }
        return JSON.stringify(new GeoJSON().writeGeometryObject(features[features.length - 1].getGeometry(), {
            featureProjection: mainLizmap.projection,
            dataProjection: 'EPSG:4326',
            decimals: 7,
        }));
    }

    /**
     * Make the document, or go on with the one which had an error
     * @returns {Promise<void>}
     */
    async run() {
        if (this._running) {
            return;
        }
        this._error = '';
        if (!this._document) {
            const geometry = this._geometry();
            if (!geometry) {
                this._error = lizDict['locationplan.error.geometry'];
                this._render();
                return;
            }
            this._document = new LocationPlanDocument({
                start: this.getAttribute('start-url'),
                sheet: this.getAttribute('sheet-url'),
                document: this.getAttribute('document-url'),
            }, { geometry, applicant: this._applicant, purpose: this._purpose });
        }
        const planDocument = this._document;
        this._running = true;
        mainLizmap.digitizing.toolSelected = 'deactivate';
        try {
            await planDocument.make((step, index) => {
                this._progress = lizDict['locationplan.' + step]
                    .replace('%n', index + 1)
                    .replace('%t', planDocument.plan?.sheets.length)
                    .replace('%s', () => planDocument.currentSheet);
                this._showParcel();
                this._render();
            });
            this._url = URL.createObjectURL(planDocument.file.blob);
        } catch (error) {
            console.error('Location plan', error);
            this._error = (lizDict['locationplan.error.' + error.reason] || lizDict['locationplan.error'])
                .replace('%s', () => planDocument.currentSheet);
            // Without number, or expired: the next try starts from the beginning
            if (!planDocument.plan || error.reason === 'expired') {
                this._document = null;
            }
        }
        this._running = false;
        this._progress = '';
        this._render();
        if (this._url) {
            this.querySelector('.locationplan-download')?.click();
        }
        // On a phone, the result and the error are below the form
        this.querySelector('.locationplan-error, .locationplan-result')?.scrollIntoView({ block: 'nearest' });
    }

    /** Start again with another parcel */
    clear() {
        this._reset();
        this._layer.getSource().clear();
        const digitizing = mainLizmap.digitizing;
        digitizing.context = CONTEXT;
        digitizing.singlePartGeometry = true;
        digitizing.eraseAll();
        digitizing.toolSelected = 'point';
        this._render();
    }

    /** Show the whole parcel found by the server under the place clicked */
    _showParcel() {
        const geometry = this._document?.plan?.geometry;
        const source = this._layer.getSource();
        if (geometry && source.isEmpty()) {
            source.addFeature(new GeoJSON().readFeature({ type: 'Feature', geometry, properties: {} }, {
                dataProjection: 'EPSG:4326', featureProjection: mainLizmap.projection,
            }));
        }
    }

    _resultTemplate() {
        const planDocument = this._document;
        if (!planDocument?.plan) {
            return nothing;
        }
        const applies = planDocument.layers('applies');
        const unchecked = planDocument.layers('unchecked');
        return html`
            <div class="locationplan-result">
                <p><b>${lizDict['locationplan.ready'].replace('%s', planDocument.plan.number)}</b></p>
                ${this._url ? html`<a class="btn btn-sm btn-primary locationplan-download" href=${this._url}
                    download=${planDocument.file.name}>${lizDict['locationplan.download']}</a>` : nothing}
                ${planDocument.changedScales ? html`<p class="locationplan-note">${
                    lizDict['locationplan.scale.changed'].replace('%s', () => planDocument.changedScales)}</p>` : nothing}
                ${applies.length ? html`<p><b>${lizDict['locationplan.applies']}</b></p>
                    <ul>${applies.map(layer => html`<li>${layer.title}${
                        layer.percent === null ? nothing : html` (${layer.percent.toLocaleString()} %)`}</li>`)}</ul>`
                    : html`<p>${lizDict['locationplan.nothing']}</p>`}
                ${unchecked.length ? html`<p class="locationplan-note"><b>${lizDict['locationplan.unchecked']}:</b>
                    ${unchecked.map(layer => layer.title).join(', ')}</p>` : nothing}
            </div>`;
    }

    _render() {
        const started = Boolean(this._document?.plan);
        render(html`
            <p class="locationplan-note">${lizDict[this.hasAttribute('parcels') ? 'locationplan.help.parcels' : 'locationplan.help.place']}</p>
            <lizmap-digitizing context=${CONTEXT} selected-tool="point" available-tools="point,polygon,box"></lizmap-digitizing>
            <form @submit=${event => { event.preventDefault(); this.run(); }}>
                <label>${lizDict['locationplan.applicant']}
                    <input type="text" class="form-control form-control-sm" maxlength="150" autocomplete="off" .value=${this._applicant}
                        ?disabled=${started} @input=${event => { this._applicant = event.target.value; }}></label>
                <label>${lizDict['locationplan.purpose']}
                    <input type="text" class="form-control form-control-sm" maxlength="150" autocomplete="off" .value=${this._purpose}
                        placeholder=${lizDict['locationplan.purpose.placeholder']}
                        ?disabled=${started} @input=${event => { this._purpose = event.target.value; }}></label>
                <p class="locationplan-note">${lizDict['locationplan.privacy']}</p>
                <div class="locationplan-buttons">
                    <button type="button" class="btn btn-sm" ?disabled=${this._running} @click=${() => this.clear()}>${lizDict['locationplan.clear']}</button>
                    ${this._url ? nothing : html`<button type="submit" class="btn btn-sm btn-primary" ?disabled=${this._running}>${
                        lizDict[started && !this._running ? 'locationplan.retry' : 'locationplan.run']}</button>`}
                </div>
            </form>
            <div role="status">${this._progress ? html`<p class="locationplan-progress">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span> ${this._progress}</p>` : nothing}</div>
            <div role="alert">${this._error ? html`<p class="locationplan-error">${this._error}</p>` : nothing}</div>
            ${this._resultTemplate()}`, this);
    }
}
