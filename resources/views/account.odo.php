#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<div class="dk-sheet">
    <div class="dk-settings">
        <header class="dk-heading">
            <div>
                <h1>Settings</h1>
                <p>Your profile, your password and the devices you are logged in on.</p>
            </div>
        </header>
        <form class="dk-section" method="post" action="[[ $desk->url('account') ]]" data-dk-account data-dk-profile novalidate>
            <header><h2>Profile</h2><p>Your name and the address you log in with.</p></header>
            <div class="dk-section__fields">
                #foreach ($profileFields as $field)
                    #include('desk::field', ['desk' => $desk, 'field' => $field])
                #endforeach
            </div>
            <footer class="dk-section__foot"><button type="submit" class="dk-button dk-button--main">Save profile</button></footer>
        </form>
        <form class="dk-section" method="post" action="[[ $desk->url('account/password') ]]" data-dk-account novalidate>
            <header><h2>Password</h2><p>Changing it logs out your other devices.</p></header>
            <div class="dk-section__fields">
                <input type="hidden" name="username" value="[[ $schema['email'] ]]" autocomplete="username">
                #foreach ($passwordFields as $field)
                    #include('desk::field', ['desk' => $desk, 'field' => $field, 'prefix' => 'new-'])
                #endforeach
            </div>
            <footer class="dk-section__foot"><button type="submit" class="dk-button dk-button--main">Change password</button></footer>
        </form>
        #if ($twoFactor['isAvailable'])
            <section class="dk-section">
                <header><h2>Two-factor authentication</h2><p>Log in with a code from an app on your phone as well as your password.</p></header>
                <div class="dk-settings__row">
                    [[! \Doppar\Desk\Support\Icon::svg('shield') !]]
                    <div>
                        #if ($twoFactor['isOn'])
                            <b>It is on</b><p>[[ $twoFactor['left'] ]] of your recovery codes still work.</p>
                        #else
                            <b>It is off</b><p>Anybody who knows your password can log in.</p>
                        #endif
                    </div>
                    #if ($twoFactor['isOn'])
                        <button type="button" class="dk-button" data-two-factor="codes">New recovery codes</button>
                        <button type="button" class="dk-button dk-button--danger" data-two-factor="disable">Turn off</button>
                    #else
                        <button type="button" class="dk-button" data-two-factor="start">Turn on</button>
                    #endif
                </div>
            </section>
        #endif
        <section class="dk-section">
            <header><h2>Devices</h2><p>Log out the others if you do not know one of them.</p></header>
            #foreach ($devices['items'] as $device)
                <div class="dk-settings__row">
                    [[! \Doppar\Desk\Support\Icon::svg($device['isMobile'] ? 'phone' : 'screen') !]]
                    <div><b>[[ $device['name'] ]]</b><p>[[ $device['ip'] ]], [[ lcfirst($device['seen']) ]]</p></div>
                    #if ($device['isCurrent'])
                        <span class="dk-settings__mark">This device</span>
                    #endif
                </div>
            #endforeach
            #if ($devices['total'] > count($devices['items']))
                <p class="dk-settings__more">And [[ $devices['total'] - count($devices['items']) ]] more.</p>
            #endif
            <footer class="dk-section__foot"><button type="button" class="dk-button" data-devices>Log out other devices</button></footer>
        </section>
    </div>
</div>
<script src="[[ $desk->url('assets/account.js') ]]?v=[[ $version ]]" defer></script>
#endsection
