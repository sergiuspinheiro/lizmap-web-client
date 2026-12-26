import { expect } from 'chai';
import {
    computeSnapPoints, snapCandidateLayers, SnapModes, tracePath,
    snapLayerFilter, externalSnapFeatures, isFeatureDrawn,
} from 'assets/src/modules/SnapTargets.js';
import { Feature } from 'ol';
import { Point } from 'ol/geom.js';
import { Vector as VectorSource } from 'ol/source.js';
import { Vector as VectorLayer } from 'ol/layer.js';
import { Style } from 'ol/style.js';

const feature = (geometry) => ({ type: 'Feature', properties: {}, geometry: geometry });

describe('SnapTargets', function () {

    it('Modes', function () {
        expect(SnapModes).to.deep.equal(['vertices', 'segments', 'midpoints', 'intersections', 'tracing']);
    });

    it('Vertices and midpoints', function () {
        const features = [
            feature({ type: 'LineString', coordinates: [[0, 0], [10, 0], [10, 10]] }),
            feature({ type: 'Point', coordinates: [5, 5] }),
        ];
        const points = computeSnapPoints(features, { vertices: true, midpoints: true, intersections: false });
        expect(points.vertices).to.deep.equal([[5, 5], [0, 0], [10, 0], [10, 10]]);
        expect(points.midpoints).to.deep.equal([[5, 0], [10, 5]]);
        expect(points.intersections).to.have.length(0);

        const none = computeSnapPoints(features, { vertices: false, midpoints: false, intersections: false });
        expect(none.vertices).to.have.length(0);
        expect(none.midpoints).to.have.length(0);
    });

    it('Intersections', function () {
        const features = [
            // a cross
            feature({ type: 'LineString', coordinates: [[0, 0], [10, 10]] }),
            feature({ type: 'LineString', coordinates: [[0, 10], [10, 0]] }),
            // a polygon crossed by a line
            feature({ type: 'Polygon', coordinates: [[[20, 0], [30, 0], [30, 10], [20, 10], [20, 0]]] }),
            feature({ type: 'LineString', coordinates: [[15, 5], [35, 5]] }),
        ];
        const points = computeSnapPoints(features, { vertices: false, midpoints: false, intersections: true });
        const sorted = points.intersections
            .map(p => [Math.round(p[0] * 1000) / 1000, Math.round(p[1] * 1000) / 1000])
            .sort((a, b) => a[0] - b[0]);
        expect(sorted).to.deep.equal([[5, 5], [20, 5], [30, 5]]);
    });

    it('Shared vertices are not intersections', function () {
        const features = [
            feature({ type: 'LineString', coordinates: [[0, 0], [10, 0], [10, 10]] }),
            feature({ type: 'MultiPolygon', coordinates: [[[[0, 0], [-1, 0], [-1, -1], [0, 0]]]] }),
        ];
        const points = computeSnapPoints(features, { vertices: false, midpoints: false, intersections: true });
        expect(points.intersections).to.have.length(0);
    });

    it('A line ending on a segment', function () {
        const features = [
            feature({ type: 'LineString', coordinates: [[0, 0], [10, 0]] }),
            feature({ type: 'LineString', coordinates: [[5, 5], [5, 0]] }),
        ];
        const points = computeSnapPoints(features, { vertices: false, midpoints: false, intersections: true });
        expect(points.intersections).to.deep.equal([[5, 0]]);
    });

    it('Candidate layers', function () {
        const lizmap3 = {
            config: {
                layers: {
                    'roads': { id: 'roads_id', title: 'Roads', geometryType: 'line' },
                    'table': { id: 'table_id', title: 'Table', geometryType: 'none' },
                    'buildings': { id: 'buildings_id', title: 'Buildings', geometryType: 'polygon' },
                },
            },
            getNameByTypeName: (typeName) => typeName,
        };
        const layers = snapCandidateLayers(lizmap3, [
            { Name: 'roads' }, { Name: 'table' }, { Name: 'buildings' }, { Name: 'unknown' },
        ]);
        expect(layers.map(l => l.id)).to.deep.equal(['buildings_id', 'roads_id']);
    });
});

describe('SnapTargets tracing', function () {
    const line = feature({ type: 'LineString', coordinates: [[0, 0], [10, 0], [10, 10], [20, 10], [20, 20]] });
    const square = feature({ type: 'Polygon', coordinates: [[[100, 0], [110, 0], [110, 10], [100, 10], [100, 0]]] });

    it('Follows a line forward and backward', function () {
        expect(tracePath([line], [0, 0], [20, 10], 0.1)).to.deep.equal([[10, 0], [10, 10]]);
        expect(tracePath([line], [20, 10], [0, 0], 0.1)).to.deep.equal([[10, 10], [10, 0]]);
        // from the middle of segments
        expect(tracePath([line], [5, 0], [15, 10], 0.1)).to.deep.equal([[10, 0], [10, 10]]);
        // consecutive vertices: nothing to insert
        expect(tracePath([line], [10, 0], [10, 10], 0.1)).to.deep.equal([]);
    });

    it('Takes the shorter way around a polygon', function () {
        // from (100,0) to (100,10): direct way is the left side, nothing between
        expect(tracePath([square], [100, 0], [100, 10], 0.1)).to.deep.equal([]);
        // from (105,0) to (100,5): through the corner (100,0)
        expect(tracePath([square], [105, 0], [100, 5], 0.1)).to.deep.equal([[100, 0]]);
        // from (100,5) to (105,0): through the corner (100,0)
        expect(tracePath([square], [100, 5], [105, 0], 0.1)).to.deep.equal([[100, 0]]);
        // from (105,0) to (110,5): through (110,0)
        expect(tracePath([square], [105, 0], [110, 5], 0.1)).to.deep.equal([[110, 0]]);
        // from (105,0) to (105,10): two corners, either way
        expect(tracePath([square], [105, 0], [105, 10], 0.1)).to.have.length(2);
    });

    it('Nothing when the points are not on the same line', function () {
        expect(tracePath([line, square], [0, 0], [100, 0], 0.1)).to.deep.equal([]);
        expect(tracePath([line], [0, 5], [20, 10], 0.1)).to.deep.equal([]);
    });
});

describe('SnapTargets: only the features drawn on the map', function () {
    it('snapLayerFilter combines the layer filters and the checked legend categories', function () {
        expect(snapLayerFilter({}, 'roads', null)).to.be.null;
        expect(snapLayerFilter({ request_params: { filter: 'roads:"id" > 2' } }, 'roads', null))
            .to.equal('"id" > 2');
        const itemState = {
            expressionFilter: '"type" = \'a\'',
            symbology: { expressionFilter: '( "class" = \'PAREDES\' )' },
        };
        expect(snapLayerFilter({ request_params: { exp_filter: '"type" = \'a\'' } }, 'roads', itemState))
            .to.equal('( "type" = \'a\' ) AND ( ( "class" = \'PAREDES\' ) )');
        expect(snapLayerFilter({}, 'roads', { expressionFilter: null, symbology: {} })).to.be.null;
    });

    it('externalSnapFeatures leaves out the features hidden by the style', function () {
        const source = new VectorSource();
        source.addFeatures([
            new Feature({ geometry: new Point([0, 0]), Layer: 'PAREDES' }),
            new Feature({ geometry: new Point([1, 1]), Layer: 'MUROS' }),
            new Feature({ geometry: new Point([2, 2]), Layer: 'PTZ' }),
        ]);
        const style = new Style();
        const olLayer = new VectorLayer({
            source,
            style: feature => (feature.get('Layer') === 'PAREDES' ? style : undefined),
        });
        const features = externalSnapFeatures({ olLayer }, null);
        expect(features).to.have.length(1);
        expect(features[0].properties.Layer).to.equal('PAREDES');
        expect(externalSnapFeatures({ olLayer: new VectorLayer({ source }) }, null)).to.have.length(3);
    });

    it('isFeatureDrawn reads the style of the feature first', function () {
        const feature = new Feature({ geometry: new Point([0, 0]) });
        const hidden = new VectorLayer({ style: () => [] });
        expect(isFeatureDrawn(feature, hidden)).to.be.false;
        feature.setStyle(new Style());
        expect(isFeatureDrawn(feature, hidden)).to.be.true;
        expect(isFeatureDrawn(new Feature(), null)).to.be.true;
    });
});
