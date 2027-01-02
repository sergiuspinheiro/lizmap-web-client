<div id="log-statistics">
  <p class="no-print"><a href="{jurl 'admin~logs:index'}">{@admin~admin.menu.lizmap.logs.label@}</a></p>

  <h1>{@admin~log_statistics.h1@}</h1>
  <p class="no-print">{@admin~log_statistics.lead@}</p>

  <form id="log-filters" class="card card-body mb-3 no-print" method="get" action="{jurl 'admin~log_statistics:index'}">
    <div class="log-filters">
      <div>
        <label class="form-label" for="log-period">{@admin~log_statistics.period@}</label>
        <select class="form-select" id="log-period" name="period">
          {foreach $periods as $option}<option value="{$option['value']|eschtml}"{if $option['selected']} selected{/if}>{$option['label']|eschtml}</option>{/foreach}
        </select>
      </div>
      <div>
        <label class="form-label" for="log-from">{@admin~log_statistics.from@}</label>
        <input class="form-control" id="log-from" type="date" name="from" value="{$from|eschtml}">
      </div>
      <div>
        <label class="form-label" for="log-to">{@admin~log_statistics.to@}</label>
        <input class="form-control" id="log-to" type="date" name="to" value="{$to|eschtml}">
      </div>
      {foreach $filters as $name => $options}
      <div>
        <label class="form-label" for="log-{$name}">{jlocale 'admin~log_statistics.'.$name}</label>
        <select class="form-select" id="log-{$name}" name="{$name}">
          <option value="">{@admin~log_statistics.all@}</option>
          {foreach $options as $option}<option value="{$option['value']|eschtml}"{if $option['selected']} selected{/if}>{$option['label']|eschtml}</option>{/foreach}
        </select>
      </div>
      {/foreach}
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <button type="button" id="log-clear" class="btn btn-sm">{@admin~log_statistics.clear@}</button>
      <button type="button" id="log-print" class="btn btn-sm">{@admin~log_statistics.report@}</button>
      <a id="log-export" class="btn btn-sm" href="{jurl 'admin~log_statistics:export'}">{@admin~log_statistics.export@}</a>
    </div>
  </form>

  <p class="print-only">{$siteName|eschtml}</p>
  <p id="log-summary" class="lead" aria-live="polite"></p>

  <div id="log-result">
    <div id="log-totals" class="log-totals mb-3"></div>

    <section class="card mb-3">
      <h2 class="card-header h5">{@admin~log_statistics.timeline@}</h2>
      <div id="log-timeline" class="card-body"></div>
    </section>

    <div class="log-columns">
      <section class="card mb-3">
        <h2 class="card-header h5">{@admin~log_statistics.by.key@}</h2>
        <div id="log-by-key" class="card-body"></div>
      </section>
      <section class="card mb-3">
        <h2 class="card-header h5">{@admin~log_statistics.by.repository@}</h2>
        <div id="log-by-repository" class="card-body"></div>
      </section>
      <section class="card mb-3">
        <h2 class="card-header h5">{@admin~log_statistics.by.map@}</h2>
        <div id="log-by-map" class="card-body"></div>
      </section>
      <section class="card mb-3">
        <h2 class="card-header h5">{@admin~log_statistics.by.user@}</h2>
        <div id="log-by-user" class="card-body"></div>
      </section>
    </div>

    <section class="card mb-3">
      <h2 class="card-header h5">{@admin~log_statistics.hours@}</h2>
      <div id="log-hours" class="card-body"></div>
    </section>

    <section class="card mb-3">
      <h2 class="card-header h5">{@admin~log_statistics.map.title@}</h2>
      <div class="card-body">
        <div id="log-places-map" hidden></div>
        <div id="log-places"></div>
      </div>
    </section>
  </div>
  <p class="no-print"><small>{@admin~log_statistics.detail.help@}</small></p>
  <div id="log-tooltip" role="status" hidden></div>
</div>
