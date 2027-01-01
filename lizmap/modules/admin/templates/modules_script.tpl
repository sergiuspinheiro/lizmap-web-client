<script>
{literal}
(function () {
    // A list of the installed models next to the fields of the models
    const cell = document.getElementById('ollama-models');
    const models = cell ? JSON.parse(cell.dataset.models || '[]') : [];
    if (models.length === 0) {
        return;
    }
    for (const name of ['model', 'searchModel']) {
        const input = document.querySelector('input[name="' + name + '"]');
        if (!input) {
            continue;
        }
        const select = document.createElement('select');
        select.className = 'form-select mt-1';
        select.setAttribute('aria-label', cell.dataset.choose);
        const first = document.createElement('option');
        first.value = '';
        first.textContent = cell.dataset.choose;
        select.append(first);
        for (const model of models) {
            const option = document.createElement('option');
            option.value = model.name;
            option.textContent = model.label;
            select.append(option);
        }
        select.value = models.some(model => model.name === input.value) ? input.value : '';
        select.addEventListener('change', () => {
            if (select.value !== '') {
                input.value = select.value;
            }
        });
        input.addEventListener('input', () => {
            select.value = models.some(model => model.name === input.value) ? input.value : '';
        });
        input.after(select);
    }
})();

(function () {
    // The projects of each module, chosen in a list instead of typed. One field
    // by module is sent, not one by project: PHP limits the number of fields.
    const bar = document.getElementById('modules-by-project');
    if (!bar) {
        return;
    }
    const texts = bar.dataset;
    const repositories = JSON.parse(texts.projects || '[]');
    const known = repositories.flatMap(repository => repository.projects.map(project => project.id));
    const create = (tag, className, text) => {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text ?? '';
        return element;
    };
    const button = (text, action) => {
        const element = create('button', 'btn btn-sm btn-outline-secondary', text);
        element.type = 'button';
        element.addEventListener('click', action);
        return element;
    };
    const titleOf = project => {
        const name = project.id.slice(project.id.indexOf('/') + 1);
        return project.title && project.title !== name ? project.title + ' (' + name + ')' : name;
    };

    const pickers = [...document.querySelectorAll('.module-projects')].map(cell => {
        const input = cell.querySelector('input');
        const selected = new Set(input.value.split(',').map(item => item.trim()).filter(item => item !== ''));
        const details = create('details', 'module-access');
        const summary = create('summary', '');
        details.append(summary);
        let boxes = [];

        const update = () => {
            // The projects of the server first, in their order
            const gone = [...selected].filter(id => !known.includes(id));
            input.value = [...known.filter(id => selected.has(id)), ...gone].join(', ');
            summary.textContent = selected.size === 0 ? texts.none
                : texts.summary.replace('{count}', selected.size - gone.length).replace('{total}', known.length)
                    + (gone.length ? ' + ' + gone.length + ' ' + texts.missing : '');
            summary.classList.toggle('text-danger', selected.size === 0
                && cell.closest('tr').querySelector('td:first-child input[type="checkbox"]').checked);
            for (const box of boxes) {
                box.checked = selected.has(box.value);
            }
        };
        const set = (ids, on) => {
            for (const id of ids) {
                if (on) {
                    selected.add(id);
                } else {
                    selected.delete(id);
                }
            }
            update();
        };
        const option = (id, text) => {
            const label = create('label', 'd-block');
            const box = create('input', 'form-check-input');
            box.type = 'checkbox';
            box.value = id;
            box.checked = selected.has(id);
            box.addEventListener('change', () => set([id], box.checked));
            boxes.push(box);
            label.append(box, ' ' + text);
            return label;
        };

        // The list is made when it is opened: there can be many projects
        details.addEventListener('toggle', () => {
            if (!details.open || boxes.length > 0) {
                return;
            }
            const list = create('div', 'module-projects-list');
            const visible = () => boxes.filter(box => !box.parentElement.hidden).map(box => box.value);
            const tools = create('div', 'module-projects-tools');
            tools.append(button(texts.all, () => set(visible(), true)), button(texts.clear, () => set(visible(), false)));
            if (known.length > 8) {
                const search = create('input', 'form-control form-control-sm');
                search.type = 'search';
                search.placeholder = texts.search;
                search.setAttribute('aria-label', texts.search);
                search.addEventListener('input', () => {
                    for (const group of list.children) {
                        const ofRepository = group.dataset.label.includes(search.value.toLowerCase());
                        for (const label of group.querySelectorAll('label')) {
                            label.hidden = !ofRepository && !label.textContent.toLowerCase().includes(search.value.toLowerCase());
                        }
                        group.hidden = !group.querySelector('label:not([hidden])');
                    }
                });
                // Enter would save the whole form
                search.addEventListener('keydown', event => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                });
                tools.append(search);
            }
            const gone = [...selected].filter(id => !known.includes(id));
            const groups = gone.length === 0 ? repositories
                : [...repositories, {label: texts.missing, projects: gone.map(id => ({id, text: id}))}];
            for (const repository of groups) {
                const group = create('fieldset', '');
                group.dataset.label = repository.label.toLowerCase();
                group.append(create('legend', '', repository.label));
                for (const project of repository.projects) {
                    group.append(option(project.id, project.text ?? titleOf(project)));
                }
                list.append(group);
            }
            details.append(tools, list);
        });
        // Given by another part of the page, e.g. the maps covered by the elevation data
        cell.addEventListener('giveprojects', event => set(event.detail, true));
        const enabled = cell.closest('tr').querySelector('td:first-child input[type="checkbox"]');
        enabled.addEventListener('change', update);
        input.type = 'hidden';
        input.after(details);
        update();
        return {set, enabled};
    });

    // One project in several modules, e.g. a new one
    const select = bar.querySelector('select');
    for (const repository of repositories) {
        const group = document.createElement('optgroup');
        group.label = repository.label;
        group.append(...repository.projects.map(project => new Option(titleOf(project), project.id)));
        select.append(group);
    }
    bar.hidden = known.length === 0 || 'single' in texts;
    bar.addEventListener('click', event => {
        const action = event.target.dataset.action;
        if (!action) {
            return;
        }
        for (const picker of pickers) {
            if (action === 'remove' || picker.enabled.checked) {
                picker.set([select.value], action === 'add');
            }
        }
        bar.querySelector('[role="status"]').textContent = action === 'add' ? texts.added : texts.removed;
    });
})();
{/literal}
</script>
