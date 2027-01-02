<h1>{jlocale 'admin~admin.logs.empty.title.'.$what}</h1>
<div class="container">
  <div class="card mb-3">
    <div class="card-body">
      {if $number !== null}<p><strong>{jlocale 'admin~admin.logs.empty.number', array($number)}</strong></p>{/if}
      <p>{@admin~admin.logs.empty.warning@}</p>
      {if $what == 'detail'}
      <p>{@admin~admin.logs.empty.export@}
        <a class="btn btn-sm" href="{jurl 'admin~logs:export'}">{@admin~admin.logs.export.button@}</a></p>
      {/if}

      <form method="post" action="{jurl $action}">
        <input type="hidden" name="token" value="{$token}">
        <label class="form-label" for="logs-empty-word">{jlocale 'admin~admin.logs.empty.type', array($word)}</label>
        <input class="form-control mb-3" id="logs-empty-word" name="word" required autocomplete="off" autocapitalize="characters" style="max-width: 20rem">
        <a class="btn btn-sm" href="{jurl 'admin~logs:index'}">{@admin~admin.logs.empty.cancel@}</a>
        <button type="submit" class="btn btn-sm btn-danger">{@admin~admin.logs.empty.button@}</button>
      </form>
    </div>
  </div>
</div>
