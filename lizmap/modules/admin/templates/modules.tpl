{jmessage_bootstrap}

<h1>{@admin~modules.h1@}</h1>
<p class="lead">{@admin~modules.lead@}</p>

{if $canUpdate}
{form $form, 'admin~modules:save', array(), 'htmlbootstrap'}
<p>{@admin~modules.section.modules.help@}</p>
{include 'admin~modules_projects'}
{include 'admin~modules_table'}
<div class="form-actions">{formsubmit '_submit'}</div>
{/form}
{include 'admin~modules_script'}
{else}
<ul>
{foreach $rows as $modules}{foreach $modules as $module}
  <li><a href="{jurl 'admin~modules:guide', array('name' => $module['name'])}">{$module['label']|eschtml}</a>
    <span class="guide-state guide-{$module['state']}">{jlocale 'admin~modules_guide.state.'.$module['state']}</span></li>
{/foreach}{/foreach}
</ul>
{/if}
