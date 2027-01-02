{jmessage_bootstrap}

<p><a href="{jurl 'admin~modules:index'}">{@admin~modules_guide.back@}</a></p>

<div class="guide">
  <nav class="guide-modules" aria-label="{@admin~modules_guide.modules@}">
    {foreach $groups as $group => $modules}
    <h2>{jlocale 'admin~modules_guide.group.'.$group}</h2>
    <ul>
    {foreach $modules as $name => $module}
      <li><a href="{jurl 'admin~modules:guide', array('name' => $name)}"{if $name == $current} aria-current="page"{/if}>{$module['label']|eschtml}
        <span class="guide-state guide-{$module['state']}">{jlocale 'admin~modules_guide.state.'.$module['state']}</span></a></li>
    {/foreach}
    </ul>
    {/foreach}
  </nav>

  <article class="guide-module">
    <h1>{$label|eschtml}</h1>
    <p class="lead">{jlocale 'admin~modules_guide.'.$current.'.result'}</p>
    <p><strong>{@admin~modules_guide.where@}:</strong> {jlocale 'admin~modules_guide.'.$current.'.where'}</p>
    {if $example}
    <details class="guide-example"><summary>{@admin~modules_guide.example@}</summary>
      <a href="{$example}" target="_blank"><img src="{$example}" alt="" loading="lazy"></a></details>
    {/if}

    <h2>{@admin~modules_guide.steps@}</h2>
    <ol class="guide-steps">
    {foreach $steps as $step}
      <li class="guide-step guide-step-{$step['state']}">
        <div>
          <strong>{$step['text']|eschtml}</strong>
          <div class="guide-step-info"><span class="guide-state">{jlocale 'admin~modules_guide.step.'.$step['state']}</span> · {jlocale 'admin~modules_guide.place.'.$step['place']}</div>
          {if $step['how'] !== ''}<details><summary>{@admin~modules_guide.step.how@}</summary><p>{$step['how']|eschtml}</p></details>{/if}
        </div>
        {if $step['url'] !== ''}<a class="btn btn-sm {if $step['state'] == 'todo'}btn-primary{else}btn-outline-secondary{/if}" href="{$step['url']|eschtml}">{jlocale 'admin~modules_guide.step.'.$step['button']}<span class="visually-hidden">: {$step['text']|eschtml}</span></a>{/if}
      </li>
    {/foreach}
    </ol>

    {if $sharedServices !== null}
    <section id="services">
      <h2>{@admin~catalog_services.h1@}</h2>
      <p>{@admin~catalog_services.summary@}</p>
      {if count($sharedServices)}
      <ul>{foreach $sharedServices as $service}<li>{$service['title']|eschtml}{if $service['test'] && !$service['test']['ok']} <span class="guide-state guide-error">{@admin~catalog_services.test.failed@}</span>{/if}</li>{/foreach}</ul>
      {else}<p>{@admin~catalog_services.none@}</p>{/if}
      <p><a class="btn btn-outline-secondary" href="{jurl 'admin~catalog_services:index'}">{if $canUpdate}{@admin~catalog_services.manage@}{else}{@admin~catalog_services.see@}{/if}</a></p>
    </section>
    {/if}

    {if $canUpdate}
    {form $form, 'admin~modules:save', array('name' => $current), 'htmlbootstrap'}
    {if $withSettings}
    <section id="options">
      <h2>{@admin~modules_guide.options@}</h2>
      {include 'admin~modules_settings'}
    </section>
    {/if}
    <section id="access">
      <h2>{@admin~modules_guide.access@}</h2>
      {include 'admin~modules_projects'}
      {include 'admin~modules_table'}
    </section>
    <div class="form-actions">{formsubmit '_submit'}</div>
    {/form}
    {include 'admin~modules_script'}
    {/if}

    {if $withCheck}
    <section id="check">
      <h2>{@admin~modules_guide.check@}</h2>
      <p>{@admin~modules_guide.check.lead@}</p>
      {if !count($maps)}<p class="guide-missing">{@admin~modules_guide.check.nomap@}</p>{else}
      <p><a class="btn btn-primary" href="{jurl 'admin~modules:guide', array('name' => $current, 'check' => 'all')}#check">{@admin~modules_guide.check.all@}</a></p>
      {if $checks !== null}
      {if !count($checks)}<p class="guide-missing">{@admin~modules_guide.check.all.none@}</p>{else}
      <table class="table guide-layers">
        <thead><tr><th>{@admin~modules_guide.check.map@}</th><th>{@admin~modules_guide.check.state@}</th><th>{@admin~modules_guide.check.fix@}</th></tr></thead>
        <tbody>
        {foreach $checks as $row}
          <tr>
            <th scope="row">{$row['title']|eschtml}</th>
            <td><span class="guide-state guide-{$row['status']}">{jlocale 'admin~modules_guide.status.'.$row['status']}</span></td>
            <td>{if $row['text'] !== ''}<p>{$row['text']|eschtml}</p>{/if}{if $row['url'] !== ''}<a href="{$row['url']|eschtml}">{@admin~modules_guide.check.detail@}<span class="visually-hidden">: {$row['title']|eschtml}</span></a>{/if}</td>
          </tr>
        {/foreach}
        </tbody>
      </table>
      {/if}
      {/if}
      <form method="get" action="{jurl 'admin~modules:guide'}#check" class="guide-check">
        <input type="hidden" name="name" value="{$current}">
        <label for="guide-map">{@admin~modules_guide.check.one@}</label>
        <select id="guide-map" name="map" class="form-select" required>
          <option value=""></option>
          {foreach $maps as $key => $title}<option value="{$key|eschtml}"{if $key == $map} selected{/if}>{$title|eschtml}</option>{/foreach}
        </select>
        <button type="submit" class="btn btn-outline-secondary">{@admin~modules_guide.check.button@}</button>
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

    <h2>{@admin~modules_guide.tips@}</h2>
    <ul>{locale_items 'admin~modules_guide.'.$current.'.tips'}</ul>
  </article>
</div>
