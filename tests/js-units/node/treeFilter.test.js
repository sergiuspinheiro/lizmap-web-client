import { expect } from 'chai';

import TreeFilter, { normalizeSearchText, treeItemTitle } from 'assets/src/modules/TreeFilter.js';
import TreeViewSettings from 'assets/src/modules/TreeViewSettings.js';

const layer = (name, title, checked = false) => ({ type: 'layer', name, checked, expanded: false, layerConfig: { title } });
const group = (name, title, children, expanded = false) => ({ type: 'group', name, expanded, children, layerConfig: { title } });

/**
 * A tree like:
 * - Endovélico: monumentos_pt (checked), endovelico_site, Editar: Endovelico_Editar
 * - Cadastro: Designação, Áreas (checked)
 * - catalog (external group): Ortofotos
 * - Relevo
 * @returns {object} the root and its items
 */
function buildTree() {
    const items = {
        monumentos: layer('monumentos_pt', 'monumentos_pt', true),
        site: layer('endovelico_site', 'endovelico_site'),
        editarLayer: layer('Endovelico_Editar', 'Endovelico_Editar'),
        designacao: layer('designacao', 'Designação'),
        areas: layer('areas', 'Áreas', true),
        orto: { type: 'ol-layer', name: 'orto', wmsTitle: 'Ortofotos', checked: false },
        relevo: layer('relevo', 'Relevo'),
    };
    items.editar = group('Editar', 'Editar', [items.editarLayer]);
    items.endovelico = group('Endovelico', 'Endovélico', [items.monumentos, items.site, items.editar]);
    items.cadastro = group('Cadastro', 'Cadastro', [items.designacao, items.areas], true);
    items.catalog = { type: 'ext-group', name: 'catalog', wmsTitle: 'Catálogo', expanded: false, children: [items.orto] };
    const root = { type: 'group', name: '', children: [items.endovelico, items.cadastro, items.catalog, items.relevo] };
    return { root, ...items };
}

describe('TreeFilter', function () {
    it('normalizeSearchText and treeItemTitle', function () {
        expect(normalizeSearchText('  Endovélico ÁREAS ')).to.be.eq('endovelico areas');
        expect(normalizeSearchText(undefined)).to.be.eq('');
        expect(treeItemTitle(layer('a', 'Title'))).to.be.eq('Title');
        expect(treeItemTitle({ name: 'n', wmsTitle: 'WMS title' })).to.be.eq('WMS title');
        expect(treeItemTitle({ name: 'n' })).to.be.eq('n');
    });

    it('Inactive filter shows everything with the state expanded', function () {
        const t = buildTree();
        const filter = new TreeFilter().apply(t.root);
        expect(filter.active).to.be.false;
        expect(filter.isShown(t.relevo)).to.be.true;
        expect(filter.isShown(t.editarLayer)).to.be.true;
        expect(filter.isExpanded(t.endovelico)).to.be.false;
        expect(filter.isExpanded(t.cadastro)).to.be.true;
    });

    it('Search a layer: its parent groups are shown and expanded', function () {
        const t = buildTree();
        const filter = new TreeFilter({ text: 'editar' }).apply(t.root);
        expect(filter.active).to.be.true;
        expect(filter.isShown(t.editarLayer)).to.be.true;
        expect(filter.isShown(t.editar)).to.be.true;
        expect(filter.isShown(t.endovelico)).to.be.true;
        expect(filter.isExpanded(t.endovelico)).to.be.true;
        expect(filter.isExpanded(t.editar)).to.be.true;
        expect(filter.isShown(t.monumentos)).to.be.false;
        expect(filter.isShown(t.cadastro)).to.be.false;
        expect(filter.isShown(t.relevo)).to.be.false;
        // The state is not changed
        expect(t.endovelico.expanded).to.be.false;
    });

    it('Search ignores the case and the accents', function () {
        const t = buildTree();
        const filter = new TreeFilter({ text: 'AREAS' }).apply(t.root);
        expect(filter.isShown(t.areas)).to.be.true;
        expect(filter.isShown(t.designacao)).to.be.false;

        const filter2 = new TreeFilter({ text: 'designação' }).apply(t.root);
        expect(filter2.isShown(t.designacao)).to.be.true;
    });

    it('Search a group: all its children are shown', function () {
        const t = buildTree();
        const filter = new TreeFilter({ text: 'endovélico' }).apply(t.root);
        expect(filter.isShown(t.endovelico)).to.be.true;
        expect(filter.isShown(t.monumentos)).to.be.true;
        expect(filter.isShown(t.site)).to.be.true;
        expect(filter.isShown(t.editar)).to.be.true;
        expect(filter.isShown(t.editarLayer)).to.be.true;
        expect(filter.isShown(t.cadastro)).to.be.false;
    });

    it('Search in the external groups', function () {
        const t = buildTree();
        const filter = new TreeFilter({ text: 'orto' }).apply(t.root);
        expect(filter.isShown(t.catalog)).to.be.true;
        expect(filter.isShown(t.orto)).to.be.true;
        expect(filter.isExpanded(t.catalog)).to.be.true;
    });

    it('Only the checked layers', function () {
        const t = buildTree();
        const filter = new TreeFilter({ onlyChecked: true }).apply(t.root);
        expect(filter.isShown(t.monumentos)).to.be.true;
        expect(filter.isShown(t.areas)).to.be.true;
        expect(filter.isShown(t.endovelico)).to.be.true;
        expect(filter.isShown(t.cadastro)).to.be.true;
        expect(filter.isShown(t.site)).to.be.false;
        expect(filter.isShown(t.editar)).to.be.false;
        expect(filter.isShown(t.catalog)).to.be.false;
        expect(filter.isShown(t.relevo)).to.be.false;

        // Combined with a search
        const filter2 = new TreeFilter({ text: 'endovelico', onlyChecked: true }).apply(t.root);
        expect(filter2.isShown(t.monumentos)).to.be.true;
        expect(filter2.isShown(t.site)).to.be.false;
        expect(filter2.isShown(t.areas)).to.be.false;
        expect(filter2.isShown(t.cadastro)).to.be.false;
    });

    it('No result', function () {
        const t = buildTree();
        const filter = new TreeFilter({ text: 'xyz' }).apply(t.root);
        expect(t.root.children.filter(item => filter.isShown(item))).to.have.length(0);
    });
});

describe('TreeViewSettings', function () {
    /**
     * A storage in memory, like localStorage
     * @returns {object} the storage
     */
    function memoryStorage() {
        const data = new Map();
        return {
            getItem: key => data.has(key) ? data.get(key) : null,
            setItem: (key, value) => data.set(key, String(value)),
            removeItem: key => data.delete(key),
        };
    }

    it('Compact display', function () {
        const storage = memoryStorage();
        const settings = new TreeViewSettings('key', storage);
        expect(settings.compact).to.be.false;
        settings.compact = true;
        expect(settings.compact).to.be.true;
        // Shared by all the maps
        expect(new TreeViewSettings('other', storage).compact).to.be.true;
        settings.compact = false;
        expect(settings.compact).to.be.false;
    });

    it('Expanded groups per map', function () {
        const storage = memoryStorage();
        const settings = new TreeViewSettings('map1', storage);
        expect(settings.expandedGroups).to.be.deep.eq({});

        settings.saveExpandedGroups([{ name: 'A', expanded: true }, { name: 'B', expanded: false }]);
        expect(settings.expandedGroups).to.be.deep.eq({ A: true, B: false });
        expect(new TreeViewSettings('map2', storage).expandedGroups).to.be.deep.eq({});

        const groups = [{ name: 'A', expanded: false }, { name: 'B', expanded: true }, { name: 'C', expanded: true }];
        settings.restoreExpandedGroups(groups);
        expect(groups.map(g => g.expanded)).to.be.deep.eq([true, false, true]);
    });

    it('Invalid or missing storage', function () {
        const storage = memoryStorage();
        storage.setItem('map1', 'not json');
        expect(new TreeViewSettings('map1', storage).expandedGroups).to.be.deep.eq({});
        storage.setItem('map1', '[1, 2]');
        expect(new TreeViewSettings('map1', storage).expandedGroups).to.be.deep.eq({});

        const broken = {
            getItem: () => { throw new Error('denied'); },
            setItem: () => { throw new Error('denied'); },
            removeItem: () => { throw new Error('denied'); },
        };
        const settings = new TreeViewSettings('map1', broken);
        const warn = console.warn;
        console.warn = () => {};
        try {
            expect(settings.compact).to.be.false;
            settings.compact = true;
            settings.saveExpandedGroups([{ name: 'A', expanded: true }]);
            expect(settings.expandedGroups).to.be.deep.eq({});
        } finally {
            console.warn = warn;
        }
    });
});
