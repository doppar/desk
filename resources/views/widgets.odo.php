<div class="dk-widgets">
    #foreach ($widgets as $name => $widget)
        <section class="dk-section dk-widget dk-widget--[[ $widget->kind() ]] is-loading" style="--span: [[ $widget->getWidth() ]]" data-widget="[[ $name ]]" data-kind="[[ $widget->kind() ]]" data-refresh="[[ $widget->getRefresh() ]]" [[! $widget->isDated() ? 'data-dated' : '' !]] aria-label="[[ $widget->getLabel() ]]">
            <header class="dk-widget__head">
                [[! $widget->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($widget->getIcon()) !]]
                <div>
                    <h2>[[ $widget->getLabel() ]]</h2>
                    #if ($widget->getDescription() !== null)
                        <p>[[ $widget->getDescription() ]]</p>
                    #endif
                </div>
                <div class="dk-widget__tools"></div>
            </header>
            <div class="dk-widget__body" aria-busy="true"></div>
        </section>
    #endforeach
</div>
