{* Who can use the modules, and in which projects: every module, or a single one *}
<table class="table services-table modules-table">
  <thead>
    <tr><th>{@admin~modules.enabled.label@}</th><th>{@admin~modules.connectedOnly.label@}</th><th>{@admin~modules.access.label@}</th><th>{@admin~modules.projects.label@}</th></tr>
  </thead>
  {foreach $rows as $group => $modules}
  <tbody>
    {if !$single}<tr class="modules-group"><th colspan="4" scope="rowgroup">{jlocale 'admin~modules_guide.group.'.$group}</th></tr>{/if}
    {foreach $modules as $module}
    <tr id="module-{$module['name']}">
      <td>{ctrl_control $module['name']}
        {if !$single}<div><a class="module-guide" href="{jurl 'admin~modules:guide', array('name' => $module['name'])}">{@admin~modules_guide.configure@}<span class="visually-hidden">: {$module['label']|eschtml}</span></a>
          {if $module['state'] == 'incomplete'}<span class="guide-state guide-incomplete">{@admin~modules_guide.state.incomplete@}</span>{/if}</div>{/if}</td>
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
  {/foreach}
</table>
