/**
 * @module modules/view3d/Scene.js
 * @name Scene
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import Instance from '@giro3d/giro3d/core/Instance.js';
import CoordinateSystem from '@giro3d/giro3d/core/geographic/CoordinateSystem.js';
import Extent from '@giro3d/giro3d/core/geographic/Extent.js';
import ColorLayer from '@giro3d/giro3d/core/layer/ColorLayer.js';
import ElevationLayer from '@giro3d/giro3d/core/layer/ElevationLayer.js';
import Giro3dMap from '@giro3d/giro3d/entities/Map.js';
import PointCloud from '@giro3d/giro3d/entities/PointCloud.js';
import COPCSource from '@giro3d/giro3d/sources/COPCSource.js';
import GeoTIFFSource from '@giro3d/giro3d/sources/GeoTIFFSource.js';
import TiledImageSource from '@giro3d/giro3d/sources/TiledImageSource.js';
import UrlImageSource from '@giro3d/giro3d/sources/UrlImageSource.js';
import { setLazPerfPath } from '@giro3d/giro3d/sources/las/config.js';
import {
    AmbientLight, BufferGeometry, DirectionalLight, Float32BufferAttribute, Line, LineBasicMaterial,
    MathUtils, Points, PointsMaterial, Vector3,
} from 'three';
import { MapControls } from 'three/examples/jsm/controls/MapControls.js';
import { transform } from 'ol/proj.js';

import Buildings from './Buildings.js';

/**
 * Images of the map, whose address is already encoded: Giro3D encodes it once more
 * @class
 * @name MapImageSource
 * @augments UrlImageSource
 */
class MapImageSource extends UrlImageSource {
    /**
     * @param {object} options - extent and size of the image
     * @returns {string} the address
     */
    generateUrl(options) {
        return super.generateUrl(options).replaceAll('%25', '%');
    }
}

/**
 * The 3D scene: the image of the map over the terrain, the buildings and the point cloud.
 * @class
 * @name Scene
 */
export default class Scene {
    /**
     * @param {HTMLElement} target - the element which receives the canvas
     * @param {object}      data   - description of the elevation data: crs, proj4, extent, surface, points, buildings
     * @param {object}      urls   - functions giving the addresses: file(name) and buildings(x, y)
     */
    constructor(target, data, urls) {
        this._data = data;
        this._urls = urls;
        this._crs = CoordinateSystem.register(data.crs, data.proj4);
        const [west, south, east, north] = data.extent;
        this._extent = new Extent(this._crs, { west, south, east, north });
        this._elevationLayers = {};
        this._marks = [];

        this._instance = new Instance({ target, crs: this._crs, backgroundColor: '#cfe3f1' });
        this._map = new Giro3dMap({
            extent: this._extent,
            backgroundColor: '#e8e6df',
            discardNoData: true,
            lighting: { enabled: true, elevationLayersOnly: false, hillshadeIntensity: 0.6 },
            terrain: { segments: 64, skirts: { enabled: true, depth: 0 } },
        });
        this._instance.add(this._map);
        this.setModel('terrain');

        // Light for the walls of the buildings
        const sun = new DirectionalLight('#ffffff', 2.4);
        sun.position.set(-1, -1.8, 1.6);
        sun.updateMatrixWorld(true);
        this._instance.add(sun);
        this._instance.add(sun.target);
        this._instance.add(new AmbientLight('#ffffff', 1.3));

        this._controls = new MapControls(this._instance.view.camera, this._instance.domElement);
        this._controls.maxPolarAngle = Math.PI / 2 - 0.03;
        this._controls.minDistance = 10;
        this._controls.maxDistance = 60000;
        this._controls.zoomToCursor = true;
        this._instance.view.minNearPlane = 1;
        this._instance.view.setControls(this._controls);
    }

    /**
     * The canvas
     * @type {HTMLCanvasElement}
     */
    get canvas() {
        return this._instance.domElement;
    }

    /**
     * Are data being read
     * @type {boolean}
     */
    get loading() {
        return this._instance.loading;
    }

    /**
     * Put the camera south of a point of the map, looking at it.
     * @param {number[]} center - x and y of the point
     * @param {string}   crs    - coordinate system of the point
     * @param {number}   width  - ground width to see, in metres
     * @param {function(number[]): Promise<number|null>} height - gives the height of the ground
     * @returns {Promise<boolean>} false if the point is out of the data: the camera is over the middle of the data
     */
    async lookAt(center, crs, width, height) {
        let [x, y] = transform(center, crs, this._crs.id);
        const [west, south, east, north] = this._data.extent;
        const inside = x >= west && x <= east && y >= south && y <= north;
        if (!inside) {
            x = (west + east) / 2;
            y = (south + north) / 2;
        }
        const ground = await height([x, y]).catch(() => null) ?? 0;
        if (this._disposed) {
            return false;
        }
        const distance = MathUtils.clamp(width, 300, 10000) * 0.8;
        this._target = new Vector3(x, y, ground);
        this._setCamera(distance, 50, 0);
        return inside;
    }

    /**
     * Place the camera around the target
     * @param {number} distance - distance to the target, in metres
     * @param {number} tilt     - angle from the vertical, in degrees
     * @param {number} heading  - direction of the view from the north, in degrees
     */
    _setCamera(distance, tilt, heading) {
        const polar = MathUtils.degToRad(tilt);
        const azimuth = MathUtils.degToRad(heading);
        const target = this._target ?? this._controls.target;
        this._instance.view.camera.position.set(
            target.x - Math.sin(polar) * Math.sin(azimuth) * distance,
            target.y - Math.sin(polar) * Math.cos(azimuth) * distance,
            target.z + Math.cos(polar) * distance
        );
        this._controls.target.copy(target);
        this._target = null;
        this._controls.update();
        this._instance.notifyChange(this._instance.view.camera);
    }

    /**
     * Turn the north to the top, keeping the place
     * @param {number} tilt - angle from the vertical, in degrees: near 0 to see from above
     */
    lookNorth(tilt) {
        this._setCamera(this._instance.view.camera.position.distanceTo(this._controls.target), tilt, 0);
    }

    /**
     * The point at the middle of the view
     * @param {string} crs - the coordinate system of the result
     * @returns {number[]} x and y
     */
    getCenter(crs) {
        const { x, y } = this._controls.target;
        return transform([x, y], this._crs.id, crs);
    }

    /**
     * Show the terrain or the surface
     * @param {string} name - terrain or surface
     */
    setModel(name) {
        if (!this._elevationLayers[name]) {
            this._elevationLayers[name] = new ElevationLayer({
                name,
                extent: this._extent,
                source: new GeoTIFFSource({ url: this._urls.file(name), crs: this._crs }),
            });
        }
        for (const layer of this._map.getElevationLayers()) {
            if (layer !== this._elevationLayers[name]) {
                this._map.removeLayer(layer);
            }
        }
        if (!this._map.getElevationLayers().length) {
            this._map.addLayer(this._elevationLayers[name]);
        }
    }

    /**
     * Show an image over the relief
     * @param {string} name        - name of the layer: the ones already added keep their order
     * @param {object|null} source - image source, null to remove the image
     */
    _setImage(name, source) {
        const layers = this._map.getColorLayers();
        const old = layers.find(layer => layer.name === name);
        if (old) {
            this._map.removeLayer(old, { disposeLayer: true });
        }
        if (source) {
            const layer = new ColorLayer({ name, source });
            this._map.addLayer(layer);
            if (name === 'base' && layers.length) {
                this._map.sortColorLayers((a, b) => (b.name === 'base') - (a.name === 'base'));
            }
        }
    }

    /**
     * Show the image of the layers of the project
     * @param {string|null} url - address given by mapImageUrl
     */
    setMapImage(url) {
        if (url === this._mapImage) {
            return;
        }
        this._mapImage = url;
        this._setImage('map', url
            ? new MapImageSource({ urlTemplate: url, crs: this._crs, extent: this._extent, httpTimeout: 30000 })
            : null);
    }

    /**
     * Show the tiles of an external base layer
     * @param {object|null} source - OpenLayers source, by tiles
     */
    setBaseSource(source) {
        if (source === this._baseSource) {
            return;
        }
        this._baseSource = source;
        this._setImage('base', source ? new TiledImageSource({ source, httpTimeout: 15000 }) : null);
    }

    /**
     * Show or hide the buildings
     * @param {boolean} visible - true to show them
     */
    setBuildings(visible) {
        if (!this._buildings && visible) {
            this._buildings = new Buildings(
                this._crs, this._data.extent, this._urls.buildings, () => this._map.getElevationMinMax()
            );
            this._instance.add(this._buildings);
        }
        this._show(this._buildings, visible);
    }

    /**
     * Show or hide the point cloud, with the colours of the classes of the points
     * @param {boolean} visible - true to show it
     * @returns {Promise<void>}
     */
    async setPoints(visible) {
        this._pointsVisible = visible;
        if (!this._points && visible) {
            // The decoder is served by Lizmap, not read from another site
            const wasm = new URL('laz-perf/lib/web/laz-perf.wasm', import.meta.url).href;
            setLazPerfPath(wasm.substring(0, wasm.lastIndexOf('/')));
            this._points = new PointCloud({ source: new COPCSource({ url: this._urls.file('points') }) });
            await this._instance.add(this._points);
            this._points.setColoringMode('attribute');
            this._points.setActiveAttribute('Classification');
            this._points.pointSize = 2;
            this._points.pointBudget = 3000000;
        }
        this._show(this._points, this._pointsVisible);
    }

    /**
     * @param {object|undefined} entity - an entity of the scene
     * @param {boolean} visible - true to show it
     */
    _show(entity, visible) {
        if (entity) {
            entity.visible = visible;
            this._instance.notifyChange(entity);
        }
    }

    /**
     * What is under the pointer
     * @param {MouseEvent} event - the event of the pointer
     * @returns {{x: number, y: number, z: number, building: {ground: number, height: number, top: number}|null}|null} the point and its building
     */
    pick(event) {
        const where = [this._map];
        if (this._buildings?.visible) {
            where.push(this._buildings);
        }
        const [result] = this._instance.pickObjectsAt(event, {
            where, sortByDistance: true, pickFeatures: true, radius: 0, limit: 20,
        });
        if (!result) {
            return null;
        }
        const feature = result.entity === this._buildings ? result.features?.[0] ?? result.object?.userData?.feature : null;
        const { x, y, z } = result.point;
        return { x, y, z, building: feature?.get ? {
            ground: feature.get('z'),
            height: feature.get('a'),
            top: feature.get('z') + feature.get('h'),
        } : null };
    }

    /**
     * Draw points, and the line between them
     * @param {number[][]} points - x, y and z of the points of the line
     * @param {number[][]} ends   - x, y and z of the points to mark
     */
    setMarks(points, ends) {
        for (const mark of this._marks) {
            this._instance.remove(mark);
            mark.geometry.dispose();
            mark.material.dispose();
        }
        this._marks = [];
        if (points.length > 1) {
            this._mark(points, Line, new LineBasicMaterial({ color: '#d6006c', depthTest: false, transparent: true }));
        }
        if (ends.length) {
            this._mark(ends, Points, new PointsMaterial({
                color: '#d6006c', size: 10, sizeAttenuation: false, depthTest: false, transparent: true,
            }));
        }
        this._instance.notifyChange();
    }

    /**
     * @param {number[][]} points   - x, y and z
     * @param {Function}   Type     - class of the object
     * @param {object}     material - its material
     */
    _mark(points, Type, material) {
        // Coordinates from the first point: the graphics card has not enough digits for the whole ones
        const [origin] = points;
        const geometry = new BufferGeometry();
        geometry.setAttribute('position', new Float32BufferAttribute(
            points.flatMap(point => point.map((value, index) => value - origin[index])), 3
        ));
        const object = new Type(geometry, material);
        object.position.set(...origin);
        object.renderOrder = 1000;
        object.updateMatrixWorld(true);
        this._instance.add(object);
        this._marks.push(object);
    }

    /**
     * Free the memory of the scene
     */
    dispose() {
        this._disposed = true;
        this._controls.dispose();
        this.setMarks([], []);
        this._instance.dispose();
    }
}
