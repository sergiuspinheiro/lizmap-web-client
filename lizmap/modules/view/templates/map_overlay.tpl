<div id="overlay-container" class="overlay-analysis">
    <div class="menu-content">
        <lizmap-overlay-analysis url="{jurl 'lizmap~overlay:analyse'}" export-url="{jurl 'lizmap~overlay:export'}"
            {if $withNeighbours}neighbours-url="{jurl 'lizmap~overlay:neighbours'}"{/if}
            {if $withIsochrones}isochrones-url="{jurl 'lizmap~overlay:isochrones'}"{/if}
            {if $withAssistant}ai-url="{jurl 'lizmap~overlay:assistant'}" ai-job-url="{jurl 'lizmap~overlay:job'}"{/if}></lizmap-overlay-analysis>
    </div>
</div>
