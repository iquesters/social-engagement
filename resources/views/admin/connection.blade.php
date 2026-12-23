{{-- The connection's state, with Connect or Disconnect. $entityUid: the organisation, or empty for the platform's. --}}
@if ($account)
    <p class="mb-2">
        <span class="badge text-bg-{{ $account->status === \Iquesters\SocialEngagement\Models\SocialAccount::CONNECTED ? 'success' : 'danger' }}">{{ \Iquesters\Foundation\Support\MasterList::label(\Iquesters\SocialEngagement\Models\SocialAccount::STATUS_LIST, $account->status) }}</span>
        <span class="fw-semibold ms-1">{{ '@'.$account->username }}</span>
        @if ($account->last_read_at)
            <span class="text-muted small ms-1">Last read {{ \Iquesters\Foundation\Support\LocalTime::show($account->last_read_at, 'datetime') }}</span>
        @endif
    </p>
    @if ($account->last_error)<p class="small text-danger">Instagram said: {{ $account->last_error }}</p>@endif
@endif
@if (! $ready)
    <p class="small text-muted mb-0">Connecting isn't set up on this platform yet.</p>
@elseif ($handle === '')
    <p class="small text-muted mb-0">Save the Instagram name first.</p>
@elseif (! $account || $account->status !== \Iquesters\SocialEngagement\Models\SocialAccount::CONNECTED)
    <a href="{{ $connectUrl }}" class="btn btn-sm btn-outline-primary mb-2"><i class="fab fa-instagram me-1"></i>{{ $account ? 'Connect again' : 'Connect Instagram' }}</a>
@endif
@if ($account)
    <p class="small text-muted mb-2">Disconnecting deletes our access. The posts already shown stay.</p>
    @include('userinterface::components.form', ['id' => $disconnectFormId, 'entity_uid' => $entityUid, 'formData' => ''])
@endif
