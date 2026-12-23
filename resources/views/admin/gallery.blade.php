@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make(['Instagram gallery', $organisation->name]))

@section('content')
<div class="d-grid gap-3">
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5 class="fs-6 mb-1">Instagram gallery of {{ $organisation->name }}</h5>
            <p class="text-muted small mb-2">
                People post on Instagram{{ $platform !== '' ? ', tag @'.$platform.' on the photo' : '' }} and write your name and the event's hashtag in the caption. Their posts show on the event's page.
            </p>
            @if (! $on)
                <div class="alert alert-info small py-2">Instagram galleries aren't switched on for this platform yet. You can fill this in already.</div>
            @elseif (! $reading)
                <div class="alert alert-info small py-2">No Instagram account is connected yet, so no posts are read.</div>
            @endif

            {{-- Form schema social-gallery-settings; entity_uid: the organisation. --}}
            @include('userinterface::components.form', [
                'id' => $formId,
                'entity_uid' => $organisation->uid,
                'form_mode' => $formData['handle'] === '' ? 'edit' : 'view',
                'formData' => json_encode($formData, JSON_UNESCAPED_UNICODE),
            ])
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h6 class="fs-6 mb-1">Connect Instagram{{ $platform !== '' ? ' (optional)' : '' }}</h6>
            <p class="text-muted small mb-3">With your own account connected, a post also counts when people tag you on the photo instead of writing your name.</p>
            @include('social-engagement::admin.connection', ['connectUrl' => route('social-engagement.gallery.connect', $organisation->uid), 'disconnectFormId' => $disconnectFormId, 'entityUid' => $organisation->uid])
        </div>
    </div>
</div>
@endsection
