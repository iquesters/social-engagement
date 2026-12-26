<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\Organisation\Http\Controllers\Concerns\FollowsHeaderOrganisation;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\SocialEngagement\Instagram\InstagramClient;
use Iquesters\SocialEngagement\Instagram\InstagramFailed;
use Iquesters\SocialEngagement\Jobs\FetchPostsJob;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Support\Caption;
use Iquesters\SocialEngagement\Support\Connector;
use Iquesters\SocialEngagement\Support\Hashtags;
use Iquesters\SocialEngagement\Support\Settings;
use Iquesters\SocialEngagement\Support\SocialAccess;
use Iquesters\SocialEngagement\Support\SocialForms;
use Iquesters\SocialEngagement\Support\Webhook;

/** Photo gallery: the settings of the header's organisation, or, for a super-admin with none chosen, connecting the platform's Instagram. */
class GalleryController extends Controller
{
    use FollowsHeaderOrganisation, Loggable;

    public function __construct(private readonly Connector $connector, private readonly InstagramClient $instagram) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if (SocialAccess::isPlatformAdmin($user) && ! app(OrganisationContext::class)->id($user)) {
            return view('social-engagement::admin.platform', $this->connection() + ['formId' => SocialForms::DISCONNECT, 'on' => Settings::on(), 'returnTo' => Connector::returnTo(), 'webhook' => Webhook::address(), 'verifyToken' => Webhook::verifyToken()]);
        }

        return $this->forHeaderOrganisation($request, SocialAccess::organisationIds($user), 'Photo gallery', function (Organisation $organisation) {
            $gallery = SocialGallery::for((int) $organisation->id);

            return view('social-engagement::admin.gallery', [
                'organisation' => $organisation,
                'formId' => SocialForms::GALLERY,
                'on' => Settings::on(),
                'reading' => Settings::canRead(),
                'fetchFormId' => SocialForms::FETCH,
                'fetches' => self::fetches($organisation),
                'fetched' => self::posts($organisation)->max('last_seen_at'),
                'platform' => Settings::platformHandle(),
                'formData' => self::values($gallery),
            ]);
        });
    }

    /** @return array{account: ?SocialAccount, handle: string, ready: bool} */
    private function connection(): array
    {
        return ['account' => SocialAccount::platform(), 'handle' => Settings::platformHandle(), 'ready' => Settings::on() && $this->instagram->ready()];
    }

    private static function values(?SocialGallery $gallery): array
    {
        return ['active' => (bool) $gallery?->active, 'handle' => $gallery?->handle ? '@'.$gallery->handle : '', 'new_posts' => $gallery?->approve_first ? 'approve' : 'show'];
    }

    /** Save the settings (form social-gallery-settings). */
    public function update(Request $request, string $uid): JsonResponse
    {
        $organisation = $this->organisation($request, $uid);
        $data = $request->validate(['active' => ['nullable', 'boolean'], 'handle' => ['nullable', 'string', 'max:200'], 'new_posts' => ['required', 'in:show,approve']]);
        $active = (bool) ($data['active'] ?? false);
        $typed = trim((string) ($data['handle'] ?? ''));
        $handle = Caption::handle($typed);
        if ($typed !== '' && ! $handle) {
            throw ValidationException::withMessages(['handle' => 'Enter your Instagram name, for example @riversidealumni.']);
        }

        $gallery = DB::transaction(function () use ($organisation, $active, $handle, $data) {
            $gallery = SocialGallery::query()->firstOrNew(['organisation_id' => $organisation->id]);
            $gallery->fill(['active' => $active, 'handle' => $handle, 'approve_first' => $data['new_posts'] === 'approve']);
            $changes = [];
            foreach (array_keys($gallery->getDirty()) as $field) {
                if ($field !== 'organisation_id') {
                    $changes[$field] = [$gallery->getOriginal($field), $gallery->getAttribute($field)];
                }
            }
            $gallery->save();
            ActivityLog::recordChange('social-engagement.gallery_changed', $gallery, $changes);

            return $gallery;
        });
        if ($active) {
            Hashtags::refreshFor((int) $organisation->id);
        }

        return response()->json(['success' => true, 'message' => $active ? 'Saved. Each event has its hashtag in Event hashtags.' : 'Saved. The gallery is off.', 'data' => self::values($gallery)]);
    }

    /** Fetch now (form social-gallery-fetch): every post of the organisation is read again, in the background. */
    public function fetch(Request $request, string $uid): JsonResponse
    {
        $organisation = $this->organisation($request, $uid);
        $posts = Settings::canRead() ? self::posts($organisation)->pluck('id') : collect();
        if ($posts->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'There are no posts to fetch yet.'], 422);
        }
        $gap = (int) Settings::conf()->fetch_gap_minutes;
        $key = self::fetchKey($organisation);
        // The gap is taken in one step: two clicks at the same moment are one fetch.
        if (self::fetches($organisation)['next'] || ! Cache::add($key.'.gap', now()->addMinutes($gap)->getTimestamp(), now()->addMinutes($gap))) {
            return response()->json(['success' => false, 'message' => 'You can\'t fetch again yet. Please reload this page to see when.'], 429);
        }
        RateLimiter::hit($key, 86400);
        foreach ($posts->chunk(FetchPostsJob::AT_ONCE) as $chunk) {
            FetchPostsJob::dispatch($chunk->map(fn ($id) => (int) $id)->values()->all());
        }

        return response()->json(['success' => true, 'message' => 'Fetching. The gallery is up to date in a moment.', 'redirect_url' => route('social-engagement.gallery')]);
    }

    /**
     * How often this organisation can still fetch; a super-admin sets the times and the gap.
     *
     * @return array{times: int, left: int, next: ?Carbon} next: when it can fetch again; null: now
     */
    private static function fetches(Organisation $organisation): array
    {
        $key = self::fetchKey($organisation);
        $times = (int) Settings::conf()->fetch_times_per_day;
        $left = max(0, RateLimiter::remaining($key, $times));
        $next = max((int) Cache::get($key.'.gap'), $left === 0 ? now()->getTimestamp() + RateLimiter::availableIn($key) : 0);

        return ['times' => $times, 'left' => $left, 'next' => $next > now()->getTimestamp() ? Carbon::createFromTimestamp($next) : null];
    }

    private static function fetchKey(Organisation $organisation): string
    {
        return 'social-engagement.fetch.'.$organisation->id;
    }

    /** @return Builder<SocialPost> */
    private static function posts(Organisation $organisation): Builder
    {
        return SocialPost::query()->whereHas('placements', fn (Builder $q) => $q->where('organisation_id', $organisation->id));
    }

    /** What we read, before going to Facebook. */
    public function connect(Request $request): View|RedirectResponse
    {
        abort_unless(SocialAccess::isPlatformAdmin($request->user()), 404);
        $connection = $this->connection();
        if (! $connection['ready'] || $connection['handle'] === '') {
            return $this->back($connection['ready'] ? 'Save the Instagram name first.' : 'Connecting isn\'t set up on this platform yet.', false);
        }

        return view('social-engagement::admin.connect', $connection + ['formId' => SocialForms::CONNECT]);
    }

    /** Continue (form social-connect-platform): the form engine goes to Facebook's page. */
    public function start(Request $request): JsonResponse
    {
        abort_unless(SocialAccess::isPlatformAdmin($request->user()), 404);
        $connection = $this->connection();
        abort_unless($connection['ready'] && $connection['handle'] !== '', 404);

        return response()->json(['success' => true, 'message' => 'Opening Facebook.', 'redirect_url' => $this->connector->start($request->session(), (int) $request->user()->getAuthIdentifier())]);
    }

    /** Back from Facebook. */
    public function callback(Request $request): RedirectResponse
    {
        // Asked again: their rights may have changed meanwhile.
        abort_unless(SocialAccess::isPlatformAdmin($request->user()), 404);
        $text = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : '';
        if (! $this->connector->started($request->session(), $text('state'), (int) $request->user()->getAuthIdentifier())) {
            return $this->back('That took too long, or was started in another window. Please connect again.', false);
        }
        if ($text('code') === '') {
            return $this->back('Not connected. You can try again any time.', false);
        }
        try {
            $account = $this->connector->finish($text('code'));
        } catch (InstagramFailed $e) {
            // Without the names of the accounts the person has.
            static::logWarning('Instagram was not connected', ['error' => preg_replace('/@[\w.]+\w/', '@…', $e->getMessage())]);

            return $this->back($e->getMessage(), false);
        }

        return $this->back('Connected: @'.$account->username.'.', true);
    }

    public function disconnect(Request $request): JsonResponse
    {
        abort_unless(SocialAccess::isPlatformAdmin($request->user()), 404);
        $this->connector->disconnect();

        return response()->json(['success' => true, 'message' => 'Disconnected. We deleted our access; the posts already shown stay.', 'redirect_url' => route('social-engagement.gallery')]);
    }

    private function back(string $message, bool $good): RedirectResponse
    {
        return redirect()->route('social-engagement.gallery')->with($good ? 'success' : 'error', $message);
    }

    private function organisation(Request $request, string $uid): Organisation
    {
        $organisation = Organisation::query()->where('uid', $uid)->firstOrFail();
        abort_unless(SocialAccess::canManage($request->user(), (int) $organisation->id), 404);

        return $organisation;
    }
}
