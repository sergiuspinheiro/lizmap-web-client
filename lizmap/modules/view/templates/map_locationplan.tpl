<div class="locationplan">
  <h3>
    <span class="title">
      <button id="locationplan-stop" type="button" class="btn-locationplan-stop btn-close"
        title="{@view~map.toolbar.content.stop@}"></button>
      <span class="icon"></span>
      <span class="text">&nbsp;{@view~map.locationplan.title@}&nbsp;</span>
    </span>
  </h3>
  <div class="menu-content">
    <lizmap-location-plan start-url="{$startUrl|eschtml}" sheet-url="{$sheetUrl|eschtml}" document-url="{$documentUrl|eschtml}"
      {if $withParcels}parcels{/if}></lizmap-location-plan>
  </div>
</div>
