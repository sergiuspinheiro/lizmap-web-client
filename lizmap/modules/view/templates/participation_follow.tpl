<main class="alert-page siteinfo-panel">
  <h1>{@view~default.participation.follow@}</h1>
  {if $contribution}
  <p class="alert-message">{$status|eschtml}</p>
  <dl>
    <dt>{@view~default.participation.name@}</dt>
    <dd><a href="{jurl 'view~participation:show', array('id' => $participation->id)}">{$participation->title|eschtml}</a></dd>
    {if $contribution->category}<dt>{@view~default.participation.category@}</dt><dd>{$contribution->category|eschtml}</dd>{/if}
    <dt>{@view~default.participation.text@}</dt>
    <dd class="participation-text">{$contribution->text|eschtml}</dd>
    {if $edited}<dt>{@view~default.participation.publishedtext@}</dt><dd class="participation-text">{$edited|eschtml}</dd>{/if}
    {if $contribution->answer}<dt>{@view~default.participation.answer@}</dt><dd class="participation-text">{$contribution->answer|eschtml}</dd>{/if}
  </dl>
  <p class="siteinfo-hint">{@view~default.participation.follow.help@}</p>
  <details class="participation-delete"><summary>{@view~default.participation.delete.mine@}</summary>
    <form method="post" action="{jurl 'view~participation:follow'}">
      <input type="hidden" name="token" value="{$contribution->token}">
      <p>{@view~default.participation.delete.help@}</p>
      <button type="submit" name="do" value="delete" class="siteinfo-secondary">{@view~default.participation.delete.confirm@}</button>
    </form>
  </details>
  {elseif $deleted}
  <p class="alert-message">{@view~default.participation.deleted@}</p>
  {else}
  <p>{@view~default.participation.unknown@}</p>
  {/if}
  <p><a href="{jurl 'view~default:index'}">{@view~default.home.menu@}</a></p>
</main>
