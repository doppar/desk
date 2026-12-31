#extends('desk::layout')
#section('content')
#if ($widgets !== [])
    <script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
    <script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
#endif
<div class="dk-sheet">
    <div class="dk-home">
        <div class="dk-home__head">
            <h1>[[ $hasWelcome ? \Doppar\Desk\Support\Words::of('Welcome to :brand', ['brand' => $desk->getBrand()]) : \Doppar\Desk\Support\Words::of('Dashboard') ]]</h1>
            #if ($periods !== [])
                <label class="dk-period">[[ \Doppar\Desk\Support\Words::of('Period') ]]
                    <select data-dk-period aria-label="[[ \Doppar\Desk\Support\Words::of('Period') ]]">
                        #foreach ($periods as $value => $name)
                            <option value="[[ $value ]]" [[! (string) $value === $period ? 'selected' : '' !]]>[[ $name ]]</option>
                        #endforeach
                    </select>
                </label>
            #endif
        </div>
        #if ($hasWelcome)
        <div class="dk-home__cards">
            <section class="dk-section dk-intro" aria-label="[[ \Doppar\Desk\Support\Words::of('Your account') ]]">
                #if ($account['name'] !== '')
                    <span class="dk-avatar dk-avatar--[[ crc32($account['name']) % 6 ]]" aria-hidden="true">[[ \Doppar\Desk\Support\Text::initials($account['name']) ]]</span>
                #endif
                <div class="dk-intro__text"><b>[[ \Doppar\Desk\Support\Words::of('Welcome') ]]</b><p>[[ $account['name'] ]]</p></div>
                #if ($account['canLogOut'])
                    <button type="button" class="dk-button" data-logout="[[ $desk->url('logout') ]]">[[! \Doppar\Desk\Support\Icon::svg('leave') !]]<span>[[ \Doppar\Desk\Support\Words::of('Log out') ]]</span></button>
                #endif
            </section>
            <section class="dk-section dk-intro" aria-label="[[ \Doppar\Desk\Support\Words::of('About this panel') ]]">
                <svg class="dk-intro__logo" viewBox="0 0 157 241" height="36" aria-hidden="true"><path d="M83 0h74v74H83zM83 83h74v74H83zM83 166h74v75H83zM74 83v74H0a74 74 0 0 1 74-74zM0 166h74v75A74 75 0 0 1 0 166z"/></svg>
                <div class="dk-intro__text"><b>Doppar Desk</b><p>[[ $release ]]</p></div>
                <div class="dk-intro__links">
                    <a href="https://doppar.com/versions/4.x/doppar-desk" target="_blank" rel="noopener">[[! \Doppar\Desk\Support\Icon::svg('book') !]][[ \Doppar\Desk\Support\Words::of('Documentation') ]]</a>
                    <a href="https://github.com/doppar/desk" target="_blank" rel="noopener">[[! \Doppar\Desk\Support\Icon::svg('github') !]]GitHub</a>
                </div>
            </section>
        </div>
        #endif
        #if ($isShut && $widgets === [])
            <section class="dk-section dk-intro" aria-label="[[ \Doppar\Desk\Support\Words::of('Your access') ]]">
                <div class="dk-intro__text"><b>[[ \Doppar\Desk\Support\Words::of('There is nothing here for you yet') ]]</b><p>[[ \Doppar\Desk\Support\Words::of('Ask an administrator to give you a role.') ]]</p></div>
            </section>
        #endif
        #if ($isNew && !$isShut)
            <section class="dk-section dk-intro" aria-label="[[ \Doppar\Desk\Support\Words::of('Your first page') ]]">
                <div class="dk-intro__text"><b>[[ \Doppar\Desk\Support\Words::of('Add your first page') ]]</b><p>[[ \Doppar\Desk\Support\Words::of('This command makes a grid and a form for one of your models.') ]]</p></div>
                <code>php pool make:desk Post</code>
            </section>
        #endif
        #if ($widgets !== [])
            #include('desk::widgets')
        #endif
    </div>
</div>
#if ($widgets !== [])
    <script src="[[ $desk->url('assets/widgets.js') ]]?v=[[ $version ]]" defer></script>
#endif
#endsection
