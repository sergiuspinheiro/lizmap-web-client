import { expect } from 'chai';

import { escapeHtml, highlightLabel } from 'assets/src/modules/Search.js';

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
});
