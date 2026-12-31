#if ($field['type'] === 'hidden')
    <input type="hidden" name="[[ $field['name'] ]]" value="[[ $field['value'] ?? '' ]]">
#elseif ($field['type'] === 'checkbox')
    <label class="dk-tick dk-gate__tick"><input type="checkbox" name="[[ $field['name'] ]]" value="1"><i>[[! \Doppar\Desk\Support\Icon::svg('check') !]]</i><span>[[ $field['label'] ]]</span></label>
#else
    <div class="dk-entry" data-entry="[[ $field['name'] ]]" [[! ($field['isHidden'] ?? false) ? 'hidden' : '' !]]>
        <div class="dk-entry__label">
            <label for="field-[[ ($prefix ?? '') . $field['name'] ]]">[[ $field['label'] ]]</label>
            #if (($field['link'] ?? null) !== null)
                <a class="dk-gate__aside" href="[[ $desk->url($field['link'][0]) ]]">[[ $field['link'][1] ]]</a>
            #endif
        </div>
        <div class="dk-input">
            <input id="field-[[ ($prefix ?? '') . $field['name'] ]]" name="[[ $field['name'] ]]" value="[[ $field['value'] ?? '' ]]" type="[[ $field['type'] === 'code' ? 'text' : $field['type'] ]]" autocomplete="[[ $field['complete'] ]]" aria-describedby="error-[[ ($prefix ?? '') . $field['name'] ]]" [[! $field['type'] === 'code' ? 'inputmode="numeric" maxlength="7" class="dk-code-input"' : 'maxlength="255"' !]] [[! ($field['isFirst'] ?? false) ? 'autofocus' : '' !]]>
            #if ($field['type'] === 'password')
                <button type="button" class="dk-input__button" data-reveal aria-label="[[ \Doppar\Desk\Support\Words::of('Show the password') ]]" aria-pressed="false">[[! \Doppar\Desk\Support\Icon::svg('eye') !]][[! \Doppar\Desk\Support\Icon::svg('eye-off') !]]</button>
            #endif
        </div>
        #if (($field['help'] ?? '') !== '')
            <p class="dk-entry__help">[[ $field['help'] ]]</p>
        #endif
        <p class="dk-entry__error" id="error-[[ ($prefix ?? '') . $field['name'] ]]" data-error hidden></p>
    </div>
#endif
