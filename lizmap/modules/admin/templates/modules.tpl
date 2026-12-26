{jmessage_bootstrap}

<h1>{@admin~modules.h1@}</h1>
<p class="lead">{@admin~modules.lead@}</p>
<p><a class="btn btn-outline-secondary" href="{jurl 'admin~modules:guide'}">{@admin~modules_guide.open@}</a></p>

{if $canUpdate}
{form $form, 'admin~modules:save', array(), 'htmlbootstrap'}

<div>
  <h2>{@admin~modules.section.modules@}</h2>
  <p>{@admin~modules.section.modules.help@}</p>
  <table class="table services-table modules-table">
    <thead>
      <tr><th>{@admin~modules.enabled.label@}</th><th>{@admin~modules.connectedOnly.label@}</th><th>{@admin~modules.access.label@}</th><th>{@admin~modules.hiddenIn.label@}</th></tr>
    </thead>
    <tbody>
    {foreach $modules as $module}
      <tr id="module-{$module['name']}">
        <td>{ctrl_control $module['name']}
          <a class="module-guide d-block" href="{jurl 'admin~modules:guide', array('name' => $module['name'])}">{@admin~modules_guide.configure@}<span class="visually-hidden">: {$module['label']|eschtml}</span></a></td>
        <td>{if $module['connected']}{ctrl_control $module['name'].'Connected'}{elseif $module['name'] == 'aiAssistant'}<span class="form-text">{@admin~modules.connectedOnly.ai@}</span>{else}<span class="form-text">{@admin~modules.connectedOnly.always@}</span>{/if}</td>
        <td data-label="{@admin~modules.access.label@}"><details class="module-access">
          <summary>{if $module['allowed'] !== ''}{$module['allowed']|eschtml}{else}{@admin~modules.access.everybody@}{/if}</summary>
          <div class="fw-bold mt-2">{@admin~modules.groups.label@}</div>
          {ctrl_control $module['name'].'Groups'}
          <div class="fw-bold mt-2">{ctrl_label $module['name'].'Users'}</div>
          {ctrl_control $module['name'].'Users'}
        </details></td>
        <td data-label="{@admin~modules.hiddenIn.label@}">{ctrl_control $module['name'].'Hidden'}</td>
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
    {formcontrols array('allowAnonymous', 'sendStatistics', 'maxFeatures', 'sendFeatures', 'maxRows', 'contextLength', 'requestsPerHour', 'simultaneousRequests', 'requestsPerDay')}
      <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
    {/formcontrols}
  </table>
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
  <h2>{@admin~modules.section.import@}</h2>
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
{/literal}
</script>
{else}
<p><span class="badge text-bg-{if $hasApiKey}success{else}secondary{/if}">{@admin~modules.apiKey.label@}: {if $hasApiKey}{@admin~modules.apiKey.saved@}{else}{@admin~modules.apiKey.none@}{/if}</span></p>
{formdatafull $form, 'htmlbootstrap'}
{/if}
