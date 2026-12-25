{{-- Record section (Instagram posts): the post, and what people reported. --}}
<div class="d-flex flex-wrap gap-3 small">
    @if ($post->media_url)
        @if ($post->media_type === 'VIDEO')
            <video src="{{ $post->media_url }}" controls preload="metadata" class="rounded" style="width: 220px; max-height: 280px;"></video>
        @else
            <img src="{{ $post->media_url }}" alt="Post by {{ $row['username'] }}" class="rounded" loading="lazy" referrerpolicy="no-referrer" style="width: 220px; max-height: 280px; object-fit: cover;">
        @endif
    @endif
    <div class="flex-fill" style="min-width: 220px;">
        <div class="mb-1"><span class="badge text-bg-{{ $row['status_tone'] }}">{{ $row['status_label'] }}</span> <span class="fw-semibold">{{ $row['username'] }}</span> <span class="text-muted">{{ $row['when'] }}</span></div>
        <div class="text-muted mb-2">{{ $row['event'] }} · {{ $row['hashtag'] }}</div>
        <div class="mb-2" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $post->caption }}</div>
        <a href="{{ $post->permalink }}" target="_blank" rel="noopener nofollow">Open on Instagram</a>
    </div>
</div>
@if ($reports->isNotEmpty())
    <h6 class="fs-6 mt-3 mb-1">Reports</h6>
    <ul class="small mb-0">
        @foreach ($reports as $report)
            <li>{{ \Iquesters\Foundation\Support\MasterList::label(\Iquesters\SocialEngagement\Models\SocialPostReport::REASON_LIST, $report->reason) }}{{ $report->note ? ': '.$report->note : '' }}
                <span class="text-muted">({{ $report->by() }}, {{ \Iquesters\Foundation\Support\MasterList::label(\Iquesters\SocialEngagement\Models\SocialPostReport::STATUS_LIST, $report->status) }}, {{ \Iquesters\Foundation\Support\LocalTime::show($report->created_at, 'datetime') }})</span></li>
        @endforeach
    </ul>
@endif
