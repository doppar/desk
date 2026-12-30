#extends('desk::layout')
#section('content')
<script type="application/json" id="desk-schema">[[! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !]]</script>
<script type="application/json" id="desk-icons">[[! json_encode(\Doppar\Desk\Support\Icon::all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !]]</script>
[[! ripple(\Doppar\Desk\Components\GridComponent::class, ['resource' => $source->slug()]) !]]
#endsection
