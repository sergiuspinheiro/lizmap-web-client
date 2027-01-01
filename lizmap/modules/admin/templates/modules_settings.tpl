{* The settings of a module, in the form of the administration *}
{if $current == 'aiAssistant'}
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
{elseif $current == 'placeSearch'}
<p>{@admin~modules.section.placeSearch.help@}</p>
{include 'admin~modules_layers'}
<table class="table services-table">
  {formcontrols array('placeSearchParcels', 'placeSearchParcelsFields', 'placeSearchAddresses', 'placeSearchAddressesFields', 'placeSearchMaps', 'placeSearchCadastre')}
    <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
  {/formcontrols}
</table>
{elseif $current == 'locationPlan'}
<p>{@admin~modules.section.locationPlan.help@}</p>
{include 'admin~modules_layers'}
<table class="table services-table">
  {formcontrols array('locationPlanParcels', 'locationPlanMaps', 'locationPlanCrs')}
    <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
  {/formcontrols}
</table>
{elseif $current == 'view3d'}
<p>{@admin~modules.section.view3d.help@}</p>
<table class="table services-table">
  {formcontrols array('view3dFolder')}
    <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
  {/formcontrols}
</table>
{elseif $current == 'isochrones'}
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
{elseif $current == 'userFiles'}
<p>{@admin~modules.section.import.help@}</p>
<table class="table services-table">
  {formcontrols array('quotaSize', 'quotaLayers')}
    <tr><th>{ctrl_label}</th><td>{ctrl_control}</td></tr>
  {/formcontrols}
</table>
{/if}
