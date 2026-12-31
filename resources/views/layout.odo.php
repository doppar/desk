<!DOCTYPE html>
<html data-density="compact" lang="[[ $language['current'] ]]" dir="[[ $language['direction'] ]]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>[[ $title ]] - [[ $desk->getBrand() ]]</title>
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('desk-theme') || 'system'; document.documentElement.dataset.density = localStorage.getItem('desk-density') || 'compact'; document.documentElement.dataset.sidebar = localStorage.getItem('desk-sidebar') || 'full'; } catch {}</script>
    <link rel="stylesheet" href="[[ $desk->url('assets/desk.css') ]]?v=[[ $version ]]">
    [[! ripple_scripts() !]]
    <script src="[[ $language['script'] ]]" defer></script>
    <script src="[[ $desk->url('assets/desk.js') ]]?v=[[ $version ]]" defer></script>
    <script src="[[ $desk->url('assets/finder.js') ]]?v=[[ $version ]]" defer></script>
    <script src="[[ $desk->url('assets/history.js') ]]?v=[[ $version ]]" defer></script>
</head>
<body>
    <div class="dk-shell">
        <aside class="dk-sidebar" id="sidebar">
            <a href="[[ $desk->url() ]]" class="dk-logo">
                <svg viewBox="0 0 157 241" height="24" aria-hidden="true"><path d="M83 0h74v74H83zM83 83h74v74H83zM83 166h74v75H83zM74 83v74H0a74 74 0 0 1 74-74zM0 166h74v75A74 75 0 0 1 0 166z"/></svg>
                <span>[[ $desk->getBrand() ]]</span>
            </a>
            #if ($team !== null)
                <details class="dk-drop dk-team" data-drop data-team="[[ $desk->url() ]]">
                    <summary aria-label="[[ \Doppar\Desk\Support\Words::of('Switch :name', ['name' => \Doppar\Desk\Support\Words::inside($team['noun'])]) ]]: [[ $team['name'] ]]" title="[[ $team['name'] ]]">[[! $team['face'] !]]<span>[[ $team['name'] ]]</span>[[! \Doppar\Desk\Support\Icon::svg('sort') !]]</summary>
                    <div class="dk-drop__list dk-teams">
                        <div class="dk-teams__list" data-teams></div>
                        #if ($team['page'] !== null)
                            <div class="dk-profile__part"><a class="dk-option" href="[[ $team['page'] ]]">[[! \Doppar\Desk\Support\Icon::svg('settings') !]]<span>[[ \Doppar\Desk\Support\Words::of(':name settings', ['name' => $team['noun']]) ]]</span></a></div>
                        #endif
                    </div>
                </details>
            #endif
            <nav class="dk-nav" aria-label="[[ \Doppar\Desk\Support\Words::of('Main') ]]">
                <a href="[[ $desk->url() ]]" class="dk-nav__link" [[! $isHome ? 'aria-current="page"' : '' !]]>
                    [[! \Doppar\Desk\Support\Icon::svg('grid') !]]
                    <span>[[ \Doppar\Desk\Support\Words::of('Dashboard') ]]</span>
                </a>
                #foreach ($desk->menu() as $group => $items)
                    #if ($group === '' || count($items) === 1)
                        #foreach ($items as $item)
                            <a href="[[ $desk->url($item->slug()) ]]" class="dk-nav__link" [[! $item->slug() === $current ? 'aria-current="page"' : '' !]]>
                                [[! \Doppar\Desk\Support\Icon::svg($item->icon()) !]]
                                <span>[[ $item->label() ]]</span>
                            </a>
                        #endforeach
                    #else
                        <details class="dk-nav__group" data-nav="[[ $group ]]" [[! array_any($items, fn($item) => $item->slug() === $current) ? 'open' : '' !]]>
                            <summary class="dk-nav__link">
                                [[! \Doppar\Desk\Support\Icon::svg($desk->groupIcon($group)) !]]
                                <span>[[ \Doppar\Desk\Support\Words::of($group) ]]</span>
                                [[! \Doppar\Desk\Support\Icon::svg('right') !]]
                            </summary>
                            <div class="dk-nav__items" data-title="[[ \Doppar\Desk\Support\Words::of($group) ]]">
                                #foreach ($items as $item)
                                    <a href="[[ $desk->url($item->slug()) ]]" class="dk-nav__link" [[! $item->slug() === $current ? 'aria-current="page"' : '' !]]><span>[[ $item->label() ]]</span></a>
                                #endforeach
                            </div>
                        </details>
                    #endif
                #endforeach
            </nav>
            <div class="dk-sidebar__foot">
                <button type="button" class="dk-round" data-sidebar-fold aria-controls="sidebar" aria-expanded="true" aria-label="[[ \Doppar\Desk\Support\Words::of('Collapse the menu') ]]" title="[[ \Doppar\Desk\Support\Words::of('Collapse the menu') ]]">[[! \Doppar\Desk\Support\Icon::svg('sidebar') !]]</button>
            </div>
            <script>try { const isRail = document.documentElement.dataset.sidebar === 'rail' && matchMedia('(min-width: 901px)').matches; const open = JSON.parse(localStorage.getItem('desk-nav') || '[]'); document.querySelectorAll('[data-nav]').forEach((group) => { group.open = !isRail && (group.open || open.includes(group.dataset.nav)); }); } catch {}</script>
        </aside>
        <button type="button" class="dk-shade" data-sidebar-close aria-label="[[ \Doppar\Desk\Support\Words::of('Close the menu') ]]"></button>
        <div class="dk-frame">
            <header class="dk-topbar">
                <button type="button" class="dk-round dk-menu" data-sidebar-open aria-label="[[ \Doppar\Desk\Support\Words::of('Open the menu') ]]">[[! \Doppar\Desk\Support\Icon::svg('menu') !]]</button>
                <button type="button" class="dk-finder-open" data-finder="[[ $desk->url() ]]" aria-haspopup="dialog" aria-keyshortcuts="Control+K Meta+K" aria-label="[[ \Doppar\Desk\Support\Words::of('Search or jump to') ]]">[[! \Doppar\Desk\Support\Icon::svg('search') !]]<span>[[ \Doppar\Desk\Support\Words::of('Search or jump to…') ]]</span><kbd>Ctrl K</kbd></button>
                <a href="/" target="_blank" rel="noopener" class="dk-topbar__link">[[! \Doppar\Desk\Support\Icon::svg('external') !]]<span>[[ \Doppar\Desk\Support\Words::of('View site') ]]</span></a>
                #if ($bell !== null)
                    <script type="application/json" id="desk-bell">[[! json_encode($bell, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
                    <details class="dk-drop" data-drop data-bell>
                        <summary class="dk-round dk-bell" aria-label="[[ \Doppar\Desk\Support\Words::of('Notifications') ]]" title="[[ \Doppar\Desk\Support\Words::of('Notifications') ]]">[[! \Doppar\Desk\Support\Icon::svg('bell') !]]<b class="dk-bell__count" hidden></b></summary>
                        <div class="dk-drop__list dk-inbox"></div>
                    </details>
                #endif
                <details class="dk-drop" data-drop>
                    <summary class="dk-round" aria-label="[[ \Doppar\Desk\Support\Words::of('Your account') ]]" title="[[ \Doppar\Desk\Support\Words::of('Your account') ]]">[[! \Doppar\Desk\Support\Icon::svg('user') !]]</summary>
                    <div class="dk-drop__list dk-profile">
                        #if ($account['name'] !== '')
                            <p class="dk-profile__who"><b>[[ $account['name'] ]]</b>[[ $account['email'] ]]</p>
                        #endif
                        <div class="dk-profile__part">
                            #if ($account['hasSettings'])
                                <a class="dk-option" href="[[ $desk->url('account') ]]"><span>[[ \Doppar\Desk\Support\Words::of('Settings') ]]</span></a>
                            #endif
                            <details class="dk-fly" data-fly>
                                <summary class="dk-option"><span>[[ \Doppar\Desk\Support\Words::of('Appearance') ]]</span>[[! \Doppar\Desk\Support\Icon::svg('right') !]]</summary>
                                <div class="dk-fly__list">
                                    #foreach (['system' => ['screen', \Doppar\Desk\Support\Words::of('System')], 'light' => ['sun', \Doppar\Desk\Support\Words::of('Light')], 'dark' => ['moon', \Doppar\Desk\Support\Words::of('Dark')]] as $theme => [$icon, $name])
                                        <button type="button" class="dk-option" data-theme-choice="[[ $theme ]]">[[! \Doppar\Desk\Support\Icon::svg($icon) !]]<span>[[ $name ]]</span>[[! \Doppar\Desk\Support\Icon::svg('check') !]]</button>
                                    #endforeach
                                </div>
                            </details>
                            #if (count($language['offered']) > 1)
                                <details class="dk-fly" data-fly>
                                    <summary class="dk-option"><span>[[ \Doppar\Desk\Support\Words::of('Language') ]]</span>[[! \Doppar\Desk\Support\Icon::svg('right') !]]</summary>
                                    <div class="dk-fly__list">
                                        #foreach ($language['offered'] as $code => $name)
                                            <button type="button" class="dk-option" lang="[[ $code ]]" data-language-choice="[[ $code ]]" data-language-url="[[ $desk->url('language') ]]" aria-pressed="[[ $code === $language['current'] ? 'true' : 'false' ]]"><span>[[ $name ]]</span>[[! \Doppar\Desk\Support\Icon::svg('check') !]]</button>
                                        #endforeach
                                    </div>
                                </details>
                            #endif
                        </div>
                        #if ($account['id'] !== null)
                            <div class="dk-profile__part"><button type="button" class="dk-option" data-copy="[[ $account['id'] ]]"><span>[[ \Doppar\Desk\Support\Words::of('Copy account ID') ]]</span></button></div>
                        #endif
                        #if ($account['canLogOut'])
                            <div class="dk-profile__part"><button type="button" class="dk-option is-danger" data-logout="[[ $desk->url('logout') ]]"><span>[[ \Doppar\Desk\Support\Words::of('Log out') ]]</span></button></div>
                        #endif
                    </div>
                </details>
            </header>
            <main class="dk-main">
                #yield('content')
            </main>
        </div>
    </div>
    <div id="toasts" class="dk-toasts" role="status" popover="manual"></div>
</body>
</html>
