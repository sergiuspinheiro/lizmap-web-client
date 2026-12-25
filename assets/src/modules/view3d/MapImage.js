/**
 * @module modules/view3d/MapImage.js
 * @name MapImage
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { getPrintLayersParameters } from '../PrintLayers.js';

/**
 * Address of the images of the map, as it is displayed: visible layers with their
 * styles, opacities, filters and selections. The extent and the size are left as
 * {minx}, {miny}, {maxx}, {maxy}, {width} and {height}.
 * WMS 1.1.1 is used because its axis order is always x, y.
 * @param {string} serviceUrl        - address of the OGC service of the project
 * @param {string} crs               - coordinate system of the images, like EPSG:3763
 * @param {object} selectedBaseLayer - state of the selected base layer
 * @param {object} rootMapGroup      - state of the root group of the map
 * @returns {string|null} the address, null if no layer is displayed
 */
export function mapImageUrl(serviceUrl, crs, selectedBaseLayer, rootMapGroup) {
    const { 'map:LAYERS': layers, 'map:STYLES': styles, 'map:OPACITIES': opacities, ...others } =
        getPrintLayersParameters('map', selectedBaseLayer, rootMapGroup);
    if (!layers) {
        return null;
    }
    const params = new URLSearchParams({
        SERVICE: 'WMS',
        VERSION: '1.1.1',
        REQUEST: 'GetMap',
        LAYERS: layers,
        STYLES: styles,
        OPACITIES: opacities,
        ...others,
        SRS: crs,
        FORMAT: 'image/png',
        TRANSPARENT: 'TRUE',
    });
    const separator = serviceUrl.includes('?') ? '&' : '?';
    return `${serviceUrl}${separator}${params}&BBOX={minx},{miny},{maxx},{maxy}&WIDTH={width}&HEIGHT={height}`;
}
