import { expect } from 'chai';

import {
    circleAround, groupLayers, parseCoordinates, placeFromHash, parseTm06, placeToHash, readPlaces, wktCentre,
} from 'assets/src/modules/SiteInfo.js';

const PROJ_PLACE = [-87642.45, -33731.21];

describe('SiteInfo', function () {
    it('reads coordinates typed as latitude, longitude', function () {
        expect(parseCoordinates('39.36, -9.15')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates(' 39.36 -9.15 ')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates('39,36 -9,15')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates('39,36; -9,15')).to.deep.equal([-9.15, 39.36]);
        expect(parseCoordinates('39,-9')).to.deep.equal([-9, 39]);
    });

    it('reads degrees with their hemisphere', function () {
        for (const text of ['39°21\'36"N 9°9\'00"W', '39º 21\' 36" N, 9º 9\' O', '39 21 36 N 9 9 0 W', '39.36N, 9.15W', '39,36° N; 9,15° O', '39.36 N 9.15 W', '39°21.6\'N 9°9\'W']) {
            const place = parseCoordinates(text);
            expect(place, text).to.not.be.null;
            expect(place[0], text).to.be.closeTo(-9.15, 1e-9);
            expect(place[1], text).to.be.closeTo(39.36, 1e-9);
        }
        expect(parseCoordinates('39°61\'00"N 9°9\'00"W')).to.be.null;
    });

    it('reads PT-TM06 coordinates', function () {
        // Computed with PROJ
        const [x, y] = PROJ_PLACE;
        for (const text of [`${x}, ${y}`, `${x} ${y}`, `${x};${y}`, `${x}`.replace('.', ',') + ' ' + `${y}`.replace('.', ','),
            `X: ${x} Y: ${y}`, `M=${x} m, P=${y} m`, `PT-TM06 ${x} ${y}`, `${x}, ${y}`.replaceAll('-', '−'), '-87 642,45; -33 731,21']) {
            const place = parseCoordinates(text);
            expect(place, text).to.not.be.null;
            expect(place[0], text).to.be.closeTo(-9.15, 1e-6);
            expect(place[1], text).to.be.closeTo(39.36, 1e-6);
        }
        // The letters allow the places near the origin
        expect(parseTm06('X 0 Y 0')[1]).to.be.closeTo(39.668258, 1e-6);
        expect(parseTm06('0 0')).to.be.null;
        // Out of mainland Portugal
        expect(parseTm06('-487654, -34567')).to.be.null;
        expect(parseTm06('39.36, -9.15')).to.be.null;
    });

    it('does not take an address for coordinates', function () {
        expect(parseCoordinates('Rua Direita 12')).to.be.null;
        expect(parseCoordinates('2510-089')).to.be.null;
        expect(parseCoordinates('95, 10')).to.be.null;
        expect(parseCoordinates('artigo 1234 2345')).to.be.null;
        expect(parseCoordinates('1234, 12')).to.be.null;
        expect(parseCoordinates('Rua 25 N 9 E')).to.be.null;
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
