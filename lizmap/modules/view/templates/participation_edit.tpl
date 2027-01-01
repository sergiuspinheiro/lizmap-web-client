<main class="page-text">
  <p><a href="{jurl 'view~participation:index'}">{@view~default.participation.title@}</a></p>
  <h1 class="h2">{$title|eschtml}</h1>
  <p>{@view~default.participation.edit.lead@}</p>
  {if $error}<p class="alert alert-danger" role="alert">{$error|eschtml}</p>{/if}
  <form method="post" action="{jurl 'view~participation:save'}">
    <input type="hidden" name="id" value="{$id}">
    <label class="form-label" for="participation-title">{@view~default.participation.edit.title@}</label>
    <input class="form-control" id="participation-title" name="title" maxlength="200" value="{$values['title']|eschtml}" aria-describedby="participation-title-help" required>
    <p id="participation-title-help" class="form-text">{@view~default.participation.edit.title.help@}</p>
    <label class="form-label" for="participation-map">{@view~default.alerts.manage.map@}</label>
    <select class="form-select" id="participation-map" name="map" aria-describedby="participation-map-help" required>
      <option value=""></option>
      {foreach $maps as $key => $label}<option value="{$key|eschtml}"{if $key === $values['map']} selected{/if}>{$label|eschtml}</option>{/foreach}
    </select>
    <p id="participation-map-help" class="form-text">{@view~default.participation.edit.map.result@} {@view~default.participation.edit.map.help@}</p>
    <label class="form-label" for="participation-intro">{@view~default.participation.edit.intro@}</label>
    <textarea class="form-control" id="participation-intro" name="intro" rows="5" maxlength="5000" aria-describedby="participation-intro-help">{$values['intro']|eschtml}</textarea>
    <p id="participation-intro-help" class="form-text">{@view~default.participation.edit.intro.help@}</p>
    <label class="form-label" for="participation-categories">{@view~default.participation.edit.categories@}</label>
    <textarea class="form-control" id="participation-categories" name="categories" rows="4" placeholder="{@view~default.participation.edit.categories.example@}" aria-describedby="participation-categories-help">{$values['categories']|eschtml}</textarea>
    <p id="participation-categories-help" class="form-text">{@view~default.participation.edit.categories.help@}</p>
    <div class="participation-dates">
      <div><label class="form-label" for="participation-opens">{@view~default.participation.edit.opens@}</label>
        <input class="form-control" id="participation-opens" name="opens" type="date" value="{$values['opens']|eschtml}"></div>
      <div><label class="form-label" for="participation-closes">{@view~default.participation.edit.closes@}</label>
        <input class="form-control" id="participation-closes" name="closes" type="date" value="{$values['closes']|eschtml}"></div>
    </div>
    <p class="form-text">{@view~default.participation.edit.dates.result@} {@view~default.participation.edit.dates.help@} {jlocale 'view~default.participation.edit.dates.zone', array($timeZone)}</p>
    <label class="form-label" for="participation-retention">{@view~default.participation.edit.retention@}</label>
    <select class="form-select" id="participation-retention" name="retention" aria-describedby="participation-retention-help">
      <option value="">{@view~default.participation.edit.retention.always@}</option>
      {foreach $months as $count}<option value="{$count}"{if $values['retention'] == $count} selected{/if}>{jlocale 'view~default.participation.edit.months', array($count)}</option>{/foreach}
    </select>
    <p id="participation-retention-help" class="form-text">{@view~default.participation.edit.retention.help@}</p>
    <label class="form-label" for="participation-private">{@view~default.participation.edit.private@}</label>
    <select class="form-select" id="participation-private" name="privateRetention" aria-describedby="participation-private-help">
      <option value="">{@view~default.participation.edit.private.always@}</option>
      {foreach $months as $count}<option value="{$count}"{if $values['privateRetention'] == $count} selected{/if}>{jlocale 'view~default.participation.edit.months', array($count)}</option>{/foreach}
    </select>
    <p id="participation-private-help" class="form-text">{@view~default.participation.edit.private.help@}</p>
    <label class="form-label" for="participation-privacy">{@view~default.participation.edit.privacy@}</label>
    <textarea class="form-control" id="participation-privacy" name="privacy" rows="8" maxlength="5000" aria-describedby="participation-privacy-help">{$values['privacy']|eschtml}</textarea>
    <p id="participation-privacy-help" class="form-text">{@view~default.participation.edit.privacy.help@}</p>
    <details class="guide-help"><summary>{@view~default.privacy.example@}</summary>
      <blockquote>{@view~default.participation.privacy.example@}</blockquote>
      <p class="form-text">{@view~default.privacy.example.help@}</p>
    </details>
    <label class="form-label" for="participation-notify">{@view~default.participation.edit.notify@}</label>
    <input class="form-control" id="participation-notify" name="notify" maxlength="1000" value="{$values['notify']|eschtml}" aria-describedby="participation-notify-help">
    <p id="participation-notify-help" class="form-text">{@view~default.participation.edit.notify.help@}{if !$hasSender} {@view~default.participation.edit.notify.sender@}{/if}</p>
    <label class="form-check"><input class="form-check-input" type="checkbox" name="published" value="1" aria-describedby="participation-published-help"{if $values['published']} checked{/if}> {@view~default.participation.edit.published@}</label>
    <p id="participation-published-help" class="form-text">{@view~default.participation.edit.published.help@}</p>
    <button type="submit" class="btn btn-primary">{@view~default.alerts.manage.save@}</button>
  </form>
  {if $id}
  <details class="participation-delete"><summary>{@view~default.participation.edit.delete@}</summary>
    <form method="post" action="{jurl 'view~participation:delete'}">
      <input type="hidden" name="id" value="{$id}">
      <label class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> {@view~default.participation.edit.delete.help@}</label>
      <button type="submit" class="btn btn-danger">{@view~default.participation.delete.confirm@}</button>
    </form>
  </details>
  {/if}
</main>
