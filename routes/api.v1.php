<?php

/*
|--------------------------------------------------------------------------
| Social engagement API v1  →  /api/social-engagement/v1/...
|--------------------------------------------------------------------------
| Loaded by foundation's ModuleApi (declared in composer.json extra.platform.api), which adds the
| prefix, the shared request and response middleware and the "api.social-engagement.v1." names.
*/

use Illuminate\Support\Facades\Route;
use Iquesters\Foundation\Support\Uid;
use Iquesters\SocialEngagement\Http\Controllers\Api\PublicGalleryApiController;

Route::prefix('public')->name('public.')->group(function () {
    Route::middleware('throttle:60,1,social-gallery')->group(function () {
        Route::get('events/{uid}/gallery', [PublicGalleryApiController::class, 'event'])->where('uid', Uid::PATTERN)->name('events.gallery');
        Route::get('organisations/{uid}/gallery', [PublicGalleryApiController::class, 'organisation'])->where('uid', Uid::PATTERN)->name('organisations.gallery');
    });
    Route::post('posts/{uid}/report', [PublicGalleryApiController::class, 'report'])->where('uid', Uid::PATTERN)->middleware(['auth:sanctum', 'throttle:5,1,social-report'])->name('posts.report');
});
