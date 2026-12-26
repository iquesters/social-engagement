<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Iquesters\Foundation\Support\LocalTime;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\Foundation\System\Http\ApiResponse;
use Iquesters\SocialEngagement\Database\Seeders\SocialEngagementSeeder;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;
use Iquesters\SocialEngagement\Support\EventSubject;
use Iquesters\SocialEngagement\Support\Moderation;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Support\SocialAccess;

/** Instagram posts of the organisation's galleries (generic table social-post-table): see, show, hide. */
class PostController extends Controller
{
    use ListsRows;

    /** Posts asked about in one call: Instagram takes no more. */
    private const READ_AGAIN = 50;

    private const TONES = [
        SocialPostPlacement::SHOWN => 'success',
        SocialPostPlacement::WAITING => 'warning',
        SocialPostPlacement::REPORTED => 'danger',
        SocialPostPlacement::HIDDEN => 'secondary',
        SocialPostPlacement::DELETED => 'secondary',
    ];

    /** The list's own page, for links in emails (its address holds the table's uid). */
    public function index(): RedirectResponse
    {
        $table = DB::table('table_schemas')->where('slug', SocialEngagementSeeder::POST_TABLE)->value('uid');
        abort_unless((bool) $table, 404);

        return redirect()->route('ui.list', $table);
    }

    public function data(Request $request, Reader $reader): JsonResponse
    {
        // Those Instagram didn't find a day ago: found now, they have their status back.
        $reader->check(SocialPost::query()->whereNotNull('missing_since')->whereNull('gone_at')
            ->whereHas('placements', fn (Builder $q) => $q->whereIn('organisation_id', SocialAccess::shownOrganisationIds($request->user())))
            ->oldest('missing_since')->limit(self::READ_AGAIN)->get());

        $query = $this->scoped($request);
        $status = self::text($request, 'status');
        if ($status === SocialPostPlacement::DELETED) {
            $query->whereHas('post', fn (Builder $q) => $q->whereNotNull('missing_since'));
        } elseif (isset(SocialPostPlacement::STATUSES[$status])) {
            $query->where('status', $status)->whereHas('post', fn (Builder $q) => $q->whereNull('missing_since'));
        }
        if ($search = self::text($request, 'search')) {
            $like = '%'.addcslashes(ltrim($search, '@#'), '%_\\').'%';
            $query->whereHas('post', fn (Builder $q) => $q->where('username', 'like', $like)->orWhere('caption', 'like', $like));
        }

        $post = SocialPost::query()->whereColumn('social_posts.id', 'social_post_placements.post_id');
        $when = (clone $post)->selectRaw('coalesce(social_posts.posted_at, social_post_placements.created_at)');
        $shown = (clone $post)->selectRaw('case when social_posts.missing_since is null then social_post_placements.status else ? end', [SocialPostPlacement::DELETED]);

        return $this->rows($request, $query, ['status_label' => $shown, 'when' => $when], function ($placements) {
            $titles = EventSubject::titles($placements->pluck('hashtag'));

            return $placements->map(fn (SocialPostPlacement $placement) => self::row($placement, $titles));
        });
    }

    public function record(Request $request, string $uid): JsonResponse
    {
        return ApiResponse::success($this->one($this->find($request, $uid)));
    }

    /** The post itself, and what people reported. */
    public function summary(Request $request, Reader $reader, string $uid): View
    {
        $placement = $this->find($request, $uid);
        if ($reader->check(collect([$placement->post]))) {
            $placement = $this->find($request, $uid);
        }

        return view('social-engagement::admin.post', ['row' => $this->one($placement), 'post' => $placement->post, 'reports' => $placement->reports()->with('user')->latest('id')->get()]);
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        Moderation::show($placement = $this->find($request, $uid));

        return response()->json(['success' => true, 'message' => 'The post is shown.', 'data' => $this->one($placement)]);
    }

    public function hide(Request $request, string $uid): JsonResponse
    {
        Moderation::hide($placement = $this->find($request, $uid));

        return response()->json(['success' => true, 'message' => 'The post is hidden, and stays hidden.', 'data' => $this->one($placement)]);
    }

    private function find(Request $request, string $uid): SocialPostPlacement
    {
        return $this->scoped($request)->where('uid', $uid)->firstOrFail();
    }

    /** @return Builder<SocialPostPlacement> */
    private function scoped(Request $request): Builder
    {
        return SocialPostPlacement::query()->with(['post', 'hashtag'])->whereIn('organisation_id', SocialAccess::shownOrganisationIds($request->user()))
            ->withExists(['reports as reported' => fn (Builder $q) => $q->where('status', SocialPostReport::OPEN)]);
    }

    private function one(SocialPostPlacement $placement): array
    {
        return self::row($placement, EventSubject::titles([$placement->hashtag]));
    }

    /** @param  array<string, string>  $titles */
    private static function row(SocialPostPlacement $placement, array $titles): array
    {
        $status = $placement->shownStatus();
        $deleted = $status === SocialPostPlacement::DELETED;

        return [
            'uid' => $placement->uid,
            // The opened record's title.
            'name' => $placement->post->username ? '@'.$placement->post->username : 'Instagram post',
            'username' => $placement->post->username ? '@'.$placement->post->username : 'Not given',
            'event' => self::plain($titles[$placement->hashtag->subject_uid] ?? 'Deleted event'),
            'hashtag' => '#'.$placement->hashtag->tag,
            'caption' => self::plain(mb_strimwidth((string) $placement->post->caption, 0, 120, '…')),
            'status' => $status,
            'status_label' => MasterList::label(SocialPostPlacement::STATUS_LIST, $status),
            'status_tone' => self::TONES[$status] ?? 'secondary',
            'when' => LocalTime::show($placement->post->posted_at ?? $placement->created_at, 'datetime') ?: null,
            // Also a post that shows, while a report is open: Show closes it.
            'can_show' => $deleted || ($status === SocialPostPlacement::SHOWN && ! $placement->getAttribute('reported')) ? '0' : '1',
            'can_hide' => $deleted || $status === SocialPostPlacement::HIDDEN ? '0' : '1',
        ];
    }
}
