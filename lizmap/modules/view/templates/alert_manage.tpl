<main class="alert-page siteinfo-panel">
  <p><a href="{jurl 'view~default:index'}">{@view~default.home.menu@}</a></p>
  <h1>{@view~default.alerts.manage@}</h1>
  {if $isOpen}<p class="alert-message">{@view~default.alerts.manage.open@} <a href="{jurl 'view~alert:index'}">{@view~default.alerts.manage.page@}</a></p>
  {else}<p class="siteinfo-unchecked">{@view~default.alerts.manage.closed@}</p>{/if}
  {if !$hasSender}<p class="siteinfo-error">{@view~default.alerts.manage.nosender@}</p>{/if}
  <p>{@view~default.alerts.manage.count@} <strong>{$count}</strong></p>

  <h2>{@view~default.alerts.manage.sources@}</h2>
  <p>{@view~default.alerts.manage.sources.help@}</p>
  {foreach $sources as $source}
  <div class="siteinfo-card">
    <h3>{$source['label']|eschtml}</h3>
    <p class="siteinfo-hint">{$source['layer']|eschtml}</p>
    <p>{if $source['lastRun']}{$source['lastRun']}: {/if}{$source['result']|eschtml}</p>
    <form method="post" action="{jurl 'view~alert:save'}">
      <input type="hidden" name="id" value="{$source['id']}">
      <button type="submit" name="do" value="delete" class="siteinfo-secondary">{@view~default.alerts.manage.remove@}</button>
    </form>
  </div>
  {/foreach}

  <form method="get" action="{jurl 'view~alert:manage'}">
    <label for="alert-map">{@view~default.alerts.manage.map@}</label>
    <div class="siteinfo-field">
      <select id="alert-map" name="map" required>
        <option value=""></option>
        {foreach $maps as $key => $title}<option value="{$key|eschtml}"{if $key == $map} selected{/if}>{$title|eschtml}</option>{/foreach}
      </select>
      <button type="submit" class="siteinfo-secondary">{@view~default.alerts.manage.choose@}</button>
    </div>
  </form>
  {if $map && count($layers)}
  <form method="post" action="{jurl 'view~alert:save'}" class="siteinfo-card">
    <input type="hidden" name="map" value="{$map|eschtml}">
    <label for="alert-layer">{@view~default.alerts.manage.layer@}</label>
    <select id="alert-layer" name="layer" required>
      {foreach $layers as $layer}<option value="{$layer['name']|eschtml}">{$layer['title']|eschtml}</option>{/foreach}
    </select>
    <label for="alert-label">{@view~default.alerts.manage.label@}</label>
    <input id="alert-label" name="label" maxlength="200" required>
    <button type="submit" name="do" value="add">{@view~default.alerts.manage.add@}</button>
  </form>
  {elseif $map}
  <p>{@view~default.alerts.manage.nolayer@}</p>
  {/if}

  <h2>{@view~default.alerts.privacy@}</h2>
  <form method="post" action="{jurl 'view~alert:save'}">
    <label for="alert-privacy">{@view~default.alerts.manage.privacy@}</label>
    <textarea id="alert-privacy" name="privacy" rows="8" maxlength="5000">{$privacy|eschtml}</textarea>
    <p class="siteinfo-hint">{@view~default.alerts.manage.privacy.help@}</p>
    <button type="submit" name="do" value="privacy">{@view~default.alerts.manage.save@}</button>
  </form>

  <h2>{@view~default.alerts.manage.command@}</h2>
  <p>{@view~default.alerts.manage.command.help@}</p>
  <pre>0 7 * * * php {$console|eschtml} alerts:send</pre>
  {if $subscriptionUrl}<p class="siteinfo-hint">{@view~default.alerts.manage.address@} {$subscriptionUrl|eschtml}</p>{/if}
</main>
