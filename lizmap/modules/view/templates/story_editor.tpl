<div class="story-editor">
  <main class="story-editor-text">
    <p class="story-nav"><a href="{jurl 'view~story:index'}">{@view~default.stories.title@}</a></p>
    <details class="guide-help"{if $isNew} open{/if}><summary>{@view~default.story.editor.help.title@}</summary>
      <ol>{locale_items 'view~default.story.editor.help.steps'}</ol>
    </details>
    <div id="story-editor"></div>
  </main>
  <section class="story-editor-map" aria-label="{@view~default.story.map.label@}">
    <div id="story-map-bar" class="story-map-bar"></div>
    <div id="story-frames"></div>
  </section>
</div>
