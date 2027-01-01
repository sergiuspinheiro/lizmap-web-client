<main class="page-text">
  <p><a href="{jurl 'view~participation:index'}">{@view~default.participation.title@}</a></p>
  <h1 class="h2">{$participation->title|eschtml}</h1>
  <p class="form-text">{$period|eschtml}</p>
  <p class="participation-links">
    <a href="{jurl 'view~participation:show', array('id' => $participation->id)}">{@view~default.alerts.manage.page@}</a>
    <a href="{jurl 'view~participation:edit', array('id' => $participation->id)}">{@view~default.participation.edit@}</a>
    <a href="{jurl 'view~participation:export', array('id' => $participation->id, 'format' => 'csv')}">{@view~default.participation.export@} CSV</a>
    <a href="{jurl 'view~participation:export', array('id' => $participation->id, 'format' => 'geojson')}">{@view~default.participation.export@} GeoJSON</a>
  </p>
  {if $participation->published}<p>{@view~default.participation.moderate.published@} <a href="{$publicUrl|eschtml}">{$publicUrl|eschtml}</a></p>
  {else}<p class="alert alert-warning">{@view~default.participation.moderate.draft@}</p>{/if}
  {if count($deadlines)}<p class="alert alert-warning">{foreach $deadlines as $deadline}{$deadline|eschtml} {/foreach}{@view~default.participation.deadline.export@}</p>{/if}
  <details class="guide-help"><summary>{@view~default.participation.moderate.help@}</summary>
    <ul>{locale_items 'view~default.participation.moderate.help.steps'}</ul>
  </details>
  <nav class="participation-tabs nav nav-tabs">
    {foreach $tabs as $tab}<a class="nav-link{if $tab['current']} active{/if}" href="{jurl 'view~participation:moderate', array('id' => $participation->id, 'status' => $tab['status'])}"{if $tab['current']} aria-current="page"{/if}>{$tab['label']|eschtml} ({$tab['count']})</a>{/foreach}
  </nav>
  {if !count($contributions)}<p>{@view~default.participation.moderate.none@}</p>{/if}
  {foreach $contributions as $item}
  <article class="card card-body mb-3" id="contribution-{$item['id']}">
    <p class="form-text">{$item['id']} · {$item['date']}{if $item['category']} · {$item['category']|eschtml}{/if} · <a href="{$item['mapUrl']|eschtml}" target="_blank">{@view~default.participation.show@}</a></p>
    {if $item['edited']}<p class="participation-text"><strong>{@view~default.participation.original@}</strong> {if $item['text'] === ''}{@view~default.participation.original.deleted@}{else}{$item['text']|eschtml}{/if}</p>{/if}
    <form method="post" action="{jurl 'view~participation:decide'}">
      <input type="hidden" name="id" value="{$item['id']}">
      <input type="hidden" name="participation" value="{$participation->id}">
      <input type="hidden" name="status" value="{$status}">
      <input type="hidden" name="page" value="{$page}">
      <label class="form-label" for="text-{$item['id']}">{@view~default.participation.publishedtext@}</label>
      <textarea class="form-control" id="text-{$item['id']}" name="text" rows="4" maxlength="{$maxText}" required>{$item['publishedText']|eschtml}</textarea>
      <label class="form-label" for="answer-{$item['id']}">{@view~default.participation.answer@}</label>
      <textarea class="form-control" id="answer-{$item['id']}" name="answer" rows="2" maxlength="{$maxText}">{$item['answer']|eschtml}</textarea>
      <div class="participation-actions">
        <button type="submit" name="do" value="approved" class="btn btn-primary">{if $status == 'approved'}{@view~default.alerts.manage.save@}{else}{@view~default.participation.approve@}{/if}</button>
        <button type="submit" name="do" value="rejected" class="btn">{if $status == 'rejected'}{@view~default.alerts.manage.save@}{else}{@view~default.participation.reject@}{/if}</button>
      </div>
      <details class="participation-delete"><summary>{@view~default.participation.delete@}</summary>
        <p>{@view~default.participation.delete.moderator@}</p>
        <button type="submit" name="do" value="delete" class="btn btn-danger">{@view~default.participation.delete.confirm@}</button>
      </details>
    </form>
    {if $item['moderator']}<p class="form-text">{$item['moderator']|eschtml}, {$item['moderated']}</p>{/if}
  </article>
  {/foreach}
  {if $pages > 1}
  <nav class="participation-links">
    {if $page > 1}<a href="{jurl 'view~participation:moderate', array('id' => $participation->id, 'status' => $status, 'page' => $page - 1)}">{@view~default.participation.previous@}</a>{/if}
    <span>{$page} / {$pages}</span>
    {if $page < $pages}<a href="{jurl 'view~participation:moderate', array('id' => $participation->id, 'status' => $status, 'page' => $page + 1)}">{@view~default.participation.next@}</a>{/if}
  </nav>
  {/if}
</main>
