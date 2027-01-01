<main class="page-text">
  <h1 class="h2">{@view~default.stories.title@}</h1>
  {if $canEdit}
  <details class="guide-help"{if !count($stories)} open{/if}><summary>{@view~default.stories.help.title@}</summary>
    <ol>{locale_items 'view~default.stories.help.steps'}</ol>
  </details>
  <form class="card card-body mb-4" method="post" action="{jurl 'view~story:create'}">
    <label class="form-label" for="story-title">{@view~default.stories.new@}</label>
    <div class="story-row">
      <input class="form-control" id="story-title" name="title" type="text" maxlength="200" required>
      <button type="submit" class="btn btn-primary">{@view~default.stories.create@}</button>
    </div>
  </form>
  {/if}
  {if count($stories)}
  <ul class="list-unstyled">
    {foreach $stories as $story}
    <li class="card card-body mb-3">
      <h2 class="h4"><a href="{$story['url']|eschtml}">{$story['title']|eschtml}</a></h2>
      {if $story['summary']}<p>{$story['summary']|eschtml}</p>{/if}
      {if $canEdit}
      <p class="stories-actions">
        <span class="badge {if $story['published']}text-bg-success{else}text-bg-warning{/if}">{if $story['published']}{@view~default.stories.published@}{else}{@view~default.stories.draft@}{/if}</span>
        <a href="{$story['editUrl']|eschtml}">{@view~default.stories.edit@}</a>
      </p>
      {/if}
    </li>
    {/foreach}
  </ul>
  {else}
  <p>{@view~default.stories.none@}</p>
  {/if}
</main>
