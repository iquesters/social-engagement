@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make(['Instagram gallery', 'Platform']))

@section('content')
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <h5 class="fs-6 mb-1">The platform's Instagram account</h5>
        <p class="text-muted small mb-2">Posts that name this account are read for every organisation. To set up one organisation's gallery, choose it at the top of the page.</p>
        <ol class="small text-muted">
            <li>In Modules &gt; Settings &gt; social-engagement, enter the Meta app's id and secret and the platform's Instagram name, and switch the galleries on. {{ $on ? '(On now.)' : '(Off now.)' }}</li>
            <li>In the Meta app, add this address to "Valid OAuth redirect URIs": <code>{{ $returnTo }}</code></li>
            <li>In the Meta app, under Webhooks for Instagram, enter the address <code>{{ $webhook }}</code> and the verify token {!! $verifyToken ? '<code>'.e($verifyToken).'</code>' : '(shown here once the app\'s secret is saved)' !!}, and choose the field <code>mentions</code>.</li>
            <li>Connect here, as someone who manages the account's Facebook Page.</li>
        </ol>
        @include('social-engagement::admin.connection', ['connectUrl' => route('social-engagement.platform.connect'), 'disconnectFormId' => $formId, 'entityUid' => ''])
    </div>
</div>
@endsection
