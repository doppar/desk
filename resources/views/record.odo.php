#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
<div class="dk-sheet">
    <form class="dk-record" data-dk-form novalidate>
        <header class="dk-record__head">
            <div class="dk-record__name">
                <a class="dk-back" href="[[ $desk->url($source->slug()) ]]" data-dk-list>[[! \Doppar\Desk\Support\Icon::svg('arrow-left') !]]<span>[[ $source->label() ]]</span></a>
                <h1 data-dk-title>[[ $title ]]</h1>
            </div>
            <div class="dk-record__tools" data-dk-tools>
                #if ($fields !== [])
                    <span class="dk-record__state" data-dk-state role="status"></span>
                #endif
                #if ($record !== null)
                    <button type="button" class="dk-button dk-button--icon" data-dk-actions aria-label="Actions" title="Actions" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('more') !]]</button>
                #endif
                #if ($fields !== [] && $record !== null)
                    <button type="button" class="dk-button" data-dk-discard hidden>Discard</button>
                    <button type="submit" class="dk-button dk-button--main" data-dk-submit>Save changes</button>
                #elseif ($fields !== [])
                    <button type="submit" class="dk-button" data-dk-submit="again" title="Create it and start another one">Create and add another</button>
                    <button type="submit" class="dk-button dk-button--main" data-dk-submit>Create [[ lcfirst($source->singular()) ]]</button>
                #endif
            </div>
        </header>
        <div class="dk-record__body">
            #foreach ([false, true] as $aside)
                <div class="[[ $aside ? 'dk-record__aside' : 'dk-record__main' ]]">
                    #foreach ($form->getSections() as $section)
                        #if ($section->isAside() === $aside && array_filter($section->getFields(), fn($field) => isset($fields[$field->getName()])) !== [])
                            <section class="dk-section">
                                #if ($section->getTitle() !== '')
                                    <header>
                                        <h2>[[ $section->getTitle() ]]</h2>
                                        #if ($section->getDescription() !== null)
                                            <p>[[ $section->getDescription() ]]</p>
                                        #endif
                                    </header>
                                #endif
                                <div class="dk-section__fields">
                                    #foreach ($section->getFields() as $field)
                                        #if (isset($fields[$field->getName()]))
                                            [[! $field->html($values[$field->getName()], $record === null) !]]
                                        #endif
                                    #endforeach
                                </div>
                            </section>
                        #endif
                    #endforeach
                    #if ($details !== [] && $aside === ($fields !== []))
                        <section class="dk-section">
                            <header><h2>Details</h2></header>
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
</div>
#if (array_filter($fields, fn($field) => $field->type() === 'rich') !== [])
    <script src="[[ $desk->url('assets/editor.js') ]]?v=[[ $version ]]" defer></script>
#endif
<script src="[[ $desk->url('assets/fields.js') ]]?v=[[ $version ]]" defer></script>
<script src="[[ $desk->url('assets/form.js') ]]?v=[[ $version ]]" defer></script>
#endsection
