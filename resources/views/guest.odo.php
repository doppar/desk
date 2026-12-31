<!DOCTYPE html>
<html lang="[[ $language['current'] ]]" dir="[[ $language['direction'] ]]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    <title>[[ $title ]] - [[ $desk->getBrand() ]]</title>
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('desk-theme') || 'system'; } catch {}</script>
    <link rel="stylesheet" href="[[ $desk->url('assets/desk.css') ]]?v=[[ $version ]]">
    [[! ripple_scripts() !]]
    <script src="[[ $language['script'] ]]" defer></script>
    <script src="[[ $desk->url('assets/desk.js') ]]?v=[[ $version ]]" defer></script>
    <script src="[[ $desk->url('assets/account.js') ]]?v=[[ $version ]]" defer></script>
</head>
<body>
    <script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
    <main class="dk-gate">
        <div class="dk-gate__brand">
            <svg viewBox="0 0 157 241" height="36" aria-hidden="true"><path d="M83 0h74v74H83zM83 83h74v74H83zM83 166h74v75H83zM74 83v74H0a74 74 0 0 1 74-74zM0 166h74v75A74 75 0 0 1 0 166z"/></svg>
            <span>[[ $desk->getBrand() ]]</span>
        </div>
        <div class="dk-gate__card">
            <header>
                <h1>[[ $title ]]</h1>
                <p>[[ $screen['text'] ]]</p>
            </header>
            <p class="dk-gate__notice" data-notice role="status" [[! $screen['notice'] === '' ? 'hidden' : '' !]]>[[ $screen['notice'] ]]</p>
            <form method="post" data-dk-account novalidate>
                #foreach ($screen['fields'] as $index => $field)
                    #include('desk::field', ['desk' => $desk, 'field' => $field + ['isFirst' => $index === 0]])
                #endforeach
                #if ($screen['button'] !== '')
                    <button type="submit" class="dk-button dk-button--main">[[ $screen['button'] ]]</button>
                #endif
            </form>
            #if ($screen['canLogOut'])
                <p class="dk-gate__links"><button type="button" data-logout="[[ $desk->url('logout') ]]">[[ \Doppar\Desk\Support\Words::of('Log out') ]]</button></p>
            #endif
            #foreach ($screen['links'] as [$path, $label, $before])
                <p class="dk-gate__links">[[ $before ]] <a href="[[ $desk->url($path) ]]">[[ $label ]]</a></p>
            #endforeach
        </div>
        #if (count($language['offered']) > 1)
            <nav class="dk-gate__languages" aria-label="[[ \Doppar\Desk\Support\Words::of('Language') ]]">
                #foreach ($language['offered'] as $code => $name)
                    <button type="button" lang="[[ $code ]]" data-language-choice="[[ $code ]]" data-language-url="[[ $desk->url('language') ]]" aria-pressed="[[ $code === $language['current'] ? 'true' : 'false' ]]">[[ $name ]]</button>
                #endforeach
            </nav>
        #endif
    </main>
    <div id="toasts" class="dk-toasts" role="status" popover="manual"></div>
</body>
</html>
