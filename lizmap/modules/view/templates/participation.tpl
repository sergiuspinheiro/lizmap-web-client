<main class="siteinfo">
  <section class="siteinfo-panel">
    <h1 class="h2">{$participation->title|eschtml}</h1>
    <p class="form-text">{$period|eschtml}</p>
    {foreach $intro as $paragraph}<p>{$paragraph|eschtml}</p>{/foreach}
    <p><a href="{$mapUrl|eschtml}">{@view~default.participation.map@}</a>{if $canManage} · <a href="{jurl 'view~participation:moderate', array('id' => $participation->id)}">{@view~default.participation.moderate@}</a>{/if}</p>
    {if $isOpen}
    <h2 class="h4">{@view~default.participation.new.contribution@}</h2>
    <form id="siteinfo-form" role="search">
      <label class="form-label" for="siteinfo-query">{if $withSearch}{@view~default.siteinfo.search.label@}{else}{@view~default.siteinfo.search.coordinates@}{/if}</label>
      <div class="siteinfo-field">
        <input class="form-control" id="siteinfo-query" type="search" autocomplete="off" maxlength="200" required>
        <button type="submit" class="btn">{@view~default.siteinfo.search.button@}</button>
      </div>
      <button type="button" id="siteinfo-locate" class="btn">{@view~default.siteinfo.locate@}</button>
      <p class="form-text">{@view~default.siteinfo.map.hint@}</p>
    </form>
    <div id="siteinfo-places"></div>
    {/if}
  </section>
  <iframe id="siteinfo-map" src="{$embedUrl|eschtml}" title="{@view~default.siteinfo.map.title@}"></iframe>
  <section class="siteinfo-panel siteinfo-answer">
    {if $isOpen}
    <p id="participation-place" aria-live="polite"></p>
    <form id="participation-form" class="alert-form">
      <fieldset>
        {if count($categories)}
        <label class="form-label" for="participation-category">{@view~default.participation.category@}</label>
        <select class="form-select" id="participation-category" name="category" required>
          <option value=""></option>
          {foreach $categories as $category}<option value="{$category|eschtml}">{$category|eschtml}</option>{/foreach}
        </select>
        {/if}
        <label class="form-label" for="participation-text">{@view~default.participation.text@}</label>
        <textarea class="form-control" id="participation-text" name="text" rows="6" maxlength="{$maxText}" aria-describedby="participation-hint" required></textarea>
        <p id="participation-count" class="form-text participation-count"></p>
        <p id="participation-hint" class="form-text">{@view~default.participation.text.help@}</p>
        <details class="alert-privacy" open><summary>{@view~default.alerts.privacy@}</summary>
          {foreach $privacy as $paragraph}<p>{$paragraph|eschtml}</p>{/foreach}
          <p>{@view~default.participation.privacy.data@} {$retention|eschtml}</p>
        </details>
        <label class="form-check"><input class="form-check-input" type="checkbox" name="read" required> {@view~default.participation.read@}</label>
        <button type="submit" class="btn btn-primary">{@view~default.participation.send@}</button>
      </fieldset>
    </form>
    <div id="participation-status" role="status"></div>
    {/if}
    <div id="participation-list"></div>
  </section>
</main>
