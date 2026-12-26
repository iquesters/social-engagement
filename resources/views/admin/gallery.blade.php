@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make(['Photo gallery', $organisation->name]))

@section('content')
<div class="d-grid gap-3">
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5 class="fs-6 mb-1">Photo gallery of {{ $organisation->name }}</h5>
            <p class="text-muted small mb-2">
                People post on Instagram and write {{ $platform === '' ? '' : '@'.$platform.($formData['handle'] === '' ? ' and ' : ', ') }}{{ $formData['handle'] === '' ? '' : 'your name and ' }}the event's hashtag in the caption. Their posts show on the event's page.
            </p>
            @if (! $on)
                <div class="alert alert-info small py-2">Photo galleries aren't switched on for this platform yet. You can fill this in already.</div>
            @elseif (! $reading)
                <div class="alert alert-info small py-2">No Instagram account is connected yet, so no posts are read.</div>
            @endif

            {{-- Form schema social-gallery-settings; entity_uid: the organisation. --}}
            @include('userinterface::components.form', [
                'id' => $formId,
                'entity_uid' => $organisation->uid,
                'form_mode' => $formData['active'] || $formData['handle'] !== '' ? 'view' : 'edit',
                'formData' => json_encode($formData, JSON_UNESCAPED_UNICODE),
            ])
        </div>
    </div>

    @if ($on && $reading)
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <p class="small text-muted mb-2">Last fetched: {{ $fetched ? \Iquesters\Foundation\Support\LocalTime::show($fetched, 'datetime') : 'not yet' }}. {{ $fetches['left'] }} of {{ $fetches['times'] }} fetches left in 24 hours.@if ($fetches['next']) You can fetch again at {{ \Iquesters\Foundation\Support\LocalTime::show($fetches['next'], 'datetime') }}.@endif</p>
            @if ($fetches['next'])
                <div class="d-flex gap-2 lab-form-actions justify-content-end"><button type="button" class="btn btn-sm btn-outline-primary" disabled>Fetch now</button></div>
            @else
                @include('userinterface::components.form', ['id' => $fetchFormId, 'entity_uid' => $organisation->uid, 'formData' => ''])
            @endif
        </div>
    </div>
    @endif
</div>
@endsection
