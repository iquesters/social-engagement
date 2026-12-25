<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\Organisation\Http\Controllers\Concerns\FollowsHeaderOrganisation;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\SocialEngagement\Instagram\InstagramClient;
use Iquesters\SocialEngagement\Instagram\InstagramFailed;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Support\Caption;
use Iquesters\SocialEngagement\Support\Connector;
use Iquesters\SocialEngagement\Support\Hashtags;
use Iquesters\SocialEngagement\Support\Settings;
use Iquesters\SocialEngagement\Support\SocialAccess;
use Iquesters\SocialEngagement\Support\SocialForms;
use Iquesters\SocialEngagement\Support\Webhook;

/** Instagram gallery: the settings of the header's organisation, and connecting Instagram (a super-admin with none chosen: the platform's). */
class GalleryController extends Controller
{
    use FollowsHeaderOrganisation, Loggable;

    public function __construct(private readonly Connector $connector, private readonly InstagramClient $instagram) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if (SocialAccess::isPlatformAdmin($user) && ! app(OrganisationContext::class)->id($user)) {
            return view('social-engagement::admin.platform', $this->connection(null) + ['formId' => SocialForms::DISCONNECT_PLATFORM, 'on' => Settings::on(), 'returnTo' => Connector::returnTo(), 'webhook' => Webhook::address(), 'verifyToken' => Webhook::verifyToken()]);
        }

        return $this->forHeaderOrganisation($request, SocialAccess::organisationIds($user), 'Instagram gallery', function (Organisation $organisation) {
            $gallery = SocialGallery::for((int) $organisation->id);

            return view('social-engagement::admin.gallery', $this->connection((int) $organisation->id) + [
                'organisation' => $organisation,
                'formId' => SocialForms::GALLERY,
                'disconnectFormId' => SocialForms::DISCONNECT,
                'on' => Settings::on(),
                'reading' => Settings::canRead((int) $organisation->id),
                'platform' => Settings::platformTagRequired() ? Settings::platformHandle() : '',
                'formData' => self::values($gallery),
            ]);
        });
    }

    /** @return array{account: ?SocialAccount, handle: string, ready: bool} */
    private function connection(?int $organisationId): array
    {
        return ['account' => SocialAccount::for($organisationId), 'handle' => Connector::handle($organisationId), 'ready' => Settings::on() && $this->instagram->ready()];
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
        if (($typed !== '' && ! $handle) || ($active && ! $handle)) {
            throw ValidationException::withMessages(['handle' => 'Enter your Instagram name, for example @riversidealumni.']);
        }
        $account = SocialAccount::for((int) $organisation->id);
        if ($account && strtolower($account->username) !== $handle) {
            throw ValidationException::withMessages(['handle' => 'You are connected as @'.$account->username.'. Disconnect it first to use another name.']);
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

    /** What we read, before going to Facebook. */
    public function connect(Request $request, ?string $uid = null): View|RedirectResponse
    {
        $organisation = $this->owner($request, $uid);
        $connection = $this->connection($organisation ? (int) $organisation->id : null);
        if (! $connection['ready'] || $connection['handle'] === '') {
            return $this->back($connection['ready'] ? 'Save the Instagram name first.' : 'Connecting isn\'t set up on this platform yet.', false);
        }

        return view('social-engagement::admin.connect', $connection + ['organisation' => $organisation, 'formId' => $organisation ? SocialForms::CONNECT : SocialForms::CONNECT_PLATFORM]);
    }

    /** Continue (form social-connect): the form engine goes to Facebook's page. */
    public function start(Request $request, ?string $uid = null): JsonResponse
    {
        $organisation = $this->owner($request, $uid);
        $connection = $this->connection($organisation ? (int) $organisation->id : null);
        abort_unless($connection['ready'] && $connection['handle'] !== '', 404);

        return response()->json(['success' => true, 'message' => 'Opening Facebook.', 'redirect_url' => $this->connector->start($request->session(), $organisation ? (int) $organisation->id : null, (int) $request->user()->getAuthIdentifier())]);
    }

    /** Back from Facebook. */
    public function callback(Request $request): RedirectResponse
    {
        $text = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : '';
        $started = $this->connector->started($request->session(), $text('state'), (int) $request->user()->getAuthIdentifier());
        if (! $started) {
            return $this->back('That took too long, or was started in another window. Please connect again.', false);
        }
        // Their rights are asked again: they may have changed meanwhile.
        abort_unless(SocialAccess::canManage($request->user(), $started['organisation']), 404);
        if ($text('code') === '') {
            return $this->back('Not connected. You can try again any time.', false);
        }
        try {
            $account = $this->connector->finish($text('code'), $started['organisation']);
        } catch (InstagramFailed $e) {
            static::logWarning('Instagram was not connected', ['organisation_id' => $started['organisation'], 'error' => $e->getMessage()]);

            return $this->back($e->getMessage(), false);
        }

        return $this->back('Connected: @'.$account->username.'.', true);
    }

    public function disconnect(Request $request, ?string $uid = null): JsonResponse
    {
        $this->connector->disconnect($this->owner($request, $uid)?->id);

        return response()->json(['success' => true, 'message' => 'Disconnected. We deleted our access; the posts already shown stay.', 'redirect_url' => route('social-engagement.gallery')]);
    }

    private function back(string $message, bool $good): RedirectResponse
    {
        return redirect()->route('social-engagement.gallery')->with($good ? 'success' : 'error', $message);
    }

    /** The organisation, or null for the platform's own (super-admins). */
    private function owner(Request $request, ?string $uid): ?Organisation
    {
        if ($uid === null) {
            abort_unless(SocialAccess::isPlatformAdmin($request->user()), 404);

            return null;
        }

        return $this->organisation($request, $uid);
    }

    private function organisation(Request $request, string $uid): Organisation
    {
        $organisation = Organisation::query()->where('uid', $uid)->firstOrFail();
        abort_unless(SocialAccess::canManage($request->user(), (int) $organisation->id), 404);

        return $organisation;
    }
}
