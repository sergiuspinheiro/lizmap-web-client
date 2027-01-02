import { expect } from 'chai';
import { strFromU8, unzipSync } from 'fflate';

import { imageSize, toDocx, toOdt } from 'assets/src/modules/ReportFile.js';

const report = {
    title: 'Registos <&> "1"',
    lang: 'pt-PT',
    page: 'Página',
    blocks: [
        { type: 'title', text: 'Registos <&> "1"' },
        { type: 'heading', text: 'Por mapa' },
        { type: 'list', items: ['Um\u0001', 'Dois'] },
        { type: 'image', data: new Uint8Array([1, 2, 3]), width: 900, height: 300, alt: 'Evolução' },
        {
            type: 'table',
            columns: [{ title: 'Mapa', width: 0.5 }, { width: 0.3 }, { title: 'Registos', width: 0.2, right: true }],
            rows: [['obras', { bar: 1, color: '#257de0' }, '10'], ['pdm', { bar: 0, color: '#f47230' }, '0']],
        },
    ],
};

/**
 * Read the XML files of a document, and check that their elements are well closed
 * @param {Uint8Array} file - The document
 * @returns {{[name: string]: string}} The XML by name
 */
function readXml(file) {
    return Object.fromEntries(Object.entries(unzipSync(file)).filter(([name]) => /\.(xml|rels)$/.test(name)).map(([name, content]) => {
        const xml = strFromU8(content);
        const open = [];
        for (const [, end, tag, attributes] of xml.replace(/^<\?.*\?>/, '').matchAll(/<(\/?)([\w:-]+)((?:\s+[\w:-]+="[^"<]*")*\s*\/?)>/g)) {
            if (end) {
                expect(open.pop(), name).to.equal(tag);
            } else if (!attributes.endsWith('/')) {
                open.push(tag);
            }
        }
        expect(open, name).to.deep.equal([]);
        // Nothing else looks like an element
        expect(xml.replace(/^<\?.*\?>/, '').replace(/<\/?[\w:-]+(?:\s+[\w:-]+="[^"<]*")*\s*\/?>/g, ''), name).to.not.match(/[<>]/);
        return [name, xml];
    }));
}

describe('ReportFile', function () {
    it('keeps the images in the page', function () {
        expect(imageSize({ width: 1800, height: 600 })).to.deep.equal({ width: 17, height: 17 / 3 });
        expect(imageSize({ width: 100, height: 200, maxHeight: 5 })).to.deep.equal({ width: 2.5, height: 5 });
    });

    it('writes a DOCX whose files are all there', function () {
        const file = toDocx(report);
        const names = Object.keys(unzipSync(file));
        const xml = readXml(file);
        const text = xml['word/document.xml'];
        expect(text).to.contain('Registos &lt;&amp;&gt; &quot;1&quot;').and.to.contain('>Um<').and.not.to.contain('\u0001');
        for (const [, target] of xml['word/_rels/document.xml.rels'].matchAll(/Target="([^"]+)"/g)) {
            expect(names).to.include(`word/${target}`);
        }
        // One image by color and one by chart
        expect(names.filter(name => name.startsWith('word/media/'))).to.have.lengthOf(3);
    });

    it('writes an ODT whose type is the first file, without compression', function () {
        const file = toOdt(report);
        const names = Object.keys(unzipSync(file));
        expect(names[0]).to.equal('mimetype');
        expect(strFromU8(file.slice(38, 77))).to.equal('application/vnd.oasis.opendocument.text');
        const xml = readXml(file);
        expect(xml['content.xml']).to.contain('Registos &lt;&amp;&gt; &quot;1&quot;');
        const entries = Array.from(xml['META-INF/manifest.xml'].matchAll(/full-path="([^"]+)"/g), ([, path]) => path);
        expect(names.filter(name => !['mimetype', 'META-INF/manifest.xml'].includes(name))).to.have.members(entries.filter(name => name !== '/'));
    });
});
