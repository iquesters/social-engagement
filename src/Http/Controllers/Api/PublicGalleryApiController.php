<?php

namespace Iquesters\SocialEngagement\Http\Controllers\Api;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\Foundation\System\Http\ApiResponse;
use Iquesters\SocialEngagement\Models\SocialPostReport;
use Iquesters\SocialEngagement\Support\Moderation;
use Iquesters\SocialEngagement\Support\PublicGallery;

/** The gallery for the website and the apps. No sign-in needed; signed in, also of members-only events. */
class PublicGalleryApiController extends Controller
{
    /** Data is null when the event has no gallery (or can't be seen by this person): show nothing. */
    public function event(Request $request, string $uid): JsonResponse
    {
        return ApiResponse::success(PublicGallery::ofEvent($this->viewer($request), $uid, $this->page($request)), 'Gallery.');
    }

    public function organisation(Request $request, string $uid): JsonResponse
    {
        return ApiResponse::success(PublicGallery::ofOrganisation($uid, $this->page($request)), 'Gallery.');
    }

    /** "Report or remove": anyone, also without an account. */
    public function report(Request $request, string $uid): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', Rule::in(MasterList::keys(SocialPostReport::REASON_LIST))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        // The same answer when it is no longer shown: that is what they asked for.
        if ($post = PublicGallery::post($uid)) {
            Moderation::report($post, $data['reason'], $data['note'] ?? null, ($id = $this->viewer($request)?->getAuthIdentifier()) ? (int) $id : null);
        }

        return ApiResponse::success(null, 'Thank you. The organisers will look at it.');
    }

    private function page(Request $request): int
    {
        return (int) ($request->validate(['page' => ['nullable', 'integer', 'between:1,1000']])['page'] ?? 1);
    }

    private function viewer(Request $request): ?Authenticatable
    {
        return $request->user() ?? (config('auth.guards.sanctum') ? $request->user('sanctum') : null);
    }
}
