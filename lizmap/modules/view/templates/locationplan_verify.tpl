<main class="page-text">
  <h1 class="h2">{@view~locationplan.verify.title@}</h1>
  <p>{@view~locationplan.verify.lead@}</p>
  {if $message}<p class="alert alert-{$status}" role="{if $status == 'danger'}alert{else}status{/if}">{$message|eschtml}</p>{/if}
  <form method="post" action="{jurl 'view~locationplan:verify'}" enctype="multipart/form-data">
    <label class="form-label" for="plan-file">{@view~locationplan.verify.file@}</label>
    <input class="form-control" id="plan-file" name="file" type="file" accept="application/pdf,.pdf" aria-describedby="plan-file-help">
    <p id="plan-file-help" class="form-text">{@view~locationplan.verify.file.help@}</p>
    <label class="form-label" for="plan-number">{@view~locationplan.verify.number@}</label>
    <input class="form-control" id="plan-number" name="number" maxlength="20" placeholder="2027/00012" value="{$number|eschtml}" aria-describedby="plan-number-help">
    <p id="plan-number-help" class="form-text">{@view~locationplan.verify.number.help@}</p>
    <button type="submit" class="btn btn-primary">{@view~locationplan.verify.button@}</button>
  </form>
</main>
