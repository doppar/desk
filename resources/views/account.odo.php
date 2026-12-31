#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<div class="dk-sheet">
    <div class="dk-settings">
        <header class="dk-heading">
            <div>
                <h1>[[ \Doppar\Desk\Support\Words::of('Settings') ]]</h1>
                <p>[[ \Doppar\Desk\Support\Words::of('Your profile, your password and the devices you are logged in on.') ]]</p>
            </div>
        </header>
        <form class="dk-section" method="post" action="[[ $desk->url('account') ]]" data-dk-account data-dk-profile novalidate>
            <header><h2>[[ \Doppar\Desk\Support\Words::of('Profile') ]]</h2><p>[[ \Doppar\Desk\Support\Words::of('Your name and the address you log in with.') ]]</p></header>
            <div class="dk-section__fields">
                #foreach ($profileFields as $field)
                    #include('desk::field', ['desk' => $desk, 'field' => $field])
                #endforeach
            </div>
            <footer class="dk-section__foot"><button type="submit" class="dk-button dk-button--main">[[ \Doppar\Desk\Support\Words::of('Save profile') ]]</button></footer>
        </form>
        <form class="dk-section" method="post" action="[[ $desk->url('account/password') ]]" data-dk-account novalidate>
            <header><h2>[[ \Doppar\Desk\Support\Words::of('Password') ]]</h2><p>[[ \Doppar\Desk\Support\Words::of('Changing it logs out your other devices.') ]]</p></header>
            <div class="dk-section__fields">
                <input type="hidden" name="username" value="[[ $schema['email'] ]]" autocomplete="username">
                #foreach ($passwordFields as $field)
                    #include('desk::field', ['desk' => $desk, 'field' => $field, 'prefix' => 'new-'])
                #endforeach
            </div>
            <footer class="dk-section__foot"><button type="submit" class="dk-button dk-button--main">[[ \Doppar\Desk\Support\Words::of('Change password') ]]</button></footer>
        </form>
        #if (count($language['offered']) > 1)
            <section class="dk-section">
                <header><h2>[[ \Doppar\Desk\Support\Words::of('Language') ]]</h2><p>[[ \Doppar\Desk\Support\Words::of('The panel remembers it on every device you log in on.') ]]</p></header>
                <div class="dk-languages" role="group" aria-label="[[ \Doppar\Desk\Support\Words::of('Language') ]]">
                    #foreach ($language['offered'] as $code => $name)
                        <button type="button" class="dk-button" lang="[[ $code ]]" data-language-choice="[[ $code ]]" data-language-url="[[ $desk->url('language') ]]" aria-pressed="[[ $code === $language['current'] ? 'true' : 'false' ]]">[[ $name ]]</button>
                    #endforeach
                </div>
            </section>
        #endif
        #if ($twoFactor['isAvailable'])
            <section class="dk-section">
                <header><h2>[[ \Doppar\Desk\Support\Words::of('Two-factor authentication') ]]</h2><p>[[ \Doppar\Desk\Support\Words::of('Log in with a code from an app on your phone as well as your password.') ]]</p></header>
                <div class="dk-settings__row">
                    [[! \Doppar\Desk\Support\Icon::svg('shield') !]]
                    <div>
                        #if ($twoFactor['isOn'])
                            <b>[[ \Doppar\Desk\Support\Words::of('It is on') ]]</b><p>[[ \Doppar\Desk\Support\Words::count($twoFactor['left'], ':count of your recovery codes still works.', ':count of your recovery codes still work.') ]]</p>
                        #else
                            <b>[[ \Doppar\Desk\Support\Words::of('It is off') ]]</b><p>[[ \Doppar\Desk\Support\Words::of('Anybody who knows your password can log in.') ]]</p>
                        #endif
                    </div>
                    #if ($twoFactor['isOn'])
                        <button type="button" class="dk-button" data-two-factor="codes">[[ \Doppar\Desk\Support\Words::of('New recovery codes') ]]</button>
                        <button type="button" class="dk-button dk-button--danger" data-two-factor="disable">[[ \Doppar\Desk\Support\Words::of('Turn off') ]]</button>
                    #else
                        <button type="button" class="dk-button" data-two-factor="start">[[ \Doppar\Desk\Support\Words::of('Turn on') ]]</button>
                    #endif
                </div>
            </section>
        #endif
        <section class="dk-section">
            <header><h2>[[ \Doppar\Desk\Support\Words::of('Devices') ]]</h2><p>[[ \Doppar\Desk\Support\Words::of('Log out the others if you do not know one of them.') ]]</p></header>
            #foreach ($devices['items'] as $device)
                <div class="dk-settings__row">
                    [[! \Doppar\Desk\Support\Icon::svg($device['isMobile'] ? 'phone' : 'screen') !]]
                    <div><b>[[ $device['name'] ]]</b><p>[[ \Doppar\Desk\Support\Words::list([$device['ip'], $device['seen']]) ]]</p></div>
                    #if ($device['isCurrent'])
                        <span class="dk-settings__mark">[[ \Doppar\Desk\Support\Words::of('This device') ]]</span>
                    #endif
                </div>
            #endforeach
            #if ($devices['total'] > count($devices['items']))
                <p class="dk-settings__more">[[ \Doppar\Desk\Support\Words::of('And :count more.', ['count' => \Doppar\Desk\Support\Words::number($devices['total'] - count($devices['items']))]) ]]</p>
            #endif
            <footer class="dk-section__foot"><button type="button" class="dk-button" data-devices>[[ \Doppar\Desk\Support\Words::of('Log out other devices') ]]</button></footer>
        </section>
    </div>
</div>
<script src="[[ $desk->url('assets/account.js') ]]?v=[[ $version ]]" defer></script>
#endsection
