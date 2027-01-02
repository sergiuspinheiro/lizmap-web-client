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
      <div class="log-day">
        <label class="form-label" for="log-from">{@admin~log_statistics.from@}</label>
        <input class="form-control" id="log-from" type="date" name="from" value="{$from|eschtml}">
      </div>
      <div class="log-day">
        <label class="form-label" for="log-to">{@admin~log_statistics.to@}</label>
        <input class="form-control" id="log-to" type="date" name="to" value="{$to|eschtml}">
      </div>
    </div>
    <details id="log-more" class="mt-2">
      <summary>{@admin~log_statistics.filters@}</summary>
      <div class="log-filters mt-2">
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
    </details>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <button type="button" id="log-clear" class="btn btn-sm">{@admin~log_statistics.clear@}</button>
      <button type="button" id="log-print" class="btn btn-sm">{@admin~log_statistics.report@}</button>
      <button type="button" name="format" value="docx" class="btn btn-sm">{@admin~log_statistics.report.docx@}</button>
      <button type="button" name="format" value="odt" class="btn btn-sm">{@admin~log_statistics.report.odt@}</button>
      <a id="log-export" class="btn btn-sm" href="{jurl 'admin~log_statistics:export'}">{@admin~log_statistics.export@}</a>
    </div>
    <details class="mt-3">
      <summary>{@admin~log_statistics.parts@} <span id="log-parts-count"></span></summary>
      <fieldset class="log-parts mt-2">
        <legend class="visually-hidden">{@admin~log_statistics.parts@}</legend>
        {foreach $reportParts as $part => $label}
        <label class="form-check"><input class="form-check-input" type="checkbox" data-part="{$part}" autocomplete="off" checked> {$label|eschtml}</label>
        {/foreach}
      </fieldset>
      <div class="d-flex flex-wrap gap-2 mt-2">
        <button type="button" class="btn btn-sm" data-parts="all">{@admin~log_statistics.parts.all@}</button>
        <button type="button" class="btn btn-sm" data-parts="none">{@admin~log_statistics.parts.none@}</button>
      </div>
      <p class="mb-0 mt-2"><small>{@admin~log_statistics.parts.help@}</small></p>
    </details>
    <details class="mt-3">
      <summary>{@admin~log_statistics.colors@}</summary>
      <div class="log-colors mt-2">
        <label><input type="color" data-color="color" autocomplete="off"> {@admin~log_statistics.colors.main@}</label>
        <fieldset>
          <legend>{@admin~log_statistics.colors.ring@}</legend>
          {foreach $ringColors as $part}<input type="color" data-color="color-{$part}" aria-label="{jlocale 'admin~log_statistics.colors.part', array($part)}" autocomplete="off">{/foreach}
        </fieldset>
        <button type="button" id="log-colors-reset" class="btn btn-sm">{@admin~log_statistics.colors.reset@}</button>
      </div>
      <p class="mb-0"><small>{@admin~log_statistics.colors.help@}</small></p>
    </details>
  </form>

  <p id="log-site" class="print-only">{$siteName|eschtml}</p>
  <p id="log-caption" class="print-only lead"></p>
  <div class="log-current no-print">
    <p id="log-summary" class="lead" aria-live="polite"></p>
    <div id="log-chips"></div>
    <span id="log-loading" role="status" hidden><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> {@admin~log_statistics.loading@}</span>
  </div>

  <div id="log-result">
    <div id="log-totals" class="log-totals mb-3"></div>

    <section class="card mb-3">
      <div class="card-header"><h2 class="h5 mb-0">{@admin~log_statistics.summary@}</h2></div>
      <div class="card-body">
        <ul id="log-sentences" class="mb-2"></ul>
        <details class="no-print">
          <summary>{@admin~log_statistics.reading@}</summary>
          <ul class="mb-0">
            <li>{@admin~log_statistics.reading.maps@}</li>
            <li>{@admin~log_statistics.reading.users@}</li>
            <li>{@admin~log_statistics.reading.compared@}</li>
            <li>{@admin~log_statistics.reading.averages@}</li>
            <li>{@admin~log_statistics.detail.help@}</li>
          </ul>
        </details>
      </div>
    </section>

    <section class="card mb-3">
      <div class="card-header log-header">
        <h2 class="h5">{@admin~log_statistics.timeline@}</h2>
        <div class="log-tools no-print">
          <select class="form-select form-select-sm" data-chart="timeline" aria-label="{@admin~log_statistics.chart.type@} - {@admin~log_statistics.timeline@}" autocomplete="off">
            <option value="columns">{@admin~log_statistics.chart.columns@}</option>
            <option value="line">{@admin~log_statistics.chart.line@}</option>
            <option value="area">{@admin~log_statistics.chart.area@}</option>
            <option value="calendar">{@admin~log_statistics.chart.calendar@}</option>
            <option value="key">{@admin~log_statistics.by.key@}</option>
            <option value="previous">{@admin~log_statistics.chart.previous@}</option>
          </select>
          <button type="button" class="btn btn-sm" data-turn="timeline" hidden></button>
          <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
        </div>
      </div>
      <div id="log-timeline" class="card-body"></div>
    </section>

    <div class="log-columns">
      <section class="card mb-3">
        <div class="card-header log-header">
          <h2 class="h5">{@admin~log_statistics.by.key@}</h2>
          <div class="log-tools no-print">
            <select class="form-select form-select-sm" data-chart="key" aria-label="{@admin~log_statistics.chart.type@} - {@admin~log_statistics.by.key@}" autocomplete="off">
              <option value="bars">{@admin~log_statistics.chart.bars@}</option>
              <option value="pie">{@admin~log_statistics.chart.pie@}</option>
              <option value="tiles">{@admin~log_statistics.chart.tiles@}</option>
              <option value="table">{@admin~log_statistics.chart.table@}</option>
            </select>
            <button type="button" class="btn btn-sm" data-turn="key" hidden></button>
            <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
          </div>
        </div>
        <div id="log-by-key" class="card-body"></div>
      </section>
      <section class="card mb-3">
        <div class="card-header log-header">
          <h2 class="h5">{@admin~log_statistics.by.repository@}</h2>
          <div class="log-tools no-print">
            <select class="form-select form-select-sm" data-chart="repository" aria-label="{@admin~log_statistics.chart.type@} - {@admin~log_statistics.by.repository@}" autocomplete="off">
              <option value="bars">{@admin~log_statistics.chart.bars@}</option>
              <option value="pie">{@admin~log_statistics.chart.pie@}</option>
              <option value="tiles">{@admin~log_statistics.chart.tiles@}</option>
              <option value="table">{@admin~log_statistics.chart.table@}</option>
            </select>
            <button type="button" class="btn btn-sm" data-turn="repository" hidden></button>
            <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
          </div>
        </div>
        <div id="log-by-repository" class="card-body"></div>
      </section>
      <section class="card mb-3">
        <div class="card-header log-header">
          <h2 class="h5">{@admin~log_statistics.by.map@}</h2>
          <div class="log-tools no-print">
            <select class="form-select form-select-sm" data-chart="map" aria-label="{@admin~log_statistics.chart.type@} - {@admin~log_statistics.by.map@}" autocomplete="off">
              <option value="bars">{@admin~log_statistics.chart.bars@}</option>
              <option value="pie">{@admin~log_statistics.chart.pie@}</option>
              <option value="tiles">{@admin~log_statistics.chart.tiles@}</option>
              <option value="table">{@admin~log_statistics.chart.table@}</option>
            </select>
            <button type="button" class="btn btn-sm" data-turn="map" hidden></button>
            <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
          </div>
        </div>
        <div id="log-by-map" class="card-body"></div>
      </section>
      <section class="card mb-3">
        <div class="card-header log-header">
          <h2 class="h5">{@admin~log_statistics.by.user@}</h2>
          <div class="log-tools no-print">
            <select class="form-select form-select-sm" data-chart="user" aria-label="{@admin~log_statistics.chart.type@} - {@admin~log_statistics.by.user@}" autocomplete="off">
              <option value="bars">{@admin~log_statistics.chart.bars@}</option>
              <option value="pie">{@admin~log_statistics.chart.pie@}</option>
              <option value="tiles">{@admin~log_statistics.chart.tiles@}</option>
              <option value="table">{@admin~log_statistics.chart.table@}</option>
            </select>
            <button type="button" class="btn btn-sm" data-turn="user" hidden></button>
            <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
          </div>
        </div>
        <div id="log-by-user" class="card-body"></div>
      </section>
    </div>

    <section class="card mb-3">
      <div class="card-header"><h2 class="h5 mb-0">{@admin~log_statistics.unopened@}</h2></div>
      <div class="card-body">
        <p class="no-print"><small>{@admin~log_statistics.unopened.help@}</small></p>
        <div id="log-unopened"></div>
      </div>
    </section>

    <section class="card mb-3">
      <div class="card-header log-header">
        <h2 class="h5">{@admin~log_statistics.hours@}</h2>
        <div class="log-tools no-print">
          <select class="form-select form-select-sm" data-chart="hours" aria-label="{@admin~log_statistics.chart.type@} - {@admin~log_statistics.hours@}" autocomplete="off">
            <option value="grid">{@admin~log_statistics.chart.grid@}</option>
            <option value="hour">{@admin~log_statistics.chart.hour@}</option>
            <option value="weekday">{@admin~log_statistics.chart.weekday@}</option>
          </select>
          <button type="button" class="btn btn-sm" data-turn="hours" hidden></button>
          <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
        </div>
      </div>
      <div id="log-hours" class="card-body"></div>
    </section>

    <section class="card mb-3">
      <div class="card-header log-header">
        <h2 class="h5">{@admin~log_statistics.map.title@}</h2>
        <div class="log-tools no-print">
          <select class="form-select form-select-sm" data-chart="places" aria-label="{@admin~log_statistics.places@}" autocomplete="off">
            <option value="regions">{@admin~log_statistics.places.regions@}</option>
            <option value="countries">{@admin~log_statistics.places.countries@}</option>
          </select>
          <button type="button" class="btn btn-sm log-save">{@admin~log_statistics.image@}</button>
        </div>
      </div>
      <div class="card-body">
        <div id="log-places-map" hidden></div>
        <p id="log-no-base" class="alert alert-warning no-print" hidden>{@admin~log_statistics.map.nobase@}</p>
        <div id="log-places"></div>
        <p id="log-credit" class="mb-0" hidden><small><a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a></small></p>
      </div>
    </section>
  </div>
  <div id="log-tooltip" role="status" hidden></div>
</div>
