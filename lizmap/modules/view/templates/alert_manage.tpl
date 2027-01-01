<main class="page-text">
  <h1 class="h2">{@view~default.alerts.manage@}</h1>
  <p>{@view~default.alerts.manage.lead@}</p>
  {if $isOpen}<p class="alert alert-success">{@view~default.alerts.manage.open@} <a href="{jurl 'view~alert:index'}">{@view~default.alerts.manage.page@}</a></p>
  {/if}
  {if !$isOpen || !$hasRun}
  <div class="guide-help">
    <strong>{@view~default.alerts.manage.todo@}</strong>
    <ul class="guide-todo">
      <li{if count($sources)} class="guide-done"{/if}>{@view~default.alerts.manage.todo.source@}</li>
      <li{if $privacy !== ''} class="guide-done"{/if}>{@view~default.alerts.manage.todo.privacy@}</li>
      <li{if $hasSender} class="guide-done"{/if}>{@view~default.alerts.manage.todo.sender@}</li>
      <li{if $hasRun} class="guide-done"{/if}>{@view~default.alerts.manage.todo.command@}</li>
    </ul>
  </div>
  {/if}
  <p>{@view~default.alerts.manage.count@} <strong>{$count}</strong></p>

  <h2 class="h4">{@view~default.alerts.manage.sources@}</h2>
  <p>{@view~default.alerts.manage.sources.help@}</p>
  {foreach $sources as $source}
  <div class="card card-body mb-3">
    <h3 class="h5">{$source['label']|eschtml}</h3>
    <p class="form-text">{$source['layer']|eschtml}</p>
    <p>{if $source['lastRun']}{$source['lastRun']}: {/if}{$source['result']|eschtml}</p>
    <form method="post" action="{jurl 'view~alert:save'}" onsubmit="return confirm(`{@view~default.alerts.manage.remove.confirm@}`)">
      <input type="hidden" name="id" value="{$source['id']}">
      <button type="submit" name="do" value="delete" class="btn btn-danger">{@view~default.alerts.manage.remove@}</button>
    </form>
  </div>
  {/foreach}

  <form method="get" action="{jurl 'view~alert:manage'}">
    <label class="form-label" for="alert-map">{@view~default.alerts.manage.map@}</label>
    <div class="siteinfo-field">
      <select class="form-select" id="alert-map" name="map" required>
        <option value=""></option>
        {foreach $maps as $key => $title}<option value="{$key|eschtml}"{if $key == $map} selected{/if}>{$title|eschtml}</option>{/foreach}
      </select>
      <button type="submit" class="btn">{@view~default.alerts.manage.choose@}</button>
    </div>
    <p class="form-text">{@view~default.alerts.manage.map.help@}</p>
  </form>
  {if $map && count($layers)}
  <form method="post" action="{jurl 'view~alert:save'}" class="card card-body mb-3">
    <input type="hidden" name="map" value="{$map|eschtml}">
    <label class="form-label" for="alert-layer">{@view~default.alerts.manage.layer@}</label>
    <select class="form-select" id="alert-layer" name="layer" required>
      {foreach $layers as $layer}<option value="{$layer['name']|eschtml}">{$layer['title']|eschtml}</option>{/foreach}
    </select>
    <label class="form-label" for="alert-label">{@view~default.alerts.manage.label@}</label>
    <input class="form-control" id="alert-label" name="label" maxlength="200" aria-describedby="alert-label-help" required>
    <p id="alert-label-help" class="form-text">{@view~default.alerts.manage.label.help@}</p>
    <button type="submit" name="do" value="add" class="btn btn-primary">{@view~default.alerts.manage.add@}</button>
  </form>
  {elseif $map}
  <p>{@view~default.alerts.manage.nolayer@}</p>
  {/if}

  <h2 class="h4">{@view~default.alerts.privacy@}</h2>
  <form method="post" action="{jurl 'view~alert:save'}">
    <label class="form-label" for="alert-privacy">{@view~default.alerts.manage.privacy@}</label>
    <textarea class="form-control" id="alert-privacy" name="privacy" rows="8" maxlength="5000">{$privacy|eschtml}</textarea>
    <p class="form-text">{@view~default.alerts.manage.privacy.help@}</p>
    <details class="guide-help"><summary>{@view~default.privacy.example@}</summary>
      <blockquote>{@view~default.alerts.privacy.example@}</blockquote>
      <p class="form-text">{@view~default.privacy.example.help@}</p>
    </details>
    <button type="submit" name="do" value="privacy" class="btn btn-primary">{@view~default.alerts.manage.save@}</button>
  </form>

  <h2 class="h4">{@view~default.alerts.manage.command@}</h2>
  <p>{@view~default.alerts.manage.command.help@}</p>
  <pre>0 7 * * * php {$console|eschtml} alerts:send</pre>
  {if $subscriptionUrl}<p class="form-text">{@view~default.alerts.manage.address@} {$subscriptionUrl|eschtml}</p>{/if}
</main>
