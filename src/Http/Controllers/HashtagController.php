<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Iquesters\Foundation\Support\LocalTime;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\Foundation\System\Http\ApiResponse;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Support\EventSubject;
use Iquesters\SocialEngagement\Support\Hashtags;
use Iquesters\SocialEngagement\Support\SocialAccess;

/** Event hashtags (generic table social-hashtag-table). */
class HashtagController extends Controller
{
    use ListsRows;

    public function data(Request $request): JsonResponse
    {
        $query = $this->scoped($request);
        if ($search = self::text($request, 'search')) {
            $query->where('tag', 'like', '%'.addcslashes(ltrim($search, '#'), '%_\\').'%');
        }

        return $this->rows($request, $query, ['hashtag' => 'tag', 'status_label' => 'status', 'until' => 'active_until'], function ($hashtags) {
            $titles = EventSubject::titles($hashtags);

            return $hashtags->map(fn (SocialHashtag $hashtag) => self::row($hashtag, $titles));
        });
    }

    public function record(Request $request, string $uid): JsonResponse
    {
        $hashtag = $this->scoped($request)->where('uid', $uid)->firstOrFail();

        return ApiResponse::success(self::row($hashtag, EventSubject::titles([$hashtag])));
    }

    public function update(Request $request, string $uid): JsonResponse
    {
        $data = $request->validate(['tag' => ['required', 'string', 'max:'.(Hashtags::MAX + 1)]]);
        $hashtag = Hashtags::change($this->scoped($request)->where('uid', $uid)->firstOrFail(), $data['tag']);

        return response()->json(['success' => true, 'message' => 'The hashtag is now #'.$hashtag->tag.'.', 'data' => self::row($hashtag, EventSubject::titles([$hashtag]))]);
    }

    /** @return Builder<SocialHashtag> */
    private function scoped(Request $request): Builder
    {
        return SocialHashtag::query()->withCount(['placements as posts' => fn (Builder $q) => $q->where('status', 'shown')->whereHas('post', fn (Builder $post) => $post->whereNull('missing_since'))])
            ->whereIn('organisation_id', SocialAccess::shownOrganisationIds($request->user()));
    }

    /** @param  array<string, string>  $titles */
    private static function row(SocialHashtag $hashtag, array $titles): array
    {
        return [
            'uid' => $hashtag->uid,
            // The opened record's title.
            'name' => self::plain($titles[$hashtag->subject_uid] ?? '#'.$hashtag->tag),
            'tag' => $hashtag->tag,
            'hashtag' => '#'.$hashtag->tag,
            'event' => self::plain($titles[$hashtag->subject_uid] ?? 'Deleted event'),
            'posts' => (int) $hashtag->getAttribute('posts'),
            'status' => $hashtag->status,
            'status_label' => MasterList::label(SocialHashtag::STATUS_LIST, $hashtag->status),
            'status_tone' => $hashtag->status === SocialHashtag::CURRENT ? 'success' : 'secondary',
            'until' => LocalTime::show($hashtag->active_until, 'date') ?: null,
            'can_change' => $hashtag->status === SocialHashtag::CURRENT ? '1' : '0',
        ];
    }
}
