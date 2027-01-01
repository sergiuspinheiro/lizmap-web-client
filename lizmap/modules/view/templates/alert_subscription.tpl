<main class="page-text">
  <h1 class="h2">{@view~default.alerts.title@}</h1>
  {if $message}<p role="status" class="alert alert-success">{$message|eschtml}</p>{/if}
  {if $subscription}
  <dl>
    <dt>{@view~default.alerts.email@}</dt><dd>{$subscription->email|eschtml}</dd>
    <dt>{@view~default.alerts.zone@}</dt><dd>{$subscription->radius} m, {$subscription->lat}, {$subscription->lon}</dd>
    <dt>{@view~default.alerts.themes@}</dt><dd>{foreach $labels as $label}{$label|eschtml}<br>{/foreach}</dd>
    {if $subscription->confirmed}<dt>{@view~default.alerts.until@}</dt><dd>{$expires}</dd>{/if}
  </dl>
  <form method="post" action="{jurl 'view~alert:subscription'}">
    <input type="hidden" name="token" value="{$subscription->token}">
    {if !$subscription->confirmed}<button type="submit" name="do" value="confirm" class="btn btn-primary">{@view~default.alerts.confirm@}</button>{/if}
    {if $isEnding}<button type="submit" name="do" value="renew" class="btn btn-primary">{@view~default.alerts.renew@}</button>{/if}
    <button type="submit" name="do" value="delete" class="btn btn-danger">{@view~default.alerts.delete@}</button>
  </form>
  {elseif !$message}
  <p>{@view~default.alerts.unknown@}</p>
  {/if}
</main>
