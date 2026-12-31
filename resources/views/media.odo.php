#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<section class="dk-grid">
    <header class="dk-heading">
        <div>
            <h1>[[ $source->label() ]]</h1>
            #if ($source->description() !== null)
                <p>[[ $source->description() ]]</p>
            #endif
        </div>
        #if ($isReady && $schema['library']['can']['create'])
            <button type="button" class="dk-button dk-button--main" data-dk-upload>[[! \Doppar\Desk\Support\Icon::svg('upload') !]]<span>[[ \Doppar\Desk\Support\Words::of('Upload files') ]]</span></button>
        #endif
    </header>
    #if ($isReady)
        <div class="dk-card dk-media" data-dk-media></div>
    #else
        <div class="dk-card">
            <div class="dk-blank">
                [[! \Doppar\Desk\Support\Icon::svg('image') !]]
                <h2>[[ \Doppar\Desk\Support\Words::of('The library needs its table') ]]</h2>
                <p>[[ \Doppar\Desk\Support\Words::of('Run this command once, then open this page again.') ]]</p>
                <code>php pool migrate</code>
            </div>
        </div>
    #endif
</section>
#if ($isReady)
    <script src="[[ $desk->url('assets/media.js') ]]?v=[[ $version ]]" defer></script>
#endif
#endsection
