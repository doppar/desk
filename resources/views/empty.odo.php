#extends('desk::layout')
#section('content')
<div class="dk-blank">
    [[! \Doppar\Desk\Support\Icon::svg('table') !]]
    <h1>Nothing to show yet</h1>
    <p>Create the first resource with this command, or ask for access to the ones that exist.</p>
    <code>php pool make:desk User</code>
</div>
#endsection
