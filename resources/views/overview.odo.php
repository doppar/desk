#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<div class="dk-sheet">
    <article class="dk-record dk-overview" data-dk-form>
        <header class="dk-record__head">
            <div class="dk-record__name">
                <a class="dk-back" href="[[ $desk->resourceUrl($source) ]]" data-dk-list>[[! \Doppar\Desk\Support\Icon::svg('arrow-left') !]]<span>[[ $source->label() ]]</span></a>
                <h1 data-dk-title>[[ $title ]]</h1>
            </div>
            <div class="dk-record__tools" data-dk-tools>
                <button type="button" class="dk-button dk-button--icon" data-dk-print aria-label="[[ \Doppar\Desk\Support\Words::of('Print') ]]" title="[[ \Doppar\Desk\Support\Words::of('Print') ]]">[[! \Doppar\Desk\Support\Icon::svg('print') !]]</button>
                #if ($schema['history'])
                    <button type="button" class="dk-button dk-button--icon" data-dk-history aria-label="[[ \Doppar\Desk\Support\Words::of('History') ]]" title="[[ \Doppar\Desk\Support\Words::of('History') ]]" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('clock') !]]</button>
                #endif
                #if ($source instanceof \Doppar\Desk\Deleted\DeletedResource)
                    #foreach (array_reverse((array) $schema['actions']) as $name => $action)
                        <button type="button" class="dk-button [[ $action['danger'] ? 'dk-button--danger' : 'dk-button--main' ]]" data-dk-do="[[ $name ]]">[[! \Doppar\Desk\Support\Icon::svg($action['icon']) !]]<span>[[ $action['label'] ]]</span></button>
                    #endforeach
                #else
                    <button type="button" class="dk-button dk-button--icon" data-dk-actions aria-label="[[ \Doppar\Desk\Support\Words::of('Actions') ]]" title="[[ \Doppar\Desk\Support\Words::of('Actions') ]]" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('more') !]]</button>
                    #foreach (array_slice(array_filter((array) $schema['actions'], fn($action) => !$action['danger']), 0, 2) as $name => $action)
                        <button type="button" class="dk-button" data-dk-do="[[ $name ]]">[[! $action['icon'] === null ? '' : \Doppar\Desk\Support\Icon::svg($action['icon']) !]]<span>[[ $action['label'] ]]</span></button>
                    #endforeach
                #endif
                #if ($editUrl !== null)
                    <a class="dk-button dk-button--main" href="[[ $editUrl ]]">[[! \Doppar\Desk\Support\Icon::svg('pencil') !]]<span>[[ \Doppar\Desk\Support\Words::of('Edit') ]]</span></a>
                #endif
            </div>
        </header>
        #if ($source instanceof \Doppar\Desk\Deleted\DeletedResource)
            <p class="dk-record__gone">[[! \Doppar\Desk\Support\Icon::svg('trash') !]]<span>[[ \Doppar\Desk\Support\Words::of('This :name is deleted. Restore it to use it again.', ['name' => \Doppar\Desk\Support\Words::inside($source->singular())]) ]]</span></p>
        #endif
        <div class="dk-record__body">
            #foreach ([false, true] as $aside)
                <div class="[[ $aside ? 'dk-record__aside' : 'dk-record__main' ]]">
                    #foreach ($overview['blocks'] as $block)
                        #if ($block['aside'] === $aside)
                            <section class="dk-section">
                                #if ($block['title'] !== '')
                                    <header>
                                        <h2>[[ $block['title'] ]]</h2>
                                        #if ($block['description'] !== '')
                                            <p>[[ $block['description'] ]]</p>
                                        #endif
                                    </header>
                                #endif
                                <dl class="[[ $aside || $block['columns'] === 1 ? 'dk-facts' : 'dk-values' ]]" style="--columns: [[ $block['columns'] ]]">
                                    #foreach ($block['entries'] as $entry)
                                        <div class="[[ $entry['isWide'] ? 'is-wide' : '' ]]" data-entry="[[ $entry['name'] ]]">
                                            <dt>[[ $entry['label'] ]]</dt>
                                            <dd>[[! $entry['html'] !]]</dd>
                                        </div>
                                    #endforeach
                                </dl>
                            </section>
                        #endif
                    #endforeach
                </div>
            #endforeach
        </div>
        #if ($overview['tabs'] !== [])
            <nav class="dk-tabs dk-overview__tabs" role="tablist" aria-label="[[ $title ]]">
                #foreach ($overview['tabs'] as $name => $face)
                    <a class="dk-tab" href="?tab=[[ rawurlencode($name) ]]" role="tab" id="tab-[[ $name ]]" aria-controls="face-[[ $name ]]" aria-selected="[[ $name === $tab ? 'true' : 'false' ]]" data-dk-face="[[ $name ]]" [[! $name === $tab ? 'aria-current="true"' : '' !]]>[[! $face['icon'] === null ? '' : \Doppar\Desk\Support\Icon::svg($face['icon']) !]]<span>[[ $face['label'] ]]</span></a>
                #endforeach
            </nav>
            #foreach ($overview['tabs'] as $name => $face)
                <div class="dk-overview__face" id="face-[[ $name ]]" role="tabpanel" aria-labelledby="tab-[[ $name ]]" data-title="[[ $face['label'] ]]" [[! $name === $tab ? '' : 'hidden' !]]>
                    <div class="dk-record__body">
                        #foreach ([false, true] as $aside)
                            <div class="[[ $aside ? 'dk-record__aside' : 'dk-record__main' ]]">
                                #foreach ($face['blocks'] as $block)
                                    #if ($block['aside'] === $aside)
                                        <section class="dk-section">
                                            #if ($block['title'] !== '')
                                                <header>
                                                    <h2>[[ $block['title'] ]]</h2>
                                                    #if ($block['description'] !== '')
                                                        <p>[[ $block['description'] ]]</p>
                                                    #endif
                                                </header>
                                            #endif
                                            <dl class="[[ $aside || $block['columns'] === 1 ? 'dk-facts' : 'dk-values' ]]" style="--columns: [[ $block['columns'] ]]">
                                                #foreach ($block['entries'] as $entry)
                                                    <div class="[[ $entry['isWide'] ? 'is-wide' : '' ]]" data-entry="[[ $entry['name'] ]]">
                                                        <dt>[[ $entry['label'] ]]</dt>
                                                        <dd>[[! $entry['html'] !]]</dd>
                                                    </div>
                                                #endforeach
                                            </dl>
                                        </section>
                                    #endif
                                #endforeach
                            </div>
                        #endforeach
                    </div>
                </div>
            #endforeach
        #endif
    </article>
    #if ($opened !== null)
        <script type="application/json" id="desk-grid">[[! json_encode($gridSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
        <section class="dk-related" aria-label="[[ \Doppar\Desk\Support\Words::of('Related') ]]">
            <header class="dk-related__head">
                <nav class="dk-tabs" aria-label="[[ \Doppar\Desk\Support\Words::of('Related') ]]">
                    #foreach ($related as $name => $item)
                        <a class="dk-tab" href="?related=[[ rawurlencode($name) ]]" data-dk-related="[[ $desk->resourceUrl($item) ]]" [[! $item === $opened ? 'aria-current="true"' : '' !]]>[[! \Doppar\Desk\Support\Icon::svg($item->icon()) !]]<span>[[ $item->label() ]]</span><b>[[ $counts[$name] ]]</b></a>
                    #endforeach
                </nav>
                <a class="dk-round" href="[[ $desk->resourceUrl($opened) ]]" data-dk-whole aria-label="[[ \Doppar\Desk\Support\Words::of('Open on a page of its own') ]]" title="[[ \Doppar\Desk\Support\Words::of('Open on a page of its own') ]]">[[! \Doppar\Desk\Support\Icon::svg('external') !]]</a>
            </header>
            <div class="dk-related__body" data-dk-stage>[[! ripple(\Doppar\Desk\Components\GridComponent::class, ['resource' => $opened->path(), 'embedded' => true]) !]]</div>
        </section>
    #endif
</div>
#if (array_filter($allFields, fn($field) => $field->type() === 'rich') !== [])
    <script src="[[ $desk->url('assets/editor.js') ]]?v=[[ $version ]]" defer></script>
#endif
#if (array_filter($allFields, fn($field) => $field instanceof \Doppar\Desk\Form\Fields\TakesFiles) !== [])
    <script src="[[ $desk->url('assets/media.js') ]]?v=[[ $version ]]" defer></script>
#endif
#if ($opened !== null)
    <script src="[[ $desk->url('assets/fields.js') ]]?v=[[ $version ]]" defer></script>
#endif
<script src="[[ $desk->url('assets/form.js') ]]?v=[[ $version ]]" defer></script>
#if ($opened !== null)
    <script src="[[ $desk->url('assets/transfer.js') ]]?v=[[ $version ]]" defer></script>
#endif
#endsection
