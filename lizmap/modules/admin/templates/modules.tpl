{jmessage_bootstrap}

<h1>{@admin~modules.h1@}</h1>
<p class="lead">{@admin~modules.lead@}</p>
<p><a class="btn btn-outline-secondary" href="{jurl 'admin~modules:guide'}">{@admin~modules_guide.open@}</a></p>

{if $canUpdate}
{form $form, 'admin~modules:save', array(), 'htmlbootstrap'}

<div>
  <h2>{@admin~modules.section.modules@}</h2>
  <p>{@admin~modules.section.modules.help@}</p>
  {if !$projectsSaved}<div class="alert alert-info">{@admin~modules.projects.unsaved@}</div>{/if}
  {if $importRightsDiffer}<div class="alert alert-warning">{@admin~modules.userFiles.differ@}</div>{/if}
  <div id="modules-by-project" class="modules-by-project" hidden
    data-projects="{$projectsJson|eschtml}"
    data-summary="{@admin~modules.projects.summary@}"
    data-none="{@admin~modules.projects.none@}"
    data-all="{@admin~modules.projects.all@}"
    data-clear="{@admin~modules.projects.clear@}"
    data-search="{@admin~modules.projects.search@}"
    data-missing="{@admin~modules.projects.missing@}"
    data-added="{@admin~modules.byproject.added@}"
    data-removed="{@admin~modules.byproject.removed@}">
    <label for="modules-project">{@admin~modules.byproject.label@}</label>
    <select id="modules-project" class="form-select"></select>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-action="add">{@admin~modules.byproject.add@}</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-action="remove">{@admin~modules.byproject.remove@}</button>
    <span role="status"></span>
  </div>
  <table class="table services-table modules-table">
    <thead>
      <tr><th>{@admin~modules.enabled.label@}</th><th>{@admin~modules.connectedOnly.label@}</th><th>{@admin~modules.access.label@}</th><th>{@admin~modules.projects.label@}</th></tr>
    </thead>
    <tbody>
    {foreach $modules as $module}
      <tr id="module-{$module['name']}">
        <td>{ctrl_control $module['name']}
          <a class="module-guide d-block" href="{jurl 'admin~modules:guide', array('name' => $module['name'])}">{@admin~modules_guide.configure@}<span class="visually-hidden">: {$module['label']|eschtml}</span></a></td>
        <td>{if $module['connected']}{ctrl_control $module['name'].'Connected'}{else}<label><input type="checkbox" class="form-check-input" checked disabled> <span class="form-text">{@admin~modules.connectedOnly.always@}</span></label>{/if}</td>
        <td data-label="{@admin~modules.access.label@}"><details class="module-access">
          <summary>{if $module['allowed'] !== ''}{$module['allowed']|eschtml}{else}{@admin~modules.access.everybody@}{/if}</summary>
          <div class="fw-bold mt-2">{@admin~modules.groups.label@}</div>
          {ctrl_control $module['name'].'Groups'}
          <div class="fw-bold mt-2">{ctrl_label $module['name'].'Users'}</div>
          {ctrl_control $module['name'].'Users'}
        </details></td>
        <td data-label="{@admin~modules.projects.label@}" class="module-projects">{ctrl_control $module['name'].'Projects'}</td>
      </tr>
    {/foreach}
    </tbody>
  </table>
</div>

<div>
  <h2 id="settings-aiAssistant">{@admin~modules.section.ai@}</h2>
  <p>{@admin~modules.section.ai.help@}</p>
  <table class="table services-table">
    {formcontrols array('provider', 'model', 'searchModel', 'url')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
    {if $isOllama}
    <tr><th>{@admin~modules.installedModels.label@}</th>
      <td id="ollama-models" data-models="{$modelsJson|eschtml}" data-choose="{@admin~modules.installedModels.choose@}">
      {if count($models)}{foreach $models as $model}<code>{$model['label']|eschtml}</code><br>{/foreach}
      <div class="form-text">{@admin~modules.installedModels.help@}</div>
      {else}<span class="text-warning">{@admin~modules.installedModels.none@}</span>{/if}
      </td></tr>
    {/if}
    <tr>
      <th>{@admin~modules.apiKey.label@}</th>
      <td>
        <p>{if $hasApiKey}<span class="badge text-bg-success">{@admin~modules.apiKey.saved@}</span>{else}<span class="badge text-bg-secondary">{@admin~modules.apiKey.none@}</span>{/if}</p>
        <div class="mb-2">{ctrl_control 'apiKey'}</div>
        <div class="mb-2">{ctrl_control 'removeApiKey'} {ctrl_label 'removeApiKey'}</div>
      </td>
    </tr>
    {formcontrols array('sendStatistics', 'maxFeatures', 'sendFeatures', 'maxRows', 'contextLength', 'requestsPerHour', 'simultaneousRequests', 'requestsPerDay')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
  </table>
</div>

<div>
  <h2 id="settings-documents">{@admin~documents.h1@}</h2>
  <p>{@admin~documents.lead@}</p>
  <p>{jlocale 'admin~modules.section.documents.count', array($documentCount)}
    <a class="btn btn-sm btn-outline-secondary" href="{jurl 'admin~documents:index'}">{@admin~modules.section.documents.open@}</a></p>
</div>

<div>
  <h2 id="settings-placeSearch">{@admin~modules.section.placeSearch@}</h2>
  <p>{@admin~modules.section.placeSearch.help@}</p>
  <table class="table services-table">
    {formcontrols array('placeSearchParcels', 'placeSearchParcelsFields', 'placeSearchAddresses', 'placeSearchAddressesFields', 'placeSearchCadastre')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
  </table>
</div>

<div>
  <h2 id="settings-locationPlan">{@admin~modules.section.locationPlan@}</h2>
  <p>{@admin~modules.section.locationPlan.help@}</p>
  <table class="table services-table">
    {formcontrols array('locationPlanParcels', 'locationPlanCrs')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
  </table>
</div>

<div>
  <h2 id="settings-view3d">{@admin~modules.section.view3d@}</h2>
  <p>{@admin~modules.section.view3d.help@}</p>
  <table class="table services-table">
    {formcontrols array('view3dFolder')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
  </table>
</div>

<div>
  <h2 id="settings-isochrones">{@admin~modules.section.isochrones@}</h2>
  <p>{@admin~modules.section.isochrones.help@}</p>
  <table class="table services-table">
    {formcontrols array('isochronesProvider', 'isochronesUrl')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
    <tr>
      <th>{@admin~modules.isochronesApiKey.label@}</th>
      <td>
        <p>{if $hasIsochronesKey}<span class="badge text-bg-success">{@admin~modules.apiKey.saved@}</span>{else}<span class="badge text-bg-secondary">{@admin~modules.apiKey.none@}</span>{/if}</p>
        <div class="mb-2">{ctrl_control 'isochronesApiKey'}</div>
        <div class="mb-2">{ctrl_control 'isochronesRemoveApiKey'} {ctrl_label 'isochronesRemoveApiKey'}</div>
      </td>
    </tr>
  </table>
</div>

<div>
  <h2 id="settings-userFiles">{@admin~modules.section.import@}</h2>
  <p>{@admin~modules.section.import.help@}</p>
  <table class="table services-table">
    {formcontrols array('quotaSize', 'quotaLayers')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
  </table>
</div>

<div class="form-actions">{formsubmit '_submit'}</div>
{/form}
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
    bar.hidden = known.length === 0;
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
{else}
<p><span class="badge text-bg-{if $hasApiKey}success{else}secondary{/if}">{@admin~modules.apiKey.label@}: {if $hasApiKey}{@admin~modules.apiKey.saved@}{else}{@admin~modules.apiKey.none@}{/if}</span></p>
{formdatafull $form, 'htmlbootstrap'}
{/if}
