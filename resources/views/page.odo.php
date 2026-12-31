#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<div class="dk-sheet">
    <[[ $values === [] ? 'div' : 'form' ]] class="dk-record dk-own [[ $widgets !== [] || $grids !== [] || $own !== null ? 'dk-own--wide' : '' ]]" [[! $values === [] ? '' : 'data-dk-form novalidate' !]]>
        <header class="dk-record__head">
            <div class="dk-record__name">
                <h1 data-dk-title>[[ $title ]]</h1>
                #if ($page->description() !== null)
                    <p class="dk-own__about">[[ $page->description() ]]</p>
                #endif
            </div>
            <div class="dk-own__buttons">
                #if ($periods !== [])
                    <label class="dk-period">[[ \Doppar\Desk\Support\Words::of('Period') ]]
                        <select data-dk-period aria-label="[[ \Doppar\Desk\Support\Words::of('Period') ]]">
                            #foreach ($periods as $value => $name)
                                <option value="[[ $value ]]" [[! (string) $value === $period ? 'selected' : '' !]]>[[ $name ]]</option>
                            #endforeach
                        </select>
                    </label>
                #endif
                #foreach ($buttons as $name => $button)
                    #if ($button->getUrl() !== null)
                        <a class="dk-button [[ $button->isDanger() ? 'dk-button--danger' : ($button->isMain() ? 'dk-button--main' : '') ]]" href="[[ $button->getUrl() ]]">[[! $button->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($button->getIcon()) !]]<span>[[ $button->getLabel() ]]</span></a>
                    #else
                        <button type="button" class="dk-button [[ $button->isDanger() ? 'dk-button--danger' : ($button->isMain() ? 'dk-button--main' : '') ]]" data-dk-button="[[ $name ]]" data-question="[[ $button->getQuestion() ?? '' ]]" [[! $button->isDanger() ? 'data-danger' : '' !]] [[! $button->getForm()->isEmpty() ? '' : 'data-form aria-haspopup="dialog"' !]]>[[! $button->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($button->getIcon()) !]]<span>[[ $button->getLabel() ]]</span></button>
                    #endif
                #endforeach
            </div>
            #if ($values !== [])
                <div class="dk-record__tools" data-dk-tools>
                    <span class="dk-record__state" data-dk-state role="status"></span>
                    #if ($schema['history'])
                        <button type="button" class="dk-button dk-button--icon" data-dk-history aria-label="[[ \Doppar\Desk\Support\Words::of('History') ]]" title="[[ \Doppar\Desk\Support\Words::of('History') ]]" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('clock') !]]</button>
                    #endif
                    #if ($canSave)
                        <button type="button" class="dk-button" data-dk-discard hidden>[[ \Doppar\Desk\Support\Words::of('Discard') ]]</button>
                        <button type="submit" class="dk-button dk-button--main" data-dk-submit>[[ \Doppar\Desk\Support\Words::of('Save changes') ]]</button>
                    #endif
                </div>
            #endif
        </header>
        #if ($widgets !== [])
            #include('desk::widgets')
        #endif
        #if ($needsTable)
            <section class="dk-section">
                <div class="dk-blank">
                    [[! \Doppar\Desk\Support\Icon::svg('settings') !]]
                    <h2>[[ \Doppar\Desk\Support\Words::of('Settings need their table') ]]</h2>
                    <p>[[ \Doppar\Desk\Support\Words::of('Run this command once, then open this page again.') ]]</p>
                    <code>php pool migrate</code>
                </div>
            </section>
        #endif
        #if ($values !== [])
            <div class="dk-record__body">
                #foreach ([false, true] as $aside)
                    <div class="[[ $aside ? 'dk-record__aside' : 'dk-record__main' ]]">
                        #foreach ($form->getSteps() === [] ? $form->getSections() : [] as $section)
                            #if ($section->isAside() === $aside)
                                [[! $section->html($values, false) !]]
                            #endif
                        #endforeach
                        #if ($form->getSteps() !== [] && !$aside)
                            [[! $form->html($values, false) !]]
                        #endif
                    </div>
                #endforeach
            </div>
        #endif
    </[[ $values === [] ? 'div' : 'form' ]]>
    #if ($own !== null)
        <div class="dk-own__view">[[! $own !]]</div>
    #endif
    #if ($grids !== [])
        <script type="application/json" id="desk-grid">[[! json_encode($gridSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
        <section class="dk-related dk-own__grids" aria-label="[[ \Doppar\Desk\Support\Words::of('Rows') ]]">
            <header class="dk-related__head">
                <nav class="dk-tabs" aria-label="[[ \Doppar\Desk\Support\Words::of('Rows') ]]">
                    #foreach ($grids as $name => $item)
                        <a class="dk-tab" href="?grid=[[ rawurlencode($name) ]]" data-dk-related="[[ $schema['url'] ]]/grid/[[ rawurlencode($name) ]]" data-dk-full="[[ $desk->resourceUrl($item['resource']) ]][[ $item['grid']->getFilter() === '' ? '' : '?filter=' . rawurlencode($item['grid']->getFilter()) ]]" [[! $name === $opened ? 'aria-current="true"' : '' !]]>[[! \Doppar\Desk\Support\Icon::svg($item['resource']->icon()) !]]<span>[[ $item['grid']->getLabel() ?? $item['resource']->label() ]]</span></a>
                    #endforeach
                </nav>
                <a class="dk-round" href="[[ $desk->resourceUrl($grids[$opened]['resource']) ]][[ $grids[$opened]['grid']->getFilter() === '' ? '' : '?filter=' . rawurlencode($grids[$opened]['grid']->getFilter()) ]]" data-dk-whole aria-label="[[ \Doppar\Desk\Support\Words::of('Open on a page of its own') ]]" title="[[ \Doppar\Desk\Support\Words::of('Open on a page of its own') ]]">[[! \Doppar\Desk\Support\Icon::svg('external') !]]</a>
            </header>
            <div class="dk-related__body" data-dk-stage>[[! ripple(\Doppar\Desk\Components\GridComponent::class, $gridState) !]]</div>
        </section>
    #endif
</div>
#if ($hasRichText)
    <script src="[[ $desk->url('assets/editor.js') ]]?v=[[ $version ]]" defer></script>
#endif
#if ($hasFiles)
    <script src="[[ $desk->url('assets/media.js') ]]?v=[[ $version ]]" defer></script>
#endif
#if ($hasFields)
    <script src="[[ $desk->url('assets/fields.js') ]]?v=[[ $version ]]" defer></script>
    <script src="[[ $desk->url('assets/form.js') ]]?v=[[ $version ]]" defer></script>
#endif
#if ($widgets !== [])
    <script src="[[ $desk->url('assets/widgets.js') ]]?v=[[ $version ]]" defer></script>
#endif
#if ($grids !== [])
    <script src="[[ $desk->url('assets/transfer.js') ]]?v=[[ $version ]]" defer></script>
#endif
<script src="[[ $desk->url('assets/page.js') ]]?v=[[ $version ]]" defer></script>
#endsection
