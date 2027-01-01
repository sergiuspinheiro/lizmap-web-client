{if !$projectsSaved}<div class="alert alert-info">{@admin~modules.projects.unsaved@}</div>{/if}
{if $importRightsDiffer}<div class="alert alert-warning">{@admin~modules.userFiles.differ@}</div>{/if}
<div id="modules-by-project" class="modules-by-project"{if $single} data-single="1"{/if} hidden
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
