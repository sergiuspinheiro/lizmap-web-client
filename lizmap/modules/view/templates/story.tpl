<div class="story{if $withMap} story-with-map{/if}">
  <main class="story-text">
    <header class="story-opening">
      <p class="story-nav"><a href="{jurl 'view~story:index'}">{@view~default.stories.title@}</a>{if $editUrl} <a href="{$editUrl|eschtml}">{@view~default.stories.edit@}</a>{/if}{if !$published} <span class="badge text-bg-warning">{@view~default.stories.draft@}</span>{/if}</p>
      <h1 class="h2">{$title|eschtml}</h1>
      {foreach $summary as $paragraph}<p class="story-summary">{$paragraph|eschtml}</p>{/foreach}
      <button type="button" id="story-slides" aria-pressed="false" hidden class="btn">{@view~default.story.slides@}</button>
    </header>
    {foreach $steps as $index => $step}
    <section class="story-step" id="step-{$index + 1}"{if $step['title']} aria-labelledby="step-title-{$index + 1}"{/if}>
      <div class="story-step-content">
        {if $step['title']}<h2 class="h4" id="step-title-{$index + 1}">{$step['title']|eschtml}</h2>{/if}
        {foreach $step['paragraphs'] as $paragraph}<p>{$paragraph|eschtml}</p>{/foreach}
        {if $step['imageUrl']}<img src="{$step['imageUrl']|eschtml}" alt="{$step['imageAlt']|eschtml}" loading="lazy">{/if}
        <div class="story-legend"></div>
        {if $step['note']}<p class="story-note">{$step['note']|eschtml}</p>{/if}
        {if $step['linkUrl']}<p><a href="{$step['linkUrl']|eschtml}" target="_blank" rel="noopener noreferrer">{$step['linkLabel']|eschtml}</a></p>{/if}
        {if $step['source']}<p class="story-source">{@view~default.story.source@} {$step['source']|eschtml}</p>{/if}
      </div>
    </section>
    {/foreach}
    {if count($credits)}<footer class="story-credits">{foreach $credits as $paragraph}<p>{$paragraph|eschtml}</p>{/foreach}</footer>{/if}
  </main>
  {if $withMap}
  <section class="story-map" aria-label="{@view~default.story.map.label@}">
    <div id="story-frames"></div>
    <a id="story-full" class="btn" target="_blank" rel="noopener" hidden>{@view~default.story.map.full@}</a>
    <p id="story-status" role="status">{@view~default.story.map.loading@}</p>
  </section>
  {/if}
</div>
<nav id="story-controls" class="story-controls" aria-label="{@view~default.story.slides.controls@}" hidden>
  <button type="button" id="story-previous" class="btn">{@view~default.story.previous@}</button>
  <span id="story-count" aria-live="polite"></span>
  <button type="button" id="story-next" class="btn">{@view~default.story.next@}</button>
</nav>
