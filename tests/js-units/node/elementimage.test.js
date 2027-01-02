import { expect } from 'chai';

import { fileName } from 'assets/src/modules/ElementImage.js';

describe('ElementImage', function () {
    it('makes the name of the file', function () {
        expect(fileName('De onde vêm as visitas')).to.equal('de-onde-vem-as-visitas');
        expect(fileName('Évolution / «mois»')).to.equal('evolution-mois');
    });
});
