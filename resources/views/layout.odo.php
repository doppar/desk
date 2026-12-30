<!DOCTYPE html>
<html data-density="compact" lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>[[ $title ]] - [[ $desk->getBrand() ]]</title>
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('desk-theme') || 'system'; document.documentElement.dataset.density = localStorage.getItem('desk-density') || 'compact'; } catch {}</script>
    <link rel="stylesheet" href="[[ $desk->url('assets/desk.css') ]]?v=[[ $version ]]">
    [[! ripple_scripts() !]]
    <script src="[[ $desk->url('assets/desk.js') ]]?v=[[ $version ]]" defer></script>
</head>
<body>
    <div class="dk-shell">
        <aside class="dk-sidebar" id="sidebar">
            <a href="[[ $desk->url() ]]" class="dk-logo">
                <svg viewBox="0 0 157 241" height="24" aria-hidden="true"><path d="M83 0h74v74H83zM83 83h74v74H83zM83 166h74v75H83zM74 83v74H0a74 74 0 0 1 74-74zM0 166h74v75A74 75 0 0 1 0 166z"/></svg>
                <span>[[ $desk->getBrand() ]]</span>
            </a>
            <nav class="dk-nav" aria-label="Main">
                #foreach ($desk->menu() as $group => $items)
                    #if ($group !== '')
                        <h2>[[ $group ]]</h2>
                    #endif
                    #foreach ($items as $item)
                        <a href="[[ $desk->url($item->slug()) ]]" class="dk-nav__link" [[! $source !== null && $item->slug() === ($parent ?? $source)->slug() ? 'aria-current="page"' : '' !]]>
                            [[! \Doppar\Desk\Support\Icon::svg($item->icon()) !]]
                            <span>[[ $item->label() ]]</span>
                        </a>
                    #endforeach
                #endforeach
            </nav>
        </aside>
        <button type="button" class="dk-shade" data-sidebar-close aria-label="Close the menu"></button>
        <div class="dk-frame">
            <header class="dk-topbar">
                <button type="button" class="dk-round dk-menu" data-sidebar-open aria-label="Open the menu">[[! \Doppar\Desk\Support\Icon::svg('menu') !]]</button>
                <details class="dk-drop" data-drop>
                    <summary class="dk-round" aria-label="Theme" title="Theme">[[! \Doppar\Desk\Support\Icon::svg('screen') !]][[! \Doppar\Desk\Support\Icon::svg('sun') !]][[! \Doppar\Desk\Support\Icon::svg('moon') !]]</summary>
                    <div class="dk-drop__list">
                        <button type="button" class="dk-option" data-theme-choice="system">[[! \Doppar\Desk\Support\Icon::svg('screen') !]]<span>System</span></button>
                        <button type="button" class="dk-option" data-theme-choice="light">[[! \Doppar\Desk\Support\Icon::svg('sun') !]]<span>Light</span></button>
                        <button type="button" class="dk-option" data-theme-choice="dark">[[! \Doppar\Desk\Support\Icon::svg('moon') !]]<span>Dark</span></button>
                    </div>
                </details>
                <a href="/" target="_blank" rel="noopener" class="dk-topbar__link">[[! \Doppar\Desk\Support\Icon::svg('external') !]]<span>View site</span></a>
                #if ($user !== '')
                    <span class="dk-topbar__user"><span class="dk-avatar" aria-hidden="true">[[ \Doppar\Desk\Support\Text::initials($user) ]]</span><span>[[ $user ]]</span></span>
                #endif
            </header>
            <main class="dk-main">
                #yield('content')
            </main>
        </div>
    </div>
    <div id="toasts" class="dk-toasts" role="status" popover="manual"></div>
</body>
</html>
