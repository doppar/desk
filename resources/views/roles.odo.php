#extends('desk::layout')
#section('content')
<section class="dk-grid">
    <header class="dk-heading">
        <div>
            <h1>[[ $source->label() ]]</h1>
            <p>[[ $source->description() ]]</p>
        </div>
    </header>
    <div class="dk-card">
        <div class="dk-blank">
            [[! \Doppar\Desk\Support\Icon::svg('shield') !]]
            <h2>[[ \Doppar\Desk\Support\Words::of('Roles are not used yet') ]]</h2>
            <p>[[ \Doppar\Desk\Support\Words::of('These commands create the tables and the first administrator. From then on people without a role see an empty panel.') ]]</p>
            <div class="dk-blank__code">
                <code>php pool migrate</code>
                <code>php pool desk:admin you@example.com</code>
            </div>
        </div>
    </div>
</section>
#endsection
