<div id="header">
  <div id="logo">
  </div>
  <div id="title">
    <h1>{$title}</h1>
    <h2>{$subTitle}</h2>
  </div>

  <div id="headermenu" class="navbar navbar-expand position-absolute bottom-0">
    <div id="auth" class="container-fluid justify-content-end">
      {if isset($alertsUrl) || isset($participationUrl) || isset($storiesUrl)}
      <ul class="navbar-nav header-pages">
        {if isset($alertsUrl)}
        <li class="alerts nav-item">
          <a class="nav-link" href="{$alertsUrl|eschtml}"{if isset($currentPage) && $currentPage == 'alerts'} aria-current="page"{/if}><span class="icon"></span> <span class="text"><b>{@view~default.alerts.title@}</b></span></a>
        </li>
        {/if}
        {if isset($participationUrl)}
        <li class="participation nav-item">
          <a class="nav-link" href="{$participationUrl|eschtml}"{if isset($currentPage) && $currentPage == 'participation'} aria-current="page"{/if}><span class="icon"></span> <span class="text"><b>{@view~default.participation.title@}</b></span></a>
        </li>
        {/if}
        {if isset($storiesUrl)}
        <li class="stories nav-item">
          <a class="nav-link" href="{$storiesUrl|eschtml}"{if isset($currentPage) && $currentPage == 'stories'} aria-current="page"{/if}><span class="icon"></span> <span class="text"><b>{@view~default.stories.title@}</b></span></a>
        </li>
        {/if}
      </ul>
      {/if}
      <ul class="navbar-nav">
        {if $showHomeLink}
        <li class="home nav-item">
          <a class="nav-link" href="{jurl 'view~default:index'}" data-bs-toggle="tooltip" data-bs-title="{@view~default.home.title@}" data-placement="bottom">
            <span class="icon"></span>
            <span class="text"><b>{@view~default.home.title@}</b></span>
          </a>
        </li>
        {/if}
        {include 'lizmap~user_menu'}
      </ul>
    </div>
  </div>
</div>
