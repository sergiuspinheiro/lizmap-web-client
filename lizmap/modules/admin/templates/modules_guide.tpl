<h1>{@admin~modules_guide.title@}</h1>
<p class="lead">{@admin~modules_guide.lead@}</p>
<p><a href="{jurl 'admin~modules:index'}">{@admin~modules_guide.back@}</a></p>

<div class="guide">
  <nav class="guide-modules" aria-label="{@admin~modules_guide.modules@}">
    <ul>
    {foreach $modules as $name => $module}
      <li><a href="{jurl 'admin~modules:guide', array('name' => $name)}"{if $name == $current} aria-current="page"{/if}>{$module['label']|eschtml}
        <span class="guide-state guide-{$module['state']}">{if $module['state'] == 'on'}{@admin~modules_guide.state.on@}{elseif $module['state'] == 'off'}{@admin~modules_guide.state.off@}{else}{@admin~modules_guide.state.incomplete@}{/if}</span></a></li>
    {/foreach}
    </ul>
  </nav>

  <article class="guide-module">
    <h2>{$modules[$current]['label']|eschtml}</h2>
    {if $modules[$current]['state'] == 'off' || count($modules[$current]['missing'])}
    <div class="guide-missing">
      {if $modules[$current]['state'] == 'off'}<p>{@admin~modules_guide.missing.off@}</p>{/if}
      {if count($modules[$current]['missing'])}
      <p><strong>{@admin~modules_guide.missing@}</strong></p>
      <ul>{foreach $modules[$current]['missing'] as $text}<li>{$text|eschtml}</li>{/foreach}</ul>
      {/if}
    </div>
    {/if}

    {foreach $advices as $advice}<p class="alert alert-info">{jlocale 'admin~modules_guide.optional.'.$advice}</p>{/foreach}

    <h3>{@admin~modules_guide.result@}</h3>
    <p>{jlocale 'admin~modules_guide.'.$current.'.result'}</p>
    {if $example}
    <figure><a href="{$example}" target="_blank"><img src="{$example}" alt="" loading="lazy"></a>
      <figcaption>{@admin~modules_guide.example@}</figcaption></figure>
    {/if}

    <h3>{@admin~modules_guide.where@}</h3>
    <p>{jlocale 'admin~modules_guide.'.$current.'.where'}</p>

    <h3>{@admin~modules_guide.steps@}</h3>
    <ol class="guide-steps">{locale_items 'admin~modules_guide.'.$current.'.steps'}</ol>
    <p class="guide-links">
      {if $withSettings}<a class="btn btn-primary" href="{jurl 'admin~modules:index'}#settings-{$current}">{@admin~modules_guide.section@}</a>{/if}
      <a class="btn {if $withSettings}btn-outline-secondary{else}btn-primary{/if}" href="{jurl 'admin~modules:index'}#module-{$current}">{@admin~modules_guide.settings@}</a>
      {if $page}<a class="btn btn-outline-secondary" href="{$page|eschtml}">{if $current == 'alerts'}{@admin~modules_guide.page.alerts@}{elseif $current == 'participation'}{@admin~modules_guide.page.participation@}{elseif $current == 'documents'}{@admin~modules_guide.page.documents@}{else}{@admin~modules_guide.page.stories@}{/if}</a>{/if}
    </p>

    {if $withCheck}
    <section id="check">
      <h3>{@admin~modules_guide.check@}</h3>
      <p>{@admin~modules_guide.check.lead@}</p>
      {if !count($maps)}<p class="guide-missing">{@admin~modules_guide.check.nomap@}</p>{else}
      <form method="get" action="{jurl 'admin~modules:guide'}#check" class="guide-check">
        <input type="hidden" name="name" value="{$current}">
        <label for="guide-map">{@admin~modules_guide.check.map@}</label>
        <select id="guide-map" name="map" class="form-select" required>
          <option value=""></option>
          {foreach $maps as $key => $title}<option value="{$key|eschtml}"{if $key == $map} selected{/if}>{$title|eschtml}</option>{/foreach}
        </select>
        <button type="submit" class="btn btn-primary">{@admin~modules_guide.check.button@}</button>
      </form>
      {/if}
      {if $check}
        {if count($check['notes'])}
        <ul class="guide-notes">{foreach $check['notes'] as $note}<li class="guide-{$note['status']}">{$note['text']|eschtml}</li>{/foreach}</ul>
        {/if}
        {if count($check['layers'])}
        <table class="table guide-layers">
          <thead><tr><th>{@admin~modules_guide.check.layer@}</th><th>{@admin~modules_guide.check.state@}</th><th>{@admin~modules_guide.check.fix@}</th></tr></thead>
          <tbody>
          {foreach $check['layers'] as $layer}
            <tr>
              <th scope="row">{$layer['title']|eschtml}{if $layer['name'] != $layer['title']}<br><small>{$layer['name']|eschtml}</small>{/if}</th>
              <td><span class="guide-state guide-{$layer['status']}">{jlocale 'admin~modules_guide.status.'.$layer['status']}</span></td>
              <td>{foreach $layer['reasons'] as $reason}<p>{jlocale 'admin~modules_guide.reason.'.$reason}</p>{/foreach}</td>
            </tr>
          {/foreach}
          </tbody>
        </table>
        {/if}
        <p>{@admin~modules_guide.check.update@}</p>
        <p class="guide-links">
          {if $pageUrl}<a class="btn btn-outline-secondary" href="{$pageUrl|eschtml}" target="_blank">{@admin~modules_guide.check.openpage@}</a>{/if}
          <a class="btn btn-outline-secondary" href="{$mapUrl|eschtml}" target="_blank">{@admin~modules_guide.check.open@}</a>
        </p>
      {elseif $map}
      <p class="guide-missing">{@admin~modules_guide.check.denied@}</p>
      {/if}
    </section>
    {/if}

    <h3>{@admin~modules_guide.tips@}</h3>
    <ul>{locale_items 'admin~modules_guide.'.$current.'.tips'}</ul>
  </article>
</div>
