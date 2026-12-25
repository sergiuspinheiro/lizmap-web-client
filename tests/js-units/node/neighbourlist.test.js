import { expect } from 'chai';

import { DEFAULT_COLUMNS, featureIds, listColumns, neighbourTable } from 'assets/src/modules/NeighbourList.js';
import { toCsv } from 'assets/src/modules/utils/Csv.js';

const fields = ['a', 'b', 'c', 'd', 'e', 'f', 'g'].map(name => ({ name, alias: name.toUpperCase() }));

describe('NeighbourList', function () {
    it('Columns', function () {
        expect(listColumns(fields)).to.have.length(DEFAULT_COLUMNS);
        // The columns chosen before are kept, in the order of the layer
        expect(listColumns(fields, ['g', 'b', 'other'])).to.be.deep.eq(['b', 'g']);
        // Another layer: none of them
        expect(listColumns(fields, ['other'])).to.have.length(DEFAULT_COLUMNS);
        expect(listColumns([], ['a'])).to.be.deep.eq([]);
    });

    it('One row by neighbour, without the starting parcel', function () {
        const table = neighbourTable({
            fields,
            features: [
                { own: true, distance: 0, properties: { a: 'start' } },
                { own: false, distance: 0, properties: { a: 'x', b: null } },
                { own: false, distance: 12.3, properties: { a: 'y', b: 5 } },
            ],
        }, ['b', 'a'], 'Distance');
        expect(table.header).to.be.deep.eq(['A', 'B', 'Distance']);
        expect(table.rows).to.be.deep.eq([['x', '', 0], ['y', 5, 12.3]]);
    });

    it('Features selected', function () {
        expect(featureIds('parcels', ['1', '7'])).to.be.eq('parcels.1,parcels.7');
    });
});

describe('Csv', function () {
    it('Quotes, formulas and numbers', function () {
        expect(toCsv([['a"b', '=1+1', -5, null], ['@x', '-3', 0, 'é']]))
            .to.be.eq('\ufeff"a""b";"\'=1+1";"-5";""\r\n"\'@x";"\'-3";"0";"é"');
    });
});
