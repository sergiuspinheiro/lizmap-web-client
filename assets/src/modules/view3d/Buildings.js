/**
 * @module modules/view3d/Buildings.js
 * @name Buildings
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import Extent from '@giro3d/giro3d/core/geographic/Extent.js';
import FeatureCollection from '@giro3d/giro3d/entities/FeatureCollection.js';
import GeoJSON from 'ol/format/GeoJSON.js';
import VectorSource from 'ol/source/Vector.js';

import { squareGrid } from './Elevation.js';

/**
 * Size of the squares of the buildings, in map units: the one of view3d-prepare.py
 * @type {number}
 */
const SQUARE = 1000;

/**
 * The buildings, read by squares when they are near enough
 * @class
 * @name Buildings
 * @augments FeatureCollection
 */
export default class Buildings extends FeatureCollection {
    /**
     * @param {object}   crs       - coordinate system of the data
     * @param {number[]} extent    - west, south, east and north of the data
     * @param {function(number, number): string} getUrl - address of the buildings of a square, from its column and row
     * @param {function(): {min: number, max: number}} getRange - lowest and highest elevations
     */
    constructor(crs, extent, getUrl, getRange) {
        const format = new GeoJSON();
        // The tiles of the last level are the squares of the files
        const { west, south, size, level } = squareGrid(extent, SQUARE);
        super({
            extent: new Extent(crs, { west, south, east: west + size, north: south + size }),
            source: new VectorSource({
                loader: async (tile, resolution, projection, success, failure) => {
                    try {
                        const response = await fetch(getUrl(Math.round(tile[0] / SQUARE), Math.round(tile[1] / SQUARE)));
                        if (!response.ok) {
                            throw new Error(response.statusText);
                        }
                        const features = format.readFeatures(await response.json());
                        // The walls are lit on the side given by the direction of the rings
                        features.map(feature => feature.getGeometry())
                            .forEach(geometry => geometry.setCoordinates(geometry.getCoordinates(true)));
                        success(features);
                    } catch (error) {
                        failure(error);
                    }
                },
            }),
            minLevel: level,
            maxLevel: level,
            elevation: feature => feature.get('z'),
            extrusionOffset: feature => feature.get('h'),
            style: { fill: { color: '#f3ede2', shading: true } },
        });
        this._getRange = getRange;
        // Show the squares when they take about 100 pixels
        this.sseScale = 0.25;
    }

    /**
     * The tiles are created at sea level: put them on the ground, to know if they are in the view
     * @param {...any} args - extent, level, column and row
     * @returns {object} the tile
     */
    buildNewTile(...args) {
        const tile = super.buildNewTile(...args);
        const { min, max } = this._getRange();
        tile.boundingBox.min.z = min;
        tile.boundingBox.max.z = max + 1;
        return tile;
    }

    /**
     * The terrain already gives the distances of the view: the empty tiles would give wrong ones
     */
    updateMinMaxDistance() {
        // Nothing to add
    }
}
