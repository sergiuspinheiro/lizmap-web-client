{jmessage_bootstrap}

<h1>{@admin~modules.h1@}</h1>
<p class="lead">{@admin~modules.lead@}</p>

{if $canUpdate}
{form $form, 'admin~modules:save', array(), 'htmlbootstrap'}

<div>
  <h2>{@admin~modules.section.modules@}</h2>
  <p>{@admin~modules.section.modules.help@}</p>
  <table class="table services-table">
    <thead>
      <tr><th></th><th>{@admin~modules.enabled.label@}</th><th>{@admin~modules.connectedOnly.label@}</th><th>{@admin~modules.hiddenIn.label@}</th></tr>
    </thead>
    <tbody>
      <tr><th>{ctrl_label 'catalog'}</th><td>{ctrl_control 'catalog'}</td><td>{ctrl_control 'catalogConnected'}</td><td>{ctrl_control 'catalogHidden'}</td></tr>
      <tr><th>{ctrl_label 'layerCompare'}</th><td>{ctrl_control 'layerCompare'}</td><td>{ctrl_control 'layerCompareConnected'}</td><td>{ctrl_control 'layerCompareHidden'}</td></tr>
      <tr><th>{ctrl_label 'overlay'}</th><td>{ctrl_control 'overlay'}</td><td>{ctrl_control 'overlayConnected'}</td><td>{ctrl_control 'overlayHidden'}</td></tr>
      <tr><th>{ctrl_label 'neighbours'}</th><td>{ctrl_control 'neighbours'}</td><td>{ctrl_control 'neighboursConnected'}</td><td>{ctrl_control 'neighboursHidden'}</td></tr>
      <tr><th>{ctrl_label 'isochrones'}</th><td>{ctrl_control 'isochrones'}</td><td>{ctrl_control 'isochronesConnected'}</td><td>{ctrl_control 'isochronesHidden'}</td></tr>
      <tr><th>{ctrl_label 'siteInfo'}</th><td>{ctrl_control 'siteInfo'}</td><td>{ctrl_control 'siteInfoConnected'}</td><td>{ctrl_control 'siteInfoHidden'}</td></tr>
      <tr><th>{ctrl_label 'alerts'}</th><td>{ctrl_control 'alerts'}</td><td>{ctrl_control 'alertsConnected'}</td><td>{ctrl_control 'alertsHidden'}</td></tr>
      <tr><th>{ctrl_label 'participation'}</th><td>{ctrl_control 'participation'}</td><td>{ctrl_control 'participationConnected'}</td><td>{ctrl_control 'participationHidden'}</td></tr>
      <tr><th>{ctrl_label 'stories'}</th><td>{ctrl_control 'stories'}</td><td>{ctrl_control 'storiesConnected'}</td><td>{ctrl_control 'storiesHidden'}</td></tr>
      <tr><th>{ctrl_label 'chartFilter'}</th><td>{ctrl_control 'chartFilter'}</td><td>{ctrl_control 'chartFilterConnected'}</td><td>{ctrl_control 'chartFilterHidden'}</td></tr>
      <tr><th>{ctrl_label 'viewSharing'}</th><td>{ctrl_control 'viewSharing'}</td><td><span class="form-text">{@admin~modules.connectedOnly.always@}</span></td><td>{ctrl_control 'viewSharingHidden'}</td></tr>
      <tr><th>{ctrl_label 'guidedTour'}</th><td>{ctrl_control 'guidedTour'}</td><td>{ctrl_control 'guidedTourConnected'}</td><td>{ctrl_control 'guidedTourHidden'}</td></tr>
      <tr><th>{ctrl_label 'aiAssistant'}</th><td>{ctrl_control 'aiAssistant'}</td><td><span class="form-text">{@admin~modules.connectedOnly.ai@}</span></td><td>{ctrl_control 'aiAssistantHidden'}</td></tr>
    </tbody>
  </table>
</div>

<div>
  <h2>{@admin~modules.section.ai@}</h2>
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
  <h2>{@admin~modules.section.isochrones@}</h2>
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
