<main class="siteinfo">
  <section class="siteinfo-panel">
    <p class="siteinfo-map-name">{$title|eschtml}</p>
    <h1>{@view~default.siteinfo.title@}</h1>
    <p>{@view~default.siteinfo.lead@}</p>
    <form id="siteinfo-form" role="search">
      <label for="siteinfo-query">{if $withSearch}{@view~default.siteinfo.search.label@}{else}{@view~default.siteinfo.search.coordinates@}{/if}</label>
      <div class="siteinfo-field">
        <input id="siteinfo-query" type="search" autocomplete="off" maxlength="200" required>
        <button type="submit">{@view~default.siteinfo.search.button@}</button>
      </div>
      <button type="button" id="siteinfo-locate" class="siteinfo-secondary">{@view~default.siteinfo.locate@}</button>
      <p class="siteinfo-hint">{@view~default.siteinfo.map.hint@}</p>
    </form>
    <div id="siteinfo-places"></div>
  </section>
  <iframe id="siteinfo-map" src="{$embedUrl|eschtml}" title="{@view~default.siteinfo.map.title@}"></iframe>
  <section class="siteinfo-panel siteinfo-answer">
    <div id="siteinfo-result" aria-live="polite"></div>
    <p class="siteinfo-warning">{@view~default.siteinfo.warning@}</p>
    <p><a id="siteinfo-full" href="{$mapUrl|eschtml}">{@view~default.siteinfo.map.full@}</a>{if $guideUrl} · <a href="{$guideUrl|eschtml}">{@view~default.siteinfo.configure@}</a>{/if}</p>
  </section>
</main>
