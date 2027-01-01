{* What the folders of elevation data have, the maps they cover, and the command which prepares them *}
{foreach $elevation as $data}
<div class="module-layers-kind">
  <div class="fw-bold">{$data['folder']|eschtml}</div>
  {if $data['problem'] !== ''}<p class="text-danger">{jlocale 'admin~modules.view3d.problem.'.$data['problem']}</p>{else}
  {if count($data['unreadable'])}<p class="text-danger">{jlocale 'admin~modules.view3d.unreadable', array(implode(', ', $data['unreadable']))}</p>{/if}
  <dl class="view3d-found">
    <div><dt>{@admin~modules.view3d.terrain@}</dt><dd>{@admin~modules.view3d.yes@}</dd></div>
    <div><dt>{@admin~modules.view3d.surface@}</dt><dd>{if $data['surface']}{@admin~modules.view3d.yes@}{else}{@admin~modules.view3d.no@}{/if}</dd></div>
    <div><dt>{@admin~modules.view3d.buildings@}</dt><dd>{if $data['buildings']}{$data['buildings']}{else}{@admin~modules.view3d.no@}{/if}</dd></div>
    <div><dt>{@admin~modules.view3d.points@}</dt><dd>{if $data['points']}{@admin~modules.view3d.yes@}{else}{@admin~modules.view3d.no@}{/if}</dd></div>
    <div><dt>{@admin~modules.view3d.resolution@}</dt><dd>{$data['resolution']} m</dd></div>
    <div><dt>{@admin~modules.view3d.area@}</dt><dd>{=round($data['area'], 1)} km² ({$data['crs']|eschtml})</dd></div>
    <div><dt>{@admin~modules.view3d.source@}</dt><dd>{$data['source']|eschtml}</dd></div>
    <div><dt>{@admin~modules.view3d.date@}</dt><dd>{=date('Y-m-d H:i', $data['date'])}</dd></div>
  </dl>{/if}
</div>
{/foreach}

<div id="view3d-maps" class="module-layers-kind">
  <div class="fw-bold">{@admin~modules.view3d.maps@}</div>
  {if count($covered)}
  <ul>{foreach $covered as $place}<li data-map="{$place['id']|eschtml}">{$place['title']|eschtml}{if $place['given']} <span class="form-text">({@admin~modules.view3d.maps.given@})</span>{/if}</li>{/foreach}</ul>
  <button type="button" class="btn btn-outline-secondary">{@admin~modules.view3d.maps.give@}</button>
  {else}<p>{@admin~modules.view3d.maps.none@}</p>{/if}
  <p class="form-text">{@admin~modules.view3d.maps.help@}</p>
</div>

<details id="view3d-prepare" class="module-layers-kind" data-script="{$script|eschtml}"{if !count($covered)} open{/if}>
  <summary class="fw-bold">{@admin~modules.view3d.prepare@}</summary>
  <p class="form-text">{@admin~modules.view3d.prepare.help@}</p>
  <label>{@admin~modules.view3d.prepare.terrain@} <input type="text" class="form-control" data-option="terrain" placeholder="/srv/dgt/MDT-50cm"></label>
  <label>{@admin~modules.view3d.prepare.surface@} <input type="text" class="form-control" data-option="surface" placeholder="/srv/dgt/MDS-50cm"></label>
  <label>{@admin~modules.view3d.prepare.buildings@} <input type="text" class="form-control" data-option="buildings" placeholder="/srv/dgt/edificios.gpkg"></label>
  <label>{@admin~modules.view3d.prepare.points@} <input type="text" class="form-control" data-option="points" placeholder="/srv/dgt/LAZ"></label>
  <label>{@admin~modules.view3d.prepare.source@} <input type="text" class="form-control" data-option="source" value="Direção-Geral do Território, LiDAR 2024"></label>
  <label>{@admin~modules.view3d.prepare.output@} <input type="text" class="form-control" data-option="output" value="/srv/lizmap-3d"></label>
  <div class="fw-bold mt-2">{@admin~modules.view3d.prepare.command@}</div>
  <pre data-incomplete="{@admin~modules.view3d.prepare.incomplete@}" data-needsurface="{@admin~modules.view3d.prepare.needsurface@}"></pre>
  <button type="button" class="btn btn-outline-secondary">{@admin~modules.view3d.prepare.copy@}</button>
  <span class="form-text" role="status" data-copied="{@admin~modules.view3d.prepare.copied@}"></span>
</details>
<script>
{literal}
document.addEventListener('DOMContentLoaded', () => {
    // Give the module to the maps of the area, and save
    const maps = document.getElementById('view3d-maps');
    maps.querySelector('button')?.addEventListener('click', event => {
        const form = event.target.closest('form');
        document.querySelector('#module-view3d .module-projects')
            .dispatchEvent(new CustomEvent('giveprojects', {detail: [...maps.querySelectorAll('[data-map]')].map(item => item.dataset.map)}));
        form.querySelector('input[name="view3d"]').checked = true;
        form.querySelector('.form-actions [type="submit"]').click();
    });

    const prepare = document.getElementById('view3d-prepare');
    const command = prepare.querySelector('pre');
    const copy = prepare.querySelector('button');
    const status = prepare.querySelector('[role="status"]');
    const option = name => prepare.querySelector('[data-option="' + name + '"]').value.trim();
    const quote = text => /^[\w./:@%+=-]+$/.test(text) ? text : "'" + text.replaceAll("'", "'\\''") + "'";
    const update = () => {
        const problem = option('terrain') === '' ? 'incomplete' : option('buildings') !== '' && option('surface') === '' ? 'needsurface' : '';
        copy.disabled = problem !== '';
        status.textContent = '';
        if (problem) {
            command.textContent = command.dataset[problem];
            return;
        }
        const lines = ['sudo apt install python3-gdal python3-numpy gdal-bin' + (option('points') ? ' pdal' : '')];
        const parts = ['sudo python3 ' + quote(prepare.dataset.script)];
        for (const name of ['terrain', 'surface', 'buildings', 'points', 'source']) {
            if (option(name) !== '') {
                parts.push('--' + name + ' ' + quote(option(name)));
            }
        }
        parts.push(quote(option('output') || '/srv/lizmap-3d'));
        lines.push(parts.join(' \\\n    '));
        command.textContent = lines.join('\n');
    };
    prepare.addEventListener('input', update);
    prepare.addEventListener('keydown', event => {
        // Enter would save the whole form
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
        }
    });
    copy.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(command.textContent);
            status.textContent = status.dataset.copied;
        } catch {
            // Without HTTPS there is no clipboard: select the text to copy it
            getSelection().selectAllChildren(command);
        }
    });
    // Open the command when a step of the page goes to it
    const open = () => {
        if (location.hash === '#view3d-prepare') {
            prepare.open = true;
        }
    };
    addEventListener('hashchange', open);
    open();
    update();
});
{/literal}
</script>
