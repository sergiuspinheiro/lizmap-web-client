{* The layers and the fields of a module chosen in the lists of a map, over the fields of the form *}
<div id="module-layers" class="module-layers" data-options="{$layersJson|eschtml}" hidden></div>
<script>
{literal}
// The fields of the form come after the list
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('module-layers');
    const options = JSON.parse(root.dataset.options);
    const {texts, kinds, maps} = options;
    if (maps.length === 0) {
        return;
    }
    const field = name => root.closest('form').querySelector('[name="' + name + '"]');
    const mapsInput = field(options.control);
    const parsed = JSON.parse(mapsInput.value || '{}');
    const own = Array.isArray(parsed) ? {} : parsed;
    const split = value => value.split(/[,;]/).map(item => item.trim()).filter(item => item !== '');
    const create = (tag, className = '', text = '') => {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;
        return element;
    };
    const labelled = (type, text) => {
        const label = create('label', 'd-block');
        const input = create('input', 'form-check-input');
        input.type = type;
        label.append(input, ' ', text);
        return {label, input};
    };
    const replace = (text, values) => Object.entries(values).reduce((result, [key, value]) => result.replace('{' + key + '}', () => value), text);
    const get = async (url, params) => {
        const response = await fetch(url + (url.includes('?') ? '&' : '?') + new URLSearchParams(params));
        if (!response.ok) {
            throw new Error(response.status);
        }
        return response.json();
    };

    // The fields of the form stay there: they are what is saved
    for (const name of [options.control, ...kinds.flatMap(kind => [kind.layer, kind.fields])]) {
        const row = name ? field(name).closest('tr') : null;
        if (row) {
            row.hidden = true;
        }
    }
    root.hidden = false;

    const mapRow = create('div', 'module-layers-map');
    const mapLabel = create('label', 'fw-bold', texts.map);
    mapLabel.htmlFor = 'module-layers-map';
    const mapSelect = create('select', 'form-select');
    mapSelect.id = 'module-layers-map';
    for (const map of maps) {
        mapSelect.append(new Option(map.title, map.id));
    }
    mapRow.append(mapLabel, mapSelect);
    const scope = labelled('checkbox', texts.only);
    const scopeHelp = create('div', 'form-text');
    scopeHelp.setAttribute('role', 'status');
    const blocks = create('div');
    root.append(mapRow, scope.label, scopeHelp, blocks);

    const current = () => mapSelect.value;
    // A map can also have settings which are not layers
    const isOwn = (map = current()) => kinds.some(kind => kind.key in (own[map] ?? {}));
    const common = kind => ({layer: field(kind.layer).value.trim(), fields: kind.fields ? split(field(kind.fields).value) : []});
    const chosen = kind => {
        const settings = own[current()];
        return settings && kind.key in settings
            ? {layer: settings[kind.key], fields: kind.fields ? split(settings[kind.key + 'Fields'] ?? '') : []} : common(kind);
    };
    const store = () => {
        mapsInput.value = JSON.stringify(own);
        for (const option of mapSelect.options) {
            const title = maps.find(map => map.id === option.value).title;
            option.text = isOwn(option.value) ? title + ' — ' + texts.own : title;
        }
    };
    const set = (kind, layer, fields) => {
        if (isOwn()) {
            own[current()][kind.key] = layer;
            if (kind.fields) {
                own[current()][kind.key + 'Fields'] = fields.join(',');
            }
        } else {
            field(kind.layer).value = layer;
            if (kind.fields) {
                field(kind.fields).value = fields.join(', ');
            }
        }
        store();
    };
    // The layers common to the maps which are not in this one
    let absents = {};
    const setOwn = on => {
        if (on) {
            const settings = own[current()] ?? {};
            for (const kind of kinds) {
                const {layer, fields} = absents[kind.key] ? {layer: '', fields: []} : chosen(kind);
                settings[kind.key] = layer;
                if (kind.fields) {
                    settings[kind.key + 'Fields'] = fields.join(',');
                }
            }
            own[current()] = settings;
        } else {
            for (const kind of kinds) {
                delete own[current()]?.[kind.key];
                delete own[current()]?.[kind.key + 'Fields'];
            }
        }
        store();
    };
    const showScope = absent => {
        scope.input.checked = isOwn();
        scopeHelp.textContent = isOwn() ? texts.onlyOn : absent ? replace(texts.absent, {layer: absent}) : texts.onlyOff;
    };

    let turn = 0;

    const showFields = async (kind, body, layer) => {
        const mine = turn;
        body.replaceChildren();
        if (layer === '' || !kind.fields) {
            return;
        }
        body.append(create('p', 'form-text', texts.loading));
        let list;
        try {
            list = await get(options.fieldsUrl, {map: current(), kind: kind.kind, layer});
        } catch {
            list = null;
        }
        if (mine !== turn || body.dataset.layer !== layer) {
            return;
        }
        body.replaceChildren();
        if (!list) {
            body.append(create('p', 'text-danger', texts.failed));
            return;
        }
        let {fields} = chosen(kind);
        if (fields.length === 0) {
            fields = list.filter(item => item.suggested).map(item => item.name);
            set(kind, layer, fields);
        }
        const gone = fields.filter(name => !list.some(item => item.name === name));
        const group = create('fieldset');
        group.append(create('legend', '', texts.fields));
        const warning = create('p', 'text-danger');
        warning.setAttribute('role', 'status');
        const boxes = [];
        const update = () => {
            const ticked = boxes.filter(box => box.checked).map(box => box.value);
            // The order already saved is the one of the results
            fields = [...fields.filter(name => ticked.includes(name)), ...ticked.filter(name => !fields.includes(name))];
            set(kind, layer, fields);
            const personal = list.filter(item => item.personal && ticked.includes(item.name)).map(item => item.alias);
            warning.textContent = ticked.length === 0 ? texts.nofield
                : personal.length ? replace(texts.personalChosen, {fields: personal.join(', ')}) : '';
        };
        for (const item of [...list, ...gone.map(name => ({name, alias: name, example: '', gone: true}))]) {
            const {label, input} = labelled('checkbox', item.alias === item.name ? item.name : item.alias + ' (' + item.name + ')');
            input.value = item.name;
            input.checked = fields.includes(item.name);
            input.addEventListener('change', update);
            boxes.push(input);
            const note = item.gone ? texts.gone : item.personal ? texts.personal : item.example ? replace(texts.example, {value: item.example}) : '';
            if (note) {
                label.append(' ', create('span', item.gone ? 'text-danger' : 'form-text', note));
            }
            group.append(label);
        }
        const personal = list.filter(item => item.personal && fields.includes(item.name)).map(item => item.alias);
        if (personal.length || fields.length === 0) {
            warning.textContent = personal.length ? replace(texts.personalChosen, {fields: personal.join(', ')}) : texts.nofield;
        }

        // Try the search before it is saved
        const row = create('div', 'module-layers-try');
        const input = create('input', 'form-control');
        input.type = 'search';
        input.placeholder = kind.example;
        input.setAttribute('aria-label', texts.try + ': ' + kind.label);
        const button = create('button', 'btn btn-outline-secondary', texts.try);
        button.type = 'button';
        row.append(input, button);
        const results = create('div');
        results.setAttribute('role', 'status');
        const search = async () => {
            const query = input.value.trim();
            if (query === '' || fields.length === 0) {
                return;
            }
            button.disabled = true;
            results.textContent = texts.loading;
            try {
                const answer = await get(options.searchUrl, {map: current(), kind: kind.kind, layer, fields: fields.join(','), query});
                const items = create('ul');
                items.append(...answer.labels.map(text => create('li', '', text)));
                results.replaceChildren(create('p', 'form-text', !answer.searched ? kind.notsearched
                    : replace(answer.labels.length ? texts.found : texts.nothing, {count: answer.labels.length + (answer.more ? '+' : ''), time: answer.time})), items);
            } catch {
                results.replaceChildren(create('p', 'text-danger', texts.failed));
            }
            button.disabled = false;
        };
        button.addEventListener('click', search);
        input.addEventListener('keydown', event => {
            // Enter would save the whole form
            if (event.key === 'Enter') {
                event.preventDefault();
                search();
            }
        });
        body.append(group, warning, row, results);
    };

    const showKind = async (kind, block) => {
        const mine = turn;
        let layers;
        try {
            layers = await get(options.layersUrl, {map: current(), kind: kind.kind});
        } catch {
            layers = null;
        }
        if (mine !== turn) {
            return '';
        }
        if (!layers) {
            block.replaceChildren(create('p', 'text-danger', texts.failed));
            return '';
        }
        const {layer} = chosen(kind);
        const label = create('label', 'fw-bold', kind.label);
        const select = create('select', 'form-select');
        select.id = 'module-layers-' + kind.kind;
        label.htmlFor = select.id;
        const inherited = kind.inherited ? kind.inherited[current()] || kind.inherited[''] : '';
        select.append(new Option(inherited ? replace(texts.inherited, {layer: inherited}) : texts.none, ''));
        for (const item of layers) {
            const option = new Option(item.title + (item.reason ? ' — ' + texts['reason.' + item.reason] : item.suggested ? ' — ' + texts.suggested : ''), item.name);
            option.disabled = item.reason !== '' && item.name !== layer;
            select.append(option);
        }
        const absent = layer !== '' && !layers.some(item => item.name === layer) ? layer : '';
        absents[kind.key] = absent !== '' && !isOwn();
        if (absent && isOwn()) {
            select.append(new Option(absent + ' — ' + texts.gone, absent));
        }
        select.value = absent && !isOwn() ? '' : layer;
        const body = create('div');
        body.dataset.layer = select.value;
        select.addEventListener('change', () => {
            // The layer common to the maps is not in this one: another choice is only for this map
            if (absents[kind.key] && !isOwn()) {
                setOwn(true);
                showScope('');
            }
            body.dataset.layer = select.value;
            set(kind, select.value, []);
            showFields(kind, body, select.value);
        });
        block.replaceChildren(label, select, body);
        showFields(kind, body, select.value);
        return absent;
    };

    const show = async () => {
        ++turn;
        absents = {};
        const mine = turn;
        showScope('');
        blocks.replaceChildren();
        const map = current();
        root.dispatchEvent(new CustomEvent('mapchange', {detail: {
            map,
            value: own[map]?.planSheets ?? '',
            set: value => {
                own[map] = {...own[map], planSheets: value};
                if (value === '') {
                    delete own[map].planSheets;
                }
                store();
            },
        }}));
        const names = await Promise.all(kinds.map(kind => {
            const block = create('div', 'module-layers-kind', texts.loading);
            blocks.append(block);
            return showKind(kind, block);
        }));
        if (mine === turn) {
            showScope(names.filter(name => name !== '').join(', '));
        }
    };
    mapSelect.addEventListener('change', show);
    scope.input.addEventListener('change', () => {
        setOwn(scope.input.checked);
        show();
    });
    store();
    // After the scripts which wait for mapchange
    setTimeout(show);
});
{/literal}
</script>
