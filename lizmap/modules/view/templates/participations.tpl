<main class="alert-page siteinfo-panel">
  <p><a href="{jurl 'view~default:index'}">{@view~default.home.menu@}</a></p>
  <h1>{@view~default.participation.title@}</h1>
  <p>{@view~default.participation.lead@}</p>
  {if $canManage}
  <details class="guide-help"{if !count($items)} open{/if}><summary>{@view~default.participation.help.title@}</summary>
    <ol>{locale_items 'view~default.participation.help.steps'}</ol>
  </details>
  {if !count($items)}<p>{@view~default.participation.help.empty@}</p>{/if}
  <p><a class="participation-button" href="{jurl 'view~participation:edit'}">{@view~default.participation.new@}</a></p>
  {/if}
  {foreach $items as $item}
  <div class="siteinfo-card">
    <h2><a href="{jurl 'view~participation:show', array('id' => $item['id'])}">{$item['title']|eschtml}</a></h2>
    <p class="siteinfo-hint">{$item['period']|eschtml}</p>
    {if $canManage}<p><a href="{jurl 'view~participation:moderate', array('id' => $item['id'])}">{@view~default.participation.moderate@}</a>{if $item['pending']} <strong>({$item['pending']} {@view~default.participation.waiting@})</strong>{/if}</p>{/if}
  </div>
  {/foreach}
</main>
