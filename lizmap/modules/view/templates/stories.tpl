<main class="stories">
  <p><a href="{jurl 'view~default:index'}">{@view~default.stories.home@}</a></p>
  <h1>{@view~default.stories.title@}</h1>
  {if $canEdit}
  <details class="guide-help"{if !count($stories)} open{/if}><summary>{@view~default.stories.help.title@}</summary>
    <ol>{locale_items 'view~default.stories.help.steps'}</ol>
  </details>
  <form class="stories-new" method="post" action="{jurl 'view~story:create'}">
    <label for="story-title">{@view~default.stories.new@}</label>
    <div class="story-row">
      <input id="story-title" name="title" type="text" maxlength="200" required>
      <button type="submit">{@view~default.stories.create@}</button>
    </div>
  </form>
  {/if}
  {if count($stories)}
  <ul class="stories-list">
    {foreach $stories as $story}
    <li>
      <h2><a href="{$story['url']|eschtml}">{$story['title']|eschtml}</a></h2>
      {if $story['summary']}<p>{$story['summary']|eschtml}</p>{/if}
      {if $canEdit}
      <p class="stories-actions">
        <span class="story-badge{if !$story['published']} story-draft{/if}">{if $story['published']}{@view~default.stories.published@}{else}{@view~default.stories.draft@}{/if}</span>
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
