<main class="alert-page siteinfo-panel">
  <p><a href="{jurl 'view~participation:index'}">{@view~default.participation.title@}</a></p>
  <h1>{$title|eschtml}</h1>
  {if $error}<p class="siteinfo-error" role="alert">{$error|eschtml}</p>{/if}
  <form method="post" action="{jurl 'view~participation:save'}">
    <input type="hidden" name="id" value="{$id}">
    <label for="participation-title">{@view~default.participation.edit.title@}</label>
    <input id="participation-title" name="title" maxlength="200" value="{$values['title']|eschtml}" required>
    <label for="participation-map">{@view~default.alerts.manage.map@}</label>
    <select id="participation-map" name="map" required>
      <option value=""></option>
      {foreach $maps as $key => $label}<option value="{$key|eschtml}"{if $key === $values['map']} selected{/if}>{$label|eschtml}</option>{/foreach}
    </select>
    <p class="siteinfo-hint">{@view~default.participation.edit.map.help@}</p>
    <label for="participation-intro">{@view~default.participation.edit.intro@}</label>
    <textarea id="participation-intro" name="intro" rows="5" maxlength="5000">{$values['intro']|eschtml}</textarea>
    <label for="participation-categories">{@view~default.participation.edit.categories@}</label>
    <textarea id="participation-categories" name="categories" rows="4">{$values['categories']|eschtml}</textarea>
    <div class="participation-dates">
      <div><label for="participation-opens">{@view~default.participation.edit.opens@}</label>
        <input id="participation-opens" name="opens" type="date" value="{$values['opens']|eschtml}"></div>
      <div><label for="participation-closes">{@view~default.participation.edit.closes@}</label>
        <input id="participation-closes" name="closes" type="date" value="{$values['closes']|eschtml}"></div>
    </div>
    <p class="siteinfo-hint">{@view~default.participation.edit.dates.help@}</p>
    <label for="participation-privacy">{@view~default.participation.edit.privacy@}</label>
    <textarea id="participation-privacy" name="privacy" rows="8" maxlength="5000">{$values['privacy']|eschtml}</textarea>
    <p class="siteinfo-hint">{@view~default.participation.edit.privacy.help@}</p>
    <label class="alert-check"><input type="checkbox" name="published" value="1"{if $values['published']} checked{/if}> {@view~default.participation.edit.published@}</label>
    <button type="submit">{@view~default.alerts.manage.save@}</button>
  </form>
  {if $id}
  <details class="participation-delete"><summary>{@view~default.participation.edit.delete@}</summary>
    <form method="post" action="{jurl 'view~participation:delete'}">
      <input type="hidden" name="id" value="{$id}">
      <label class="alert-check"><input type="checkbox" name="confirm" value="1" required> {@view~default.participation.edit.delete.help@}</label>
      <button type="submit" class="siteinfo-secondary">{@view~default.participation.delete.confirm@}</button>
    </form>
  </details>
  {/if}
</main>
