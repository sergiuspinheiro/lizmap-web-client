/**
 * @module modules/ContributionsLayer.js
 * @name ContributionsLayer
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/** Above the layers and the highlights of the map */
const Z_INDEX = 1000;

/** The distance around a click where a contribution is found, in pixels: a finger is not precise */
const HIT_TOLERANCE = 8;

/**
 * The contributions published, as points on an embedded map.
 * @class
 */
export default class ContributionsLayer {

    /**
     * Add the layer to the map
     * @param {object} map - The map of the embedded Lizmap
     * @param {object} ol - OpenLayers, as given by the embedded Lizmap: its classes must be the ones of the map
     * @param {object} collection - The contributions, in GeoJSON
     */
    constructor(map, ol, collection) {
        const { Circle, Fill, Stroke, Style } = ol.style;
        const style = (radius, color) => new Style({
            image: new Circle({ radius, fill: new Fill({ color }), stroke: new Stroke({ color: '#fff', width: 2 }) }),
        });
        const [normal, selected] = [style(8, '#24566f'), style(12, '#c2410c')];
        this._map = map;
        this._selected = null;
        this._layer = new ol.layer.Vector({
            source: new ol.source.Vector({
                features: new ol.format.GeoJSON().readFeatures(collection, {
                    dataProjection: 'EPSG:4326',
                    featureProjection: map.getView().getProjection(),
                }),
            }),
            style: feature => feature.getId() === this._selected ? selected : normal,
            zIndex: Z_INDEX,
        });
        map.addLayer(this._layer);
    }

    /**
     * The contribution at a place of the screen
     * @param {number[]} pixel - The pixel of the map
     * @returns {number|undefined} The identifier of the contribution
     */
    at(pixel) {
        return this._map.forEachFeatureAtPixel(pixel, feature => feature.getId(), {
            layerFilter: layer => layer === this._layer,
            hitTolerance: HIT_TOLERANCE,
        });
    }

    /**
     * Show which contribution is selected
     * @param {number} id - The identifier of the contribution
     * @param {boolean} isCentered - Move the map to the contribution
     */
    select(id, isCentered) {
        this._selected = id;
        this._layer.changed();
        const feature = this._layer.getSource().getFeatureById(id);
        if (isCentered && feature) {
            this._map.getView().animate({
                center: feature.getGeometry().getCoordinates(),
                duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 400,
            });
        }
    }
}
