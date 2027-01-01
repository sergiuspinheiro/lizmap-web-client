<main class="siteinfo">
  <section class="siteinfo-panel">
    <p class="form-text">{$title|eschtml}</p>
    <h1 class="h2">{@view~default.siteinfo.title@}</h1>
    <p>{@view~default.siteinfo.lead@}</p>
    <form id="siteinfo-form" role="search">
      <label class="form-label" for="siteinfo-query">{if $withSearch}{@view~default.siteinfo.search.label@}{else}{@view~default.siteinfo.search.coordinates@}{/if}</label>
      <div class="siteinfo-field">
        <input class="form-control" id="siteinfo-query" type="search" autocomplete="off" maxlength="200" required>
        <button type="submit" class="btn btn-primary">{@view~default.siteinfo.search.button@}</button>
      </div>
      <button type="button" id="siteinfo-locate" class="btn">{@view~default.siteinfo.locate@}</button>
      <p class="form-text">{@view~default.siteinfo.map.hint@}</p>
    </form>
    <div id="siteinfo-places"></div>
  </section>
  <iframe id="siteinfo-map" src="{$embedUrl|eschtml}" title="{@view~default.siteinfo.map.title@}"></iframe>
  <section class="siteinfo-panel siteinfo-answer">
    <div id="siteinfo-result" aria-live="polite"></div>
    <p class="form-text">{@view~default.siteinfo.warning@}</p>
    <p><a id="siteinfo-full" href="{$mapUrl|eschtml}">{@view~default.siteinfo.map.full@}</a>{if $guideUrl} · <a href="{$guideUrl|eschtml}">{@view~default.siteinfo.configure@}</a>{/if}</p>
  </section>
</main>
