/**
 * @module modules/Story.js
 * @name Story
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * Functions shared by the page of a story map and its editor. The views use the
 * format of the permalinks of Lizmap: extent in EPSG:4326|layers|styles|opacities|base layer.
 */

/** Entry of a legend for a band of an image, as "Band 1 (Red)" */
const BAND = /^band[ae]? \d+\b.*\(.+\)$/i;

/**
 * The step giving the map of a step: itself, else the closest one before, else after.
 * @param {Array} maps - the map of each step, null for the steps without map
 * @param {number} index - the index of a step
 * @returns {number} the index of a step with a map, -1 when no step has one
 */
export function mapStep(maps, index) {
    for (let i = index; i >= 0; i--) {
        if (maps[i]) return i;
    }
    return maps.findIndex(map => map);
}

/**
 * Move an item of a list
 * @param {Array} items - the list
 * @param {number} from - the index of the item
 * @param {number} to - its new index
 * @returns {Array} a new list, the same one when it cannot be moved
 */
export function moveItem(items, from, to) {
    if (from < 0 || to < 0 || from >= items.length || to >= items.length) {
        return items;
    }
    const moved = [...items];
    moved.splice(to, 0, ...moved.splice(from, 1));
    return moved;
}

/**
 * Read a view
 * @param {string} view - the view
 * @returns {{extent: number[], layers: ?Map<string, {style: string, opacity: number}>, baseLayer: ?string}|null}
 *          the view, null when it is not valid; layers is null when the view keeps the ones of the map
 */
export function parseView(view) {
    const parts = view.split('|').map(part => part.split(','));
    const extent = parts[0].map(Number);
    if (parts[0].length !== 4 || extent.some(value => !Number.isFinite(value)) || parts[0].includes('')) {
        return null;
    }
    let layers = null;
    if (parts[1]) {
        layers = new Map(parts[1].filter(name => name !== '').map((name, i) => [
            decodeURIComponent(name),
            {
                style: decodeURIComponent(parts[2]?.[i] ?? ''),
                opacity: parts[3]?.[i] ? parseFloat(parts[3][i]) : 1,
            },
        ]));
    }
    return { extent, layers, baseLayer: parts[4]?.[0] ? decodeURIComponent(parts[4][0]) : null };
}

/**
 * Write the current view of a map
 * @param {number[]} extent - the extent, in EPSG:4326
 * @param {object} state - the state of the map (mainLizmap.state)
 * @returns {string} the view
 */
export function writeView(extent, state) {
    const items = state.rootMapGroup.findMapLayersAndGroups().filter(item => item.checked);
    return [
        extent.map(value => value.toFixed(6)),
        items.map(item => encodeURIComponent(item.name)),
        items.map(item => encodeURIComponent(item.wmsSelectedStyleName ?? '')),
        items.map(item => item.opacity),
        [encodeURIComponent(state.baseLayers.selectedBaseLayerName ?? '')],
    ].map(part => part.join()).join('|');
}

/**
 * Apply the layers of a view to a map
 * @param {{layers: ?Map, baseLayer: ?string}} view - the view, from parseView()
 * @param {object} state - the state of the map (mainLizmap.state)
 */
export function applyLayers(view, state) {
    if (view.baseLayer && state.baseLayers.baseLayerNames.includes(view.baseLayer)) {
        state.baseLayers.selectedBaseLayerName = view.baseLayer;
    }
    if (!view.layers) {
        return;
    }
    // From the leaves to the root, as the permalink does
    const collection = state.layersAndGroupsCollection;
    for (const item of [...collection.layers, ...[...collection.groups].reverse()]) {
        const wanted = view.layers.get(item.name);
        item.checked = wanted !== undefined;
        if (!wanted) {
            continue;
        }
        // The style may have been removed from the project since
        if (item.type === 'layer' && wanted.style && item.wmsStyles.some(style => style.wmsName === wanted.style)) {
            item.wmsSelectedStyleName = wanted.style;
        }
        if (Number.isFinite(wanted.opacity)) {
            item.opacity = wanted.opacity;
        }
    }
}

/** Part of the width and of the height of a view which can be cut on each side */
const MARGIN = 0.05;

/**
 * The current view of a map
 * @param {object} mainLizmap - the main object of the map
 * @returns {string} the view
 */
export function mapView(mainLizmap) {
    const projection = mainLizmap.map.getView().getProjection();
    return writeView(mainLizmap.transformExtent(mainLizmap.extent, projection, 'EPSG:4326'), mainLizmap.state);
}

/**
 * Show a view in a map: its layers and its extent
 * @param {object} mainLizmap - the main object of the map
 * @param {string} view - the view, ignored when it is empty or not valid
 * @param {number} [duration] - the duration of the move, in milliseconds
 */
export function showView(mainLizmap, view, duration = 0) {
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
    olView.fit(extent, { duration });
}

/**
 * The entries of a symbology, without the unchecked ones
 * @param {object} symbology - the symbology of a layer or a group
 * @returns {Array<{icon: string, title: string}>} the entries
 */
function legendEntries(symbology) {
    if (!symbology.childrenCount) {
        return symbology.icon && symbology.legendOn !== false ? [{ icon: symbology.icon, title: symbology.title }] : [];
    }
    return symbology.children.flatMap(legendEntries);
}

/**
 * The legend of the visible layers of a map
 * @param {object} state - the state of the map (mainLizmap.state)
 * @returns {Array<{title: string, icon: ?string, entries: Array<{icon: string, title: string}>}>}
 *          the layers: with an icon or with entries
 */
export function visibleLegend(state) {
    const legend = [];
    for (const layer of state.layerTree.findTreeLayers()) {
        if (!layer.visibility || !layer.symbology) {
            continue;
        }
        // The bands of an orthophoto say nothing to the reader
        const entries = legendEntries(layer.symbology).filter(entry => !BAND.test(entry.title));
        if (entries.length === 1) {
            legend.push({ title: layer.wmsTitle, icon: entries[0].icon, entries: [] });
        } else if (entries.length) {
            legend.push({ title: layer.wmsTitle, icon: null, entries });
        }
    }
    return legend;
}

/**
 * Replace %1, %2… in a text
 * @param {string} text - the text
 * @param {...(string|number)} values - the values
 * @returns {string} the text with the values
 */
export function format(text, ...values) {
    return text.replace(/%(\d)/g, (match, i) => values[i - 1] ?? match);
}

/** A name of a file alone looks like the name of a site */
const FILE = /^[^/]+\.(pdf|docx?|xlsx?|pptx?|odt|ods|zip|jpe?g|png)$/i;

/**
 * The address of a web page as the server accepts it, from what was written or pasted
 * @param {string} text - the text, "https://" can be missing
 * @returns {?string} the address, null when it is not the one of a web page
 */
export function webAddress(text) {
    let url = text.trim();
    // The name of a site has a dot: "www.example.org/page"
    if (/^[^\s/:@?#]+\.[^\s/:@?#.]{2,}(:\d+)?([/?#]|$)/.test(url) && !FILE.test(url)) {
        url = `https://${url}`;
    }
    if (!/^https?:\/\/[^\s/"<>]+([/?#].*)?$/i.test(url)) {
        return null;
    }
    url = url.replace(/[\s"<>]/g, encodeURIComponent);
    return url.length > 2000 ? null : url;
}
