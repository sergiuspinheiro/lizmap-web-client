import { expect } from 'chai';

import {
    circleAround, groupLayers, parseCoordinates, placeFromHash, placeToHash, readPlaces, wktCentre,
} from 'assets/src/modules/SiteInfo.js';

describe('SiteInfo', function () {
    it('reads coordinates typed as latitude, longitude', function () {
        expect(parseCoordinates('39.36, -9.15')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates(' 39.36 -9.15 ')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates('39,36 -9,15')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates('39,36; -9,15')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates('39,-9')).to.deep.equal([-9, 39]);
    });

    it('does not take an address for coordinates', function () {
        expect(parseCoordinates('Rua Direita 12')).to.be.null;
        expect(parseCoordinates('2510-089')).to.be.null;
        expect(parseCoordinates('95, 10')).to.be.null;
        expect(parseCoordinates('')).to.be.null;
    });

    it('keeps the place in the address of the page', function () {
        expect(placeFromHash(placeToHash([-9.15, 39.36]))).to.deep.equal([-9.15, 39.36]);
        expect(placeFromHash('#siteinfo')).to.be.null;
        expect(placeFromHash('#-9.15,99')).to.be.null;
        expect(placeFromHash('')).to.be.null;
    });

    it('gives the centre of a geometry', function () {
        expect(wktCentre('POINT(1.5 -2)')).to.deep.equal([1.5, -2]);
        expect(wktCentre('POLYGON((0 0,10 0,10 4,0 4,0 0))')).to.deep.equal([5, 2]);
        expect(wktCentre('LINESTRING Z (0 0 100,2 2 200)')).to.deep.equal([1, 1]);
        expect(wktCentre('POINT EMPTY')).to.be.null;
    });

    it('reads the places of the search services', function () {
        expect(readPlaces('nominatim', [{ display_name: 'Óbidos', lon: '-9.157', lat: '39.36' }, { display_name: 'x' }]))
            .to.deep.equal([{ label: 'Óbidos', coordinates: [-9.157, 39.36], projection: 'EPSG:4326' }]);
        expect(readPlaces('lizmapFts', { a: { srid: 'EPSG:3763', features: [{ label: 'Lote 1', geometry: 'POINT(1 2)' }] } }))
            .to.deep.equal([{ label: 'Lote 1', coordinates: [1, 2], projection: 'EPSG:3763' }]);
        expect(readPlaces('nominatim', { error: 'x' })).to.deep.equal([]);
        expect(readPlaces('lizmapFts', [])).to.deep.equal([]);
    });

    it('never says that a layer does not apply when it was not checked', function () {
        const groups = groupLayers([{ status: 'applies' }, { status: 'absent' }, { status: 'unchecked' }, { status: 'other' }, {}]);
        expect(groups.applies).to.have.length(1);
        expect(groups.absent).to.have.length(1);
        expect(groups.unchecked).to.have.length(3);
    });

    it('draws a circle around a place', function () {
        const circle = circleAround([-9.15, 39.36], 1000);
        expect(circle[0]).to.deep.equal(circle[circle.length - 1]);
        const metres = 111320;
        for (const [lon, lat] of circle) {
            const distance = Math.hypot((lon + 9.15) * metres * Math.cos(39.36 * Math.PI / 180), (lat - 39.36) * metres);
            expect(distance).to.be.closeTo(1000, 0.01);
        }
    });
});
