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
  <form class="participation-filter" method="get" action="{jurl 'view~participation:moderate'}" role="search">
    <input type="hidden" name="id" value="{$participation->id}">
    <input type="hidden" name="status" value="{$status}">
    <div><label class="form-label" for="moderate-search">{@view~default.participation.search@}</label>
      <input class="form-control" id="moderate-search" name="search" type="search" maxlength="100" value="{$search|eschtml}"></div>
    {if count($categories)}<div><label class="form-label" for="moderate-category">{@view~default.participation.category@}</label>
      <select class="form-select" id="moderate-category" name="category">
        <option value="">{@view~default.participation.search.all@}</option>
        {foreach $categories as $name}<option value="{$name|eschtml}"{if $name === $category} selected{/if}>{$name|eschtml}</option>{/foreach}
      </select></div>{/if}
    <button type="submit" class="btn">{@view~default.participation.search.button@}</button>
  </form>
  {if $search !== '' || $category !== ''}<p role="status">{jlocale 'view~default.participation.search.count', array($count)} <a href="{jurl 'view~participation:moderate', array('id' => $participation->id, 'status' => $status)}">{@view~default.participation.search.clear@}</a></p>{/if}
  {if count($contributions) > 1}
  <form id="moderate-all" class="participation-all" method="post" action="{jurl 'view~participation:decide'}">
    <input type="hidden" name="participation" value="{$participation->id}">
    <input type="hidden" name="status" value="{$status}">
    <input type="hidden" name="page" value="{$page}">
    <input type="hidden" name="search" value="{$search|eschtml}">
    <input type="hidden" name="category" value="{$category|eschtml}">
    <label class="form-check"><input class="form-check-input" type="checkbox" onchange="for (const box of document.querySelectorAll('.moderate-box')) box.checked = this.checked"> {@view~default.participation.all.select@}</label>
    {if $status != 'approved'}<button type="submit" name="do" value="approved-all" class="btn">{@view~default.participation.all.approve@}</button>{/if}
    {if $status != 'rejected'}<button type="submit" name="do" value="rejected-all" class="btn">{@view~default.participation.all.reject@}</button>{/if}
    <p class="form-text">{@view~default.participation.all.help@}</p>
  </form>
  {/if}
  {if !count($contributions)}<p>{@view~default.participation.moderate.none@}</p>{/if}
  {foreach $contributions as $item}
  <article class="card card-body mb-3" id="contribution-{$item['id']}">
    {if count($contributions) > 1}<label class="form-check"><input class="form-check-input moderate-box" type="checkbox" form="moderate-all" name="selected[{$item['id']}]" value="1"> {jlocale 'view~default.participation.all.one', array($item['id'])}</label>
    <input type="hidden" form="moderate-all" name="versions[{$item['id']}]" value="{$item['version']|eschtml}">{/if}
    <p class="form-text">{$item['id']} · {$item['date']}{if $item['category']} · {$item['category']|eschtml}{/if} · <a href="{$item['mapUrl']|eschtml}" target="_blank">{@view~default.participation.show@}</a></p>
    {if $item['edited']}<p class="participation-text"><strong>{@view~default.participation.original@}</strong> {if $item['text'] === ''}{@view~default.participation.original.deleted@}{else}{$item['text']|eschtml}{/if}</p>{/if}
    <form method="post" action="{jurl 'view~participation:decide'}">
      <input type="hidden" name="id" value="{$item['id']}">
      <input type="hidden" name="participation" value="{$participation->id}">
      <input type="hidden" name="status" value="{$status}">
      <input type="hidden" name="page" value="{$page}">
      <input type="hidden" name="search" value="{$search|eschtml}">
      <input type="hidden" name="category" value="{$category|eschtml}">
      <input type="hidden" name="version" value="{$item['version']|eschtml}">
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
    {if $page > 1}<a href="{jurl 'view~participation:moderate', array('id' => $participation->id, 'status' => $status, 'page' => $page - 1, 'search' => $search, 'category' => $category)}">{@view~default.participation.previous@}</a>{/if}
    <span>{$page} / {$pages}</span>
    {if $page < $pages}<a href="{jurl 'view~participation:moderate', array('id' => $participation->id, 'status' => $status, 'page' => $page + 1, 'search' => $search, 'category' => $category)}">{@view~default.participation.next@}</a>{/if}
  </nav>
  {/if}
</main>
