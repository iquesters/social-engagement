<?php

namespace Iquesters\SocialEngagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Iquesters\Event\Models\Event;
use Iquesters\Foundation\System\Http\ApiResponse;
use Iquesters\SocialEngagement\Support\EventSubject;
use Iquesters\SocialEngagement\Support\PublicGallery;

/**
 * The photo screen for the hall: an event's gallery on a TV or projector. No sign-in: its address is
 * the key of the event's screen (event module, "Screens"); off there or no gallery: nothing here.
 *   GET /screen/{key}/photos       the page
 *   GET /screen/{key}/photos/data  what it shows now (the page asks every few seconds)
 */
class PhotoScreenController extends Controller
{
    public function show(string $key): View
    {
        $event = $this->event($key);

        return view('social-engagement::screen.photos', ['event' => $event, 'theme' => EventSubject::screenTheme($event), 'dataUrl' => route('social-engagement.screen.data', $key)]);
    }

    public function data(string $key): JsonResponse
    {
        $event = $this->event($key);

        return ApiResponse::success(PublicGallery::ofScreen($event) + ['theme' => EventSubject::screenTheme($event)], 'Photos.')->header('Cache-Control', 'no-store');
    }

    private function event(string $key): Event
    {
        $event = EventSubject::ofScreen($key);
        abort_unless($event && PublicGallery::isOn($event), 404);

        return $event;
    }
}
