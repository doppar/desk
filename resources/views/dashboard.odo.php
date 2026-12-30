#extends('desk::layout')
#section('content')
<div class="dk-sheet">
    <div class="dk-home">
        <h1>Welcome to [[ $desk->getBrand() ]]</h1>
        <div class="dk-home__cards">
            <section class="dk-section dk-intro" aria-label="Your account">
                #if ($account['name'] !== '')
                    <span class="dk-avatar dk-avatar--[[ crc32($account['name']) % 6 ]]" aria-hidden="true">[[ \Doppar\Desk\Support\Text::initials($account['name']) ]]</span>
                #endif
                <div class="dk-intro__text"><b>Welcome</b><p>[[ $account['name'] ]]</p></div>
                #if ($account['canLogOut'])
                    <button type="button" class="dk-button" data-logout="[[ $desk->url('logout') ]]">[[! \Doppar\Desk\Support\Icon::svg('leave') !]]<span>Log out</span></button>
                #endif
            </section>
            <section class="dk-section dk-intro" aria-label="About this panel">
                <svg class="dk-intro__logo" viewBox="0 0 157 241" height="36" aria-hidden="true"><path d="M83 0h74v74H83zM83 83h74v74H83zM83 166h74v75H83zM74 83v74H0a74 74 0 0 1 74-74zM0 166h74v75A74 75 0 0 1 0 166z"/></svg>
                <div class="dk-intro__text"><b>Doppar Desk</b><p>[[ $release ]]</p></div>
                <div class="dk-intro__links">
                    <a href="https://doppar.com/versions/4.x/doppar-desk" target="_blank" rel="noopener">[[! \Doppar\Desk\Support\Icon::svg('book') !]]Documentation</a>
                    <a href="https://github.com/doppar/desk" target="_blank" rel="noopener">[[! \Doppar\Desk\Support\Icon::svg('github') !]]GitHub</a>
                </div>
            </section>
        </div>
        #if ($isShut)
            <section class="dk-section dk-intro" aria-label="Your access">
                <div class="dk-intro__text"><b>There is nothing here for you yet</b><p>Ask an administrator to give you a role.</p></div>
            </section>
        #elseif ($isNew)
            <section class="dk-section dk-intro" aria-label="Your first page">
                <div class="dk-intro__text"><b>Add your first page</b><p>This command makes a grid and a form for one of your models.</p></div>
                <code>php pool make:desk Post</code>
            </section>
        #endif
    </div>
</div>
#endsection
