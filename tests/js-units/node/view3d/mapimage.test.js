import { expect } from 'chai';

import { mapImageUrl } from 'assets/src/modules/view3d/MapImage.js';

const layer = (order, params, visibility = true) => ({
    layerOrder: order,
    visibility,
    wmsParameters: params,
    calculateTotalOpacity: () => 1,
});
const group = layers => ({ findExplodedMapLayers: () => layers });

describe('3D view: image of the map', function () {
    it('asks for the visible layers, with their styles and filters', function () {
        const url = mapImageUrl('http://localhost/service?project=a', 'EPSG:3763', null, group([
            layer(0, { LAYERS: 'top', STYLES: 's' }),
            layer(1, { LAYERS: 'a&b', STYLES: '', FILTERTOKEN: 'xyz' }),
            layer(2, { LAYERS: 'hidden', STYLES: '' }, false),
        ]));
        expect(url).to.match(/&BBOX=\{minx\},\{miny\},\{maxx\},\{maxy\}&WIDTH=\{width\}&HEIGHT=\{height\}$/);
        const params = new URL(url).searchParams;
        expect(params.get('LAYERS')).to.equal('a&b,top');
        expect(params.get('STYLES')).to.equal(',s');
        expect(params.get('OPACITIES')).to.equal('255,255');
        expect(params.get('FILTERTOKEN')).to.equal('xyz');
        expect(params.get('SRS')).to.equal('EPSG:3763');
        expect(params.get('project')).to.equal('a');
    });

    it('asks for nothing without visible layers', function () {
        expect(mapImageUrl('http://localhost/service', 'EPSG:3763', null, group([]))).to.equal(null);
    });
});
