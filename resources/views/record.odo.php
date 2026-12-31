#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<div class="dk-sheet">
    <form class="dk-record" data-dk-form novalidate>
        <header class="dk-record__head">
            <div class="dk-record__name">
                <a class="dk-back" href="[[ $desk->resourceUrl($source) ]]" data-dk-list>[[! \Doppar\Desk\Support\Icon::svg('arrow-left') !]]<span>[[ $source->label() ]]</span></a>
                <h1 data-dk-title>[[ $title ]]</h1>
            </div>
            <div class="dk-record__tools" data-dk-tools>
                #if ($fields !== [])
                    <span class="dk-record__state" data-dk-state role="status"></span>
                #endif
                #if ($schema['history'])
                    <button type="button" class="dk-button dk-button--icon" data-dk-history aria-label="[[ \Doppar\Desk\Support\Words::of('History') ]]" title="[[ \Doppar\Desk\Support\Words::of('History') ]]" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('clock') !]]</button>
                #endif
                #if ($source instanceof \Doppar\Desk\Deleted\DeletedResource)
                    #foreach (array_reverse((array) $schema['actions']) as $name => $action)
                        <button type="button" class="dk-button [[ $action['danger'] ? 'dk-button--danger' : 'dk-button--main' ]]" data-dk-do="[[ $name ]]">[[! \Doppar\Desk\Support\Icon::svg($action['icon']) !]]<span>[[ $action['label'] ]]</span></button>
                    #endforeach
                #elseif ($record !== null)
                    <button type="button" class="dk-button dk-button--icon" data-dk-actions aria-label="[[ \Doppar\Desk\Support\Words::of('Actions') ]]" title="[[ \Doppar\Desk\Support\Words::of('Actions') ]]" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('more') !]]</button>
                #endif
                #if ($fields !== [] && $record !== null)
                    <button type="button" class="dk-button" data-dk-discard hidden>[[ \Doppar\Desk\Support\Words::of('Discard') ]]</button>
                    <button type="submit" class="dk-button dk-button--main" data-dk-submit>[[ \Doppar\Desk\Support\Words::of('Save changes') ]]</button>
                #elseif ($fields !== [])
                    <button type="button" class="dk-button" data-dk-submit="again" title="[[ \Doppar\Desk\Support\Words::of('Create it and start another one') ]]">[[ \Doppar\Desk\Support\Words::of('Create and add another') ]]</button>
                    <button type="submit" class="dk-button dk-button--main" data-dk-submit>[[ \Doppar\Desk\Support\Words::of('Create :name', ['name' => \Doppar\Desk\Support\Words::inside($source->singular())]) ]]</button>
                #endif
            </div>
        </header>
        #if ($source instanceof \Doppar\Desk\Deleted\DeletedResource)
            <p class="dk-record__gone">[[! \Doppar\Desk\Support\Icon::svg('trash') !]]<span>[[ \Doppar\Desk\Support\Words::of('This :name is deleted. Restore it to use it again.', ['name' => \Doppar\Desk\Support\Words::inside($source->singular())]) ]]</span></p>
        #endif
        <div class="dk-record__body">
            #foreach ([false, true] as $aside)
                <div class="[[ $aside ? 'dk-record__aside' : 'dk-record__main' ]]">
                    #foreach ($form->getSections() as $section)
                        #if ($section->isAside() === $aside)
                            [[! $section->html($values, $record === null) !]]
                        #endif
                    #endforeach
                    #if ($details !== [] && $aside === ($fields !== []))
                        <section class="dk-section">
                            <header><h2>[[ \Doppar\Desk\Support\Words::of('Details') ]]</h2></header>
                            <dl class="dk-facts">
                                #foreach ($details as $name => $column)
                                    <div>
                                        <dt>[[ $column->getLabel() ]]</dt>
                                        <dd data-detail="[[ $name ]]">[[! $column->html($record) !]]</dd>
                                    </div>
                                #endforeach
                            </dl>
                        </section>
                    #endif
                </div>
            #endforeach
        </div>
    </form>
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
<script src="[[ $desk->url('assets/fields.js') ]]?v=[[ $version ]]" defer></script>
<script src="[[ $desk->url('assets/form.js') ]]?v=[[ $version ]]" defer></script>
#if ($opened !== null)
    <script src="[[ $desk->url('assets/transfer.js') ]]?v=[[ $version ]]" defer></script>
#endif
#endsection
