import { expect } from 'chai';

import { canBeAddress, isUnified, readGroups, splitLabel } from 'assets/src/modules/UnifiedSearch.js';

describe('UnifiedSearch', function () {
    it('is used when the module is enabled', function () {
        const places = { type: 'PlaceSearch', service: 'lizmapPlaceSearch', url: '/places' };
        expect(isUnified([places])).to.be.true;
        expect(isUnified([{ type: 'externalSearch', service: 'nominatim', url: '/osm' }, places])).to.be.true;
        // A search added by another module
        expect(isUnified([{ type: 'Fts', service: 'other', url: '/other' }, places])).to.be.true;
        expect(isUnified([{ type: 'externalSearch', service: 'google' }, places])).to.be.false;
        expect(isUnified([{ type: 'externalSearch', service: 'nominatim', url: '/osm' }])).to.be.false;
        expect(isUnified([])).to.be.false;
    });

    it('sends only the addresses to the geocoder', function () {
        for (const text of ['Rua Direita 12', 'Óbidos', '2510-089 Óbidos', 'Artilharia 1', 'Rua do Artigo']) {
            expect(canBeAddress(text), text).to.be.true;
        }
        for (const text of ['39.36, -9.15', '-87654 -34567', '39.36N 9.15W', 'artigo 123', 'Art. 12 secção B', 'prédio 4', 'secção C', 'AAA 001 654 171', 'nic AAA001654171', '1234']) {
            expect(canBeAddress(text), text).to.be.false;
        }
    });

    it('highlights the words searched, whatever they are', function () {
        expect(splitLabel('Rua Direita, 12', 'direita 12')).to.deep.equal(['Rua ', 'Direita', ', ', '12', '']);
        expect(splitLabel('Rua (nova)', '(')).to.deep.equal(['Rua ', '(', 'nova)']);
        expect(splitLabel('Rua', ' ')).to.deep.equal(['Rua']);
    });

    it('reads the answers of the services', function () {
        const [osm] = readGroups('nominatim', [
            { display_name: 'Óbidos', lon: '-9.157', lat: '39.36', boundingbox: ['39.35', '39.37', '-9.17', '-9.14'] },
            { display_name: 'No place' },
        ]);
        expect(osm.places).to.deep.equal([{ label: 'Óbidos', wkt: 'POINT(-9.157 39.36)', bbox: [-9.17, 39.35, -9.14, 39.37] }]);
        expect(readGroups('nominatim', [])).to.deep.equal([]);
        expect(readGroups('nominatim', null)).to.deep.equal([]);

        const groups = readGroups('lizmapPlaceSearch', {
            parcels: { search_name: 'Parcels', srid: 'EPSG:4326', more: true, failed: false, features: [{ label: 'Artigo 12', geometry: 'POINT(1 2)' }] },
            addresses: { search_name: 'Addresses', srid: 'EPSG:4326', failed: true, features: [] },
        });
        expect(groups).to.have.length(2);
        expect(groups[0].more).to.be.true;
        expect(groups[0].places).to.deep.equal([{ label: 'Artigo 12', wkt: 'POINT(1 2)', bbox: null }]);
        expect(groups[1].failed).to.be.true;
        // lizmap_search gives an empty array without results
        expect(readGroups('lizmapFts', [])).to.deep.equal([]);
    });
});
