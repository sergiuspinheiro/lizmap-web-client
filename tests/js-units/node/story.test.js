import { expect } from 'chai';

import { applyLayers, format, mapStep, moveItem, parseView, visibleLegend, webAddress, writeView } from 'assets/src/modules/Story.js';

describe('Story', function () {

    it('mapStep: a step without map keeps the one before', function () {
        const maps = [null, { view: 'a' }, null, { view: 'b' }, null];
        expect(maps.map((map, i) => mapStep(maps, i))).to.deep.equal([1, 1, 1, 3, 3]);
        expect(mapStep([null], 0)).to.equal(-1);
    });

    it('moveItem', function () {
        const items = ['a', 'b', 'c'];
        expect(moveItem(items, 0, 2)).to.deep.equal(['b', 'c', 'a']);
        expect(moveItem(items, 2, 1)).to.deep.equal(['a', 'c', 'b']);
        expect(moveItem(items, 0, -1)).to.equal(items);
        expect(items).to.deep.equal(['a', 'b', 'c']);
    });

    it('format', function () {
        expect(format('%1 of %2', 1, 4)).to.equal('1 of 4');
        expect(format('100% of %1', '$&')).to.equal('100% of $&');
    });

    it('webAddress: completes what is pasted', function () {
        expect(webAddress(' https://example.org/a?b=1&c=2#d ')).to.equal('https://example.org/a?b=1&c=2#d');
        expect(webAddress('HTTP://example.org')).to.equal('HTTP://example.org');
        expect(webAddress('www.example.org/law.pdf')).to.equal('https://www.example.org/law.pdf');
        expect(webAddress('example.org:8080?a=1')).to.equal('https://example.org:8080?a=1');
        expect(webAddress('https://example.org/my "law".pdf')).to.equal('https://example.org/my%20%22law%22.pdf');
    });

    it('webAddress: refuses what is not a web page', function () {
        for (const text of [
            '', 'The regulation', 'https://The regulation', 'https://', 'regulation.pdf', 'C:\\law.pdf', 'file:///C:/law.pdf',
            'someone@example.org', 'mailto:someone@example.org', 'javascript:alert(1)', '/index.php', 'https://a.org/' + 'a'.repeat(2000),
        ]) {
            expect(webAddress(text), text).to.equal(null);
        }
    });

    it('parseView', function () {
        const view = parseView('-9.3,39.2,-9,39.4|A%2C%20b,C|default,|0.5,1|OSM%201');
        expect(view.extent).to.deep.equal([-9.3, 39.2, -9, 39.4]);
        expect([...view.layers]).to.deep.equal([
            ['A, b', { style: 'default', opacity: 0.5 }],
            ['C', { style: '', opacity: 1 }],
        ]);
        expect(view.baseLayer).to.equal('OSM 1');
        // Without layers, the ones of the map are kept
        expect(parseView('1,2,3,4').layers).to.equal(null);
        for (const invalid of ['', 'permalink=1', '1,2,3', '1,2,,4', '1,2,a,4']) {
            expect(parseView(invalid), invalid).to.equal(null);
        }
    });

    const state = () => {
        const group = { name: 'Group', type: 'group', checked: true, opacity: 1 };
        const a = {
            name: 'A, b', type: 'layer', checked: true, opacity: 0.5, wmsSelectedStyleName: 'red',
            wmsStyles: [{ wmsName: 'red' }, { wmsName: 'blue' }],
        };
        const c = { name: 'C', type: 'layer', checked: false, opacity: 1, wmsSelectedStyleName: '', wmsStyles: [{ wmsName: '' }] };
        return {
            rootMapGroup: { findMapLayersAndGroups: () => [group, a, c] },
            layersAndGroupsCollection: { layers: [a, c], groups: [group] },
            baseLayers: { selectedBaseLayerName: 'OSM', baseLayerNames: ['OSM', 'Photo'] },
        };
    };

    it('writeView, read again by applyLayers', function () {
        const view = writeView([-9.3, 39.2, -9, 39.4], state());
        expect(view).to.equal('-9.300000,39.200000,-9.000000,39.400000|Group,A%2C%20b|,red|1,0.5|OSM');

        const other = state();
        const [a, c] = other.layersAndGroupsCollection.layers;
        Object.assign(a, { checked: false, opacity: 1, wmsSelectedStyleName: 'blue' });
        c.checked = true;
        other.baseLayers.selectedBaseLayerName = 'Photo';
        applyLayers(parseView(view), other);
        expect(writeView([-9.3, 39.2, -9, 39.4], other)).to.equal(view);
    });

    it('applyLayers ignores what the project does not have any more', function () {
        const map = state();
        applyLayers(parseView('1,2,3,4|A%2C%20b,Removed|green,default|1,1|Removed'), map);
        expect(map.layersAndGroupsCollection.layers[0].wmsSelectedStyleName).to.equal('red');
        expect(map.layersAndGroupsCollection.groups[0].checked).to.equal(false);
        expect(map.baseLayers.selectedBaseLayerName).to.equal('OSM');
    });

    it('visibleLegend', function () {
        const icon = (title, legendOn) => ({ icon: title + '.png', title, legendOn });
        const layers = [
            { wmsTitle: 'Limit', visibility: true, symbology: icon('Limit') },
            { wmsTitle: 'Hidden', visibility: false, symbology: icon('Hidden') },
            { wmsTitle: 'Loading', visibility: true, symbology: null },
            { wmsTitle: 'Zones', visibility: true, symbology: { childrenCount: 3, children: [icon('x', true), icon('y', false), icon('z', true)] } },
            { wmsTitle: 'Photo', visibility: true, symbology: { childrenCount: 2, children: [icon('Band 1 (Red)'), icon('Band 2 (Green)')] } },
        ];
        expect(visibleLegend({ layerTree: { findTreeLayers: () => layers } })).to.deep.equal([
            { title: 'Limit', icon: 'Limit.png', entries: [] },
            { title: 'Zones', icon: null, entries: [{ icon: 'x.png', title: 'x' }, { icon: 'z.png', title: 'z' }] },
        ]);
    });
});
