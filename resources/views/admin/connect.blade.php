@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make(['Connect Instagram']))

@section('content')
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <h5 class="fs-6 mb-2">Connect {{ '@'.$handle }}</h5>
        <p class="mb-2">We only read posts that name you. We never post, comment or change anything.</p>
        <p class="small text-muted mb-1">You need:</p>
        <ul class="small text-muted">
            <li>an Instagram <strong>business or creator</strong> account (Instagram: Settings, Account type);</li>
            <li>a <strong>Facebook Page</strong> linked to it, that you manage.</li>
        </ul>
        <p class="small text-muted">Facebook asks you to sign in there and to allow it. Choose the Page and the Instagram account. We never see your password. Facebook's list also names comments and your Page's settings: they belong to being told about posts that name you, and we use them for nothing else.</p>
        @include('userinterface::components.form', ['id' => $formId, 'entity_uid' => $organisation?->uid ?? '', 'formData' => ''])
        <a href="{{ route('social-engagement.gallery') }}" class="small">Back</a>
    </div>
</div>
@endsection
