/**
 * @module components/View3d.js
 * @name View3d
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, svg, nothing, render } from 'lit-html';
import { fromUrl } from 'geotiff';
import UrlTile from 'ol/source/UrlTile.js';
import { getPointResolution } from 'ol/proj.js';

import { mainLizmap } from '../modules/Globals.js';
import { ElevationModel, heightRange, pointsBetween, profileCount, profilePath } from '../modules/view3d/Elevation.js';
import { mapImageUrl } from '../modules/view3d/MapImage.js';
import Scene from '../modules/view3d/Scene.js';

/**
 * Size of the drawing of the profile
 * @type {{width: number, height: number}}
 */
const CHART = Object.freeze({ width: 280, height: 90 });

/**
 * The map in three dimensions: over the terrain or the surface, with the buildings and
 * the point cloud. It gives the elevation of a place and profiles.
 * @class
 * @name View3d
 * @augments HTMLElement
 */
export default class View3d extends HTMLElement {
    connectedCallback() {
        this._data = JSON.parse(this.getAttribute('data'));
        this._reset();
        this._dockHandler = event => {
            if (event.id !== 'view3d') {
                return;
            }
            if (event.type === 'minidockopened') {
                this.open();
            } else {
                this.close();
            }
        };
        lizMap.events.on({ minidockopened: this._dockHandler, minidockclosed: this._dockHandler });
        this._stopHandler = () => document.getElementById('button-view3d')?.click();
        document.getElementById('view3d-stop')?.addEventListener('click', this._stopHandler);
        this._layersHandler = () => {
            clearTimeout(this._layersTimer);
            this._layersTimer = setTimeout(() => this._updateLayers(), 300);
        };
        this._render();
    }

    disconnectedCallback() {
        this.close();
        lizMap.events.off({ minidockopened: this._dockHandler, minidockclosed: this._dockHandler });
        document.getElementById('view3d-stop')?.removeEventListener('click', this._stopHandler);
    }

    /**
     * Forget the choices and the results
     */
    _reset() {
        this._model = 'terrain';
        this._buildings = this._data.buildings;
        this._points = false;
        this._profiling = false;
        this._inside = false;
        this._message = '';
        this._place = null;
        this._start = null;
        this._profile = null;
        this._hover = null;
    }

    /**
     * Address of a file of the elevation data
     * @param {string} name - terrain, surface or points
     * @returns {string} the address
     */
    _fileUrl(name) {
        const url = new URL(this.getAttribute('file-url'), window.location.href);
        url.searchParams.set('file', name);
        url.searchParams.set('v', this._data.version);
        return url.href;
    }

    /**
     * Address of the buildings of a square
     * @param {number} x - column of the square
     * @param {number} y - row of the square
     * @returns {string} the address
     */
    _buildingsUrl(x, y) {
        const url = new URL(this.getAttribute('buildings-url'), window.location.href);
        url.searchParams.set('x', x);
        url.searchParams.set('y', y);
        url.searchParams.set('v', this._data.version);
        return url.href;
    }

    /**
     * Show the 3D view at the place of the map
     */
    async open() {
        if (this._scene) {
            return;
        }
        this._reset();
        this._container = document.createElement('div');
        this._container.id = 'view3d-scene';
        document.getElementById('newOlMap').after(this._container);
        document.getElementById('map-content').classList.add('view3d-active');
        try {
            this._scene = new Scene(this._container, this._data, {
                file: name => this._fileUrl(name),
                buildings: (x, y) => this._buildingsUrl(x, y),
            });
        } catch (error) {
            console.error(error);
            this._removeContainer();
            this._message = lizDict['view3d.error.webgl'];
            this._render();
            return;
        }
        const scene = this._scene;
        this._models = {
            terrain: new ElevationModel(() => fromUrl(this._fileUrl('terrain'))),
            surface: this._data.surface ? new ElevationModel(() => fromUrl(this._fileUrl('surface'))) : null,
        };
        // A click, but not the end of a movement of the camera
        scene.canvas.addEventListener('pointerdown', event => {
            this._down = [event.clientX, event.clientY];
        });
        scene.canvas.addEventListener('click', event => {
            if (this._down && Math.hypot(event.clientX - this._down[0], event.clientY - this._down[1]) < 6) {
                this._onClick(event);
            }
        });

        mainLizmap.state.rootMapGroup.addListener(this._layersHandler);
        mainLizmap.state.baseLayers.addListener(this._layersHandler);
        this._updateLayers();
        scene.setBuildings(this._buildings);
        this._render();

        const view = mainLizmap.map.getView();
        const crs = view.getProjection();
        const center = view.getCenter();
        const width = getPointResolution(crs, view.getResolution(), center, 'm') * mainLizmap.map.getSize()[0];
        const { terrain } = this._models;
        const inside = await scene.lookAt(center, crs, width, async point => (await terrain.heights([point]))[0]);
        if (scene !== this._scene) {
            return;
        }
        this._inside = inside;
        if (!inside) {
            this._message = lizDict['view3d.outside'];
            this._render();
        }
    }

    /**
     * Show the map again
     */
    _removeContainer() {
        this._container.remove();
        document.getElementById('map-content').classList.remove('view3d-active');
    }

    /**
     * Go back to the map, at the place seen in 3D
     */
    close() {
        if (!this._scene) {
            return;
        }
        clearTimeout(this._layersTimer);
        mainLizmap.state.rootMapGroup.removeListener(this._layersHandler);
        mainLizmap.state.baseLayers.removeListener(this._layersHandler);
        if (this._inside) {
            const view = mainLizmap.map.getView();
            view.setCenter(this._scene.getCenter(view.getProjection()));
        }
        this._scene.dispose();
        this._scene = null;
        this._removeContainer();
        this._reset();
        this._render();
    }

    /**
     * Show the layers of the map over the relief
     */
    _updateLayers() {
        if (!this._scene) {
            return;
        }
        const { baseLayers, rootMapGroup } = mainLizmap.state;
        const selected = baseLayers.selectedBaseLayer;
        this._scene.setMapImage(mapImageUrl(mainLizmap.serviceURL, this._data.crs, selected, rootMapGroup));
        // The base layers of the project are in the image of the map
        const source = selected?.hasItemState ? null : mainLizmap.map.getActiveBaseLayer()?.getSource?.();
        this._scene.setBaseSource(source instanceof UrlTile ? source : null);
    }

    /**
     * @param {string} name - terrain or surface
     */
    _setModel(name) {
        this._model = name;
        this._scene?.setModel(name);
        // The buildings are already in the surface
        this._setBuildings(name === 'terrain' && this._data.buildings);
    }

    /**
     * @param {boolean} visible - true to show the buildings
     */
    _setBuildings(visible) {
        this._buildings = visible;
        this._scene?.setBuildings(visible);
        this._render();
    }

    /**
     * @param {boolean} visible - true to show the point cloud
     */
    async _setPoints(visible) {
        this._points = visible;
        this._render();
        try {
            await this._scene?.setPoints(visible);
        } catch (error) {
            this._fail(error);
        }
    }

    /**
     * Start or stop a profile
     */
    _toggleProfile() {
        this._profiling = !this._profiling;
        this._clearResult();
    }

    /**
     * Remove the elevation or the profile
     */
    _clearResult() {
        this._place = this._start = this._profile = this._hover = null;
        this._message = '';
        this._scene?.setMarks([], []);
        this._render();
    }

    /**
     * @param {Error} error - error to show
     */
    _fail(error) {
        console.error(error);
        this._message = lizDict['view3d.error.data'];
        this._render();
    }

    /**
     * Give the elevation of the place, or an end of the profile
     * @param {MouseEvent} event - the click
     */
    async _onClick(event) {
        const point = this._scene.pick(event);
        if (!point) {
            return;
        }
        try {
            if (this._profiling) {
                await this._onProfileClick(point);
            } else {
                await this._showPlace(point);
            }
        } catch (error) {
            this._fail(error);
        }
    }

    /**
     * Heights of points in the terrain and in the surface
     * @param {number[][]} points - x and y
     * @returns {Promise<Array<Array<number|null>|null>>} the heights of the terrain and of the surface
     */
    _heights(points) {
        return Promise.all([
            this._models.terrain.heights(points),
            this._models.surface?.heights(points) ?? null,
        ]);
    }

    /**
     * @param {object} point - the point given by the scene
     */
    async _showPlace(point) {
        this._clearResult();
        this._scene.setMarks([], [[point.x, point.y, point.z]]);
        const request = this._request = {};
        if (point.building) {
            this._place = { building: point.building };
            this._renderResult();
            return;
        }
        const [terrain, surface] = await this._heights([[point.x, point.y]]);
        if (request !== this._request || !this._scene) {
            return;
        }
        this._place = { terrain: terrain[0], surface: surface?.[0] ?? null };
        this._renderResult();
    }

    /**
     * @param {object} point - the point given by the scene
     */
    async _onProfileClick(point) {
        if (!this._start) {
            this._clearResult();
            this._start = point;
            this._scene.setMarks([], [[point.x, point.y, point.z]]);
            this._render();
            return;
        }
        const start = this._start;
        this._start = null;
        const length = Math.hypot(point.x - start.x, point.y - start.y);
        const points = pointsBetween([start.x, start.y], [point.x, point.y], profileCount(length, this._data.resolution));
        const request = this._request = {};
        const [terrain, surface] = await this._heights(points);
        if (request !== this._request || !this._scene) {
            return;
        }
        const range = heightRange([...terrain, ...surface ?? []]);
        if (!range) {
            this._message = lizDict['view3d.outside'];
        } else {
            this._profile = { length, terrain, surface, range };
            const shown = this._model === 'surface' && surface ? surface : terrain;
            const line = points.map((item, index) => [...item, shown[index]]).filter(item => item[2] !== null);
            this._scene.setMarks(line, [[start.x, start.y, start.z], [point.x, point.y, point.z]]);
        }
        this._renderResult();
    }

    /**
     * Show a result: on a small screen, it can be below the visible part of the panel
     */
    _renderResult() {
        this._render();
        this.querySelector('.view3d-result')?.scrollIntoView({ block: 'nearest' });
    }

    /**
     * Give the heights of the profile under the pointer
     * @param {PointerEvent} event - the movement of the pointer over the drawing
     */
    _onHover(event) {
        const box = event.currentTarget.getBoundingClientRect();
        const ratio = Math.max(0, Math.min(1, (event.clientX - box.left) / box.width));
        this._hover = Math.round(ratio * (this._profile.terrain.length - 1));
        this._render();
    }

    /**
     * A length or a height, in the language of the page
     * @param {number|null|undefined} value  - the value, in metres
     * @param {number} digits - number of digits after the decimal point
     * @returns {string} the value with its unit
     */
    _metres(value, digits = 1) {
        if (value === null || value === undefined) {
            return '–';
        }
        return `${value.toLocaleString(document.documentElement.lang || undefined, {
            minimumFractionDigits: digits, maximumFractionDigits: digits,
        })} m`;
    }

    /**
     * @returns {object} the elevation of the chosen place
     */
    _placeTemplate() {
        const { terrain, surface, building } = this._place;
        const rows = building
            ? [
                ['view3d.building.height', building.height],
                ['view3d.building.ground', building.ground],
                ['view3d.building.top', building.top],
            ]
            : [['view3d.terrain.height', terrain]];
        if (!building && this._data.surface) {
            rows.push(
                ['view3d.surface.height', surface],
                ['view3d.above', terrain !== null && surface !== null ? surface - terrain : null]
            );
        }
        return html`
            <table class="view3d-values view3d-result" role="status">
                ${rows.map(([key, value]) => html`<tr><th>${lizDict[key]}</th><td>${this._metres(value)}</td></tr>`)}
            </table>`;
    }

    /**
     * @returns {object} the drawing of the profile
     */
    _profileTemplate() {
        const { length, terrain, surface, range } = this._profile;
        const { width, height } = CHART;
        const index = this._hover;
        const x = index === null ? 0 : (index / (terrain.length - 1)) * width;
        const last = terrain.length - 1;
        return html`
            <div class="view3d-profile view3d-result">
                <p>
                    <span class="view3d-key terrain"></span>${lizDict['view3d.terrain']}
                    ${surface ? html`<span class="view3d-key surface"></span>${lizDict['view3d.surface.short']}` : nothing}
                </p>
                <span class="view3d-axis">${this._metres(range.max)}</span>
                <svg viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" role="img"
                    aria-label="${lizDict['view3d.profile']}"
                    @pointermove=${event => this._onHover(event)}
                    @pointerdown=${event => this._onHover(event)}>
                    ${surface ? svg`<path class="surface" d="${profilePath(surface, range, width, height)}"></path>` : nothing}
                    <path class="terrain" d="${profilePath(terrain, range, width, height)}"></path>
                    ${index !== null ? svg`<path class="cursor" d="M${x} 0V${height}"></path>` : nothing}
                </svg>
                <span class="view3d-axis">${this._metres(range.min)}</span>
                <table class="view3d-values" role="status">
                    <tr>
                        <th>${lizDict['view3d.distance']}</th>
                        <td>${this._metres(index === null ? length : (length * index) / last)}</td>
                    </tr>
                    ${index === null ? html`
                        <tr>
                            <th>${lizDict['view3d.difference']}</th>
                            <td>${this._metres(terrain[0] === null || terrain[last] === null ? null : terrain[last] - terrain[0])}</td>
                        </tr>` : html`
                        <tr><th>${lizDict['view3d.terrain.height']}</th><td>${this._metres(terrain[index])}</td></tr>
                        ${surface ? html`
                            <tr><th>${lizDict['view3d.surface.height']}</th><td>${this._metres(surface[index])}</td></tr>` : nothing}`}
                </table>
            </div>`;
    }

    /**
     * @returns {string} what to do or what is wrong
     */
    get _hint() {
        if (this._profiling && !this._profile) {
            return lizDict[this._start ? 'view3d.profile.end' : 'view3d.profile.start'];
        }
        return this._place || this._profile ? '' : lizDict['view3d.hint'];
    }

    /**
     * @param {string}   label   - text of the box
     * @param {boolean}  checked - is it checked
     * @param {Function} change  - called with the new value
     * @returns {object} a checkbox
     */
    _checkbox(label, checked, change) {
        return html`
            <label><input type="checkbox" .checked=${checked} @change=${event => change(event.target.checked)}> ${label}</label>`;
    }

    _render() {
        const { surface, buildings, points, source } = this._data;
        render(html`
            ${surface ? html`
                <fieldset>
                    ${['terrain', 'surface'].map(name => html`
                        <label>
                            <input type="radio" name="view3d-model" value="${name}" .checked=${this._model === name}
                                @change=${() => this._setModel(name)}>
                            ${lizDict[`view3d.${name}`]}
                        </label>`)}
                </fieldset>` : nothing}
            <fieldset>
                ${buildings ? this._checkbox(lizDict['view3d.buildings'], this._buildings, value => this._setBuildings(value)) : nothing}
                ${points ? this._checkbox(lizDict['view3d.points'], this._points, value => this._setPoints(value)) : nothing}
            </fieldset>
            <div class="view3d-buttons">
                <button type="button" class="btn btn-sm btn-light" @click=${() => this._scene?.lookNorth(50)}>${lizDict['view3d.north']}</button>
                <button type="button" class="btn btn-sm btn-light" @click=${() => this._scene?.lookNorth(0.5)}>${lizDict['view3d.top']}</button>
                <button type="button" class="btn btn-sm btn-light view3d-profile-button ${this._profiling ? 'active' : ''}"
                    aria-pressed="${this._profiling}" @click=${() => this._toggleProfile()}>${lizDict['view3d.profile']}</button>
            </div>
            ${this._message ? html`<p class="view3d-message" role="alert">${this._message}</p>` : nothing}
            ${this._hint ? html`<p>${this._hint}</p>` : nothing}
            ${this._place ? this._placeTemplate() : nothing}
            ${this._profile ? this._profileTemplate() : nothing}
            ${source ? html`<p class="view3d-source">${source}</p>` : nothing}
        `, this);
    }
}
