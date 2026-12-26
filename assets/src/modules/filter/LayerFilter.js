/**
 * @module modules/filter/LayerFilter.js
 * @name LayerFilter
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * The filter of a layer
 * @typedef {object} LayerFilter
 * @property {?string} expression - the QGIS expression
 * @property {?string} wms - the one of the WMS requests
 */

/**
 * Get the filter of a layer, whatever the tool which set it
 * @param {object} lizmap3 - the legacy lizMap object
 * @param {import('../state/Layer.js').LayersAndGroupsCollection} layers - the state of the layers
 * @param {string} layerName - the layer name
 * @returns {LayerFilter} the current filter of the layer
 */
export function getLayerFilter(lizmap3, layers, layerName) {
    const layer = layers.getLayerByName(layerName);
    const params = lizmap3.config.layers[layerName].request_params;
    const expression = params?.exp_filter || layer.expressionFilter || null;
    // The attribute table writes the primary key in the filter of the WMS
    // requests, as QGIS Server rejects $id. The layer name can be before it.
    const prefix = `${layer.wmsName}:`;
    let wms = params?.filter || expression;
    if (wms?.startsWith(prefix)) {
        wms = wms.substring(prefix.length);
    }
    return { expression, wms };
}

/**
 * Set the filter of a layer
 * @param {object} lizmap3 - the legacy lizMap object
 * @param {import('../state/Layer.js').LayersAndGroupsCollection} layers - the state of the layers
 * @param {string} layerName - the layer name
 * @param {LayerFilter} filter - the filter, its expression is null to remove it
 */
export function setLayerFilter(lizmap3, layers, layerName, filter) {
    if (filter.expression !== null) {
        // The attribute table also keeps the filter of the WMS requests
        const params = lizmap3.config.layers[layerName].request_params;
        if (params?.filter) {
            params.filter = `${layers.getLayerByName(layerName).wmsName}:${filter.wms}`;
        }
        lizmap3.triggerLayerFilter(layerName, filter.expression, filter.wms);
        return;
    }
    lizmap3.deactivateMaplayerFilter(layerName);
    lizmap3.events.triggerEvent('layerFilterParamChanged', {
        featureType: layerName,
        filter: null,
        updateDrawing: false,
    });
}
