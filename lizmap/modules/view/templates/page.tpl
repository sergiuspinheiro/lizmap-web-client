{meta_html csstheme 'css/main.css'}
{meta_html csstheme 'css/media.css'}

{include 'view~header'}

<div id="content" class="{if $isFull}page-full{else}container{/if}">
  {jmessage_bootstrap}
  {$MAIN}
  {if !$isFull}
  <footer class="footer">
    <p class="float-end">
      <img src="{$j_themepath.'css/img/logo_footer.png'}" alt=""/>
    </p>
  </footer>
  {/if}
</div>
