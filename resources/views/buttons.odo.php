#foreach ($buttons as $name => $button)
    #if ($button->getUrl() !== null)
        <a class="dk-button [[ $button->isDanger() ? 'dk-button--danger' : ($button->isMain() ? 'dk-button--main' : '') ]]" href="[[ $button->getUrl() ]]">[[! $button->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($button->getIcon()) !]]<span>[[ $button->getLabel() ]]</span></a>
    #else
        <button type="button" class="dk-button [[ $button->isDanger() ? 'dk-button--danger' : ($button->isMain() ? 'dk-button--main' : '') ]]" data-dk-button="[[ $name ]]" data-question="[[ $button->getQuestion() ?? '' ]]" [[! $button->isDanger() ? 'data-danger' : '' !]] [[! $button->getForm()->isEmpty() ? '' : 'data-form aria-haspopup="dialog"' !]]>[[! $button->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($button->getIcon()) !]]<span>[[ $button->getLabel() ]]</span></button>
    #endif
#endforeach
