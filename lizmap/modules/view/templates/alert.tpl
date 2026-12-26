<main class="siteinfo">
  <section class="siteinfo-panel">
    <h1>{@view~default.alerts.title@}</h1>
    <p>{@view~default.alerts.lead@}</p>
    {if $canManage}<p><a href="{jurl 'view~alert:manage'}">{@view~default.alerts.manage@}</a></p>{/if}
    <form id="siteinfo-form" role="search">
      <label for="siteinfo-query">{if $withSearch}{@view~default.siteinfo.search.label@}{else}{@view~default.siteinfo.search.coordinates@}{/if}</label>
      <div class="siteinfo-field">
        <input id="siteinfo-query" type="search" autocomplete="off" maxlength="200" required>
        <button type="submit" class="siteinfo-secondary">{@view~default.siteinfo.search.button@}</button>
      </div>
      <button type="button" id="siteinfo-locate" class="siteinfo-secondary">{@view~default.siteinfo.locate@}</button>
      <p class="siteinfo-hint">{@view~default.siteinfo.map.hint@}</p>
    </form>
    <div id="siteinfo-places"></div>
  </section>
  <iframe id="siteinfo-map" src="{$embedUrl|eschtml}" title="{@view~default.siteinfo.map.title@}"></iframe>
  <section class="siteinfo-panel siteinfo-answer">
    <p id="alert-place" aria-live="polite"></p>
    <form id="alert-form" class="alert-form">
      <fieldset>
        <label for="alert-radius">{@view~default.alerts.radius@}</label>
        <select id="alert-radius" name="radius">
          {foreach $radiuses as $radius => $text}<option value="{$radius}"{if $radius == $defaultRadius} selected{/if}>{$text}</option>{/foreach}
        </select>
        <p class="alert-legend">{@view~default.alerts.themes@}</p>
        {foreach $sources as $source}
        <label class="alert-check"><input type="checkbox" name="source" value="{$source->id}" checked> {$source->label|eschtml}</label>
        {/foreach}
        <label for="alert-email">{@view~default.alerts.email@}</label>
        <input id="alert-email" name="email" type="email" autocomplete="email" maxlength="254" required>
        <details class="alert-privacy" open><summary>{@view~default.alerts.privacy@}</summary>
          {foreach $privacy as $paragraph}<p>{$paragraph|eschtml}</p>{/foreach}
          <p>{@view~default.alerts.privacy.data@}</p>
        </details>
        <label class="alert-check"><input type="checkbox" name="consent" required> {@view~default.alerts.consent@}</label>
        <button type="submit">{@view~default.alerts.subscribe@}</button>
      </fieldset>
      <p id="alert-status" role="status"></p>
    </form>
  </section>
</main>
