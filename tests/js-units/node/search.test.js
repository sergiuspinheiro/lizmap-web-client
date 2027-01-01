import { expect } from 'chai';

import Search, { escapeHtml, highlightLabel } from 'assets/src/modules/Search.js';

describe('Search', function () {
    it('escapes the texts for HTML', function () {
        expect(escapeHtml(`<img src=x onerror="alert('1')"> & co`))
            .to.equal('&lt;img src=x onerror=&quot;alert(&#39;1&#39;)&quot;&gt; &amp; co');
        expect(escapeHtml(null)).to.equal('');
        expect(escapeHtml(12)).to.equal('12');
    });

    it('highlights the words searched', function () {
        expect(highlightLabel('Rua Direita, 12', 'direita 12'))
            .to.equal('Rua <strong class="highlight">Direita</strong>, <strong class="highlight">12</strong>');
        expect(highlightLabel('Rua', '')).to.equal('Rua');
        expect(highlightLabel('Rua (nova)', '(')).to.equal('Rua <strong class="highlight">(</strong>nova)');
    });

    it('never gives the label of a result as HTML', function () {
        const label = 'Óbidos<img src=x onerror=alert(1)>';
        expect(highlightLabel(label, 'óbidos'))
            .to.equal('<strong class="highlight">Óbidos</strong>&lt;img src=x onerror=alert(1)&gt;');
        // Also when the words searched are a part of the tag, or of an entity
        expect(highlightLabel(label, '<img')).to.not.contain('<img');
        expect(highlightLabel('A & B', 'amp')).to.equal('A &amp; B');
    });


    describe('isNominatimAutoSearchQuery', function () {

        it('accepts an address of at least 5 characters', function () {
            expect(Search.isNominatimAutoSearchQuery('Haupt')).to.be.true;
            expect(Search.isNominatimAutoSearchQuery('Webergäßle 2, Bahlingen')).to.be.true;
            expect(Search.isNominatimAutoSearchQuery('  Haupt  ')).to.be.true;
        });

        it('rejects queries shorter than 5 characters', function () {
            expect(Search.isNominatimAutoSearchQuery('')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('Ulm')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('Bonn')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('  Bonn  ')).to.be.false;
        });

        it('rejects queries made of digits only', function () {
            expect(Search.isNominatimAutoSearchQuery('81652')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('8165/2')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('8165/12')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('12 345')).to.be.false;
            expect(Search.isNominatimAutoSearchQuery('1.234-5')).to.be.false;
        });

        it('accepts queries mixing digits and letters', function () {
            expect(Search.isNominatimAutoSearchQuery('8165 Bahlingen')).to.be.true;
            expect(Search.isNominatimAutoSearchQuery('Weg 12a')).to.be.true;
        });
    });
});
