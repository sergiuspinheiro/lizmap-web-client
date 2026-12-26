<div class="view3d">
  <h3>
    <span class="title">
      <button id="view3d-stop" type="button" class="btn-view3d-stop btn-close"
        title="{@view~map.toolbar.content.stop@}"></button>
      <span class="icon"></span>
      <span class="text">&nbsp;{@view~map.view3d.title@}&nbsp;</span>
    </span>
  </h3>
  <div class="menu-content">
    <lizmap-view3d data="{$data|eschtml}" file-url="{$fileUrl|eschtml}" buildings-url="{$buildingsUrl|eschtml}"></lizmap-view3d>
  </div>
</div>
