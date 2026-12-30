#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
[[! ripple(\Doppar\Desk\Components\GridComponent::class, ['resource' => $source->path()]) !]]
<script src="[[ $desk->url('assets/transfer.js') ]]?v=[[ $version ]]" defer></script>
#if ($form->getModal() !== null)
    #if (array_filter($form->getFields(), fn($field) => $field->type() === 'rich') !== [])
        <script src="[[ $desk->url('assets/editor.js') ]]?v=[[ $version ]]" defer></script>
    #endif
    #if (array_filter($form->getFields(), fn($field) => $field instanceof \Doppar\Desk\Form\Fields\TakesFiles) !== [])
        <script src="[[ $desk->url('assets/media.js') ]]?v=[[ $version ]]" defer></script>
    #endif
    <script src="[[ $desk->url('assets/fields.js') ]]?v=[[ $version ]]" defer></script>
    <script src="[[ $desk->url('assets/form.js') ]]?v=[[ $version ]]" defer></script>
#endif
#endsection
