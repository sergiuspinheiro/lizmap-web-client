/**
 * @module modules/LogPlacesMap.js
 * @name LogPlacesMap
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

import Map from 'ol/Map.js';
import View from 'ol/View.js';
import Feature from 'ol/Feature.js';
import Point from 'ol/geom/Point.js';
import TileLayer from 'ol/layer/Tile.js';
import VectorLayer from 'ol/layer/Vector.js';
import OSM from 'ol/source/OSM.js';
import VectorSource from 'ol/source/Vector.js';
import { boundingExtent } from 'ol/extent.js';
import { fromLonLat } from 'ol/proj.js';
import { Circle, Fill, Stroke, Style } from 'ol/style.js';
import { mainPlaces } from './LogStatistics.js';

const MIN_RADIUS = 6;
const MAX_RADIUS = 26;
/** Longest time to wait for the base map, in milliseconds */
const MAX_WAIT = 10000;

/**
 * Map with a circle by place, whose area follows the number of records
 * @class
 */
export default class LogPlacesMap {

    /**
     * Create the map
     * @param {HTMLElement} target - The element of the map
     * @param {(place: ?object) => void} onSelect - Called with the place clicked, null outside of them
     * @param {(missing: boolean) => void} onBase - Called when the base map is missing, and when it is back
     */
    constructor(target, onSelect, onBase) {
        this._source = new VectorSource();
        const base = new OSM();
        base.on('tileloadend', () => onBase(false));
        base.on('tileloaderror', () => onBase(true));
        this._map = new Map({
            target,
            layers: [
                new TileLayer({ source: base, opacity: 0.75 }),
                new VectorLayer({ source: this._source }),
            ],
            view: new View({ center: [0, 0], zoom: 1 }),
        });
        this._map.on('click', ({ pixel }) => {
            const feature = this._map.forEachFeatureAtPixel(pixel, item => item, { hitTolerance: 8 });
            onSelect(feature?.get('place') ?? null);
        });
    }

    /**
     * Wait for the base map, to not print nor save the map without it
     * @returns {Promise<void>} Done when everything is drawn, or after some seconds
     */
    async ready() {
        let timer;
        await Promise.race([
            new Promise(resolve => {
                this._map.once('rendercomplete', resolve);
                this._map.render();
            }),
            new Promise(resolve => {
                timer = setTimeout(resolve, MAX_WAIT);
            }),
        ]);
        clearTimeout(timer);
    }

    /**
     * Show places
     * @param {Array<object>} places - The places, the highest first: the small circles are over the large ones
     * @param {string} color - The color of the circles, as #rrggbb
     * @param {number} maxZoom - The highest zoom, for places close to each other
     */
    show(places, color, maxZoom) {
        this._source.clear();
        const max = places[0]?.count ?? 1;
        this._source.addFeatures(places.map((place, index) => {
            const feature = new Feature({ geometry: new Point(fromLonLat([place.lon, place.lat])), place });
            feature.setStyle(new Style({
                zIndex: index,
                image: new Circle({
                    radius: Math.max(MIN_RADIUS, MAX_RADIUS * Math.sqrt(place.count / max)),
                    fill: new Fill({ color: `${color}a6` }),
                    stroke: new Stroke({ color: '#fff', width: 2 }),
                }),
            }));
            return feature;
        }));
        this._map.updateSize();
        if (places.length) {
            // A few far visits must not hide where most of them are
            const main = mainPlaces(places).map(place => fromLonLat([place.lon, place.lat]));
            this._map.getView().fit(boundingExtent(main), { padding: [40, 40, 40, 40], maxZoom });
        }
    }
}
