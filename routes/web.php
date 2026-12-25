<?php

use Illuminate\Support\Facades\Route;
use Iquesters\Foundation\Support\Uid;
use Iquesters\SocialEngagement\Http\Controllers\GalleryController;
use Iquesters\SocialEngagement\Http\Controllers\HashtagController;
use Iquesters\SocialEngagement\Http\Controllers\PostController;
use Iquesters\SocialEngagement\Http\Controllers\WebhookController;

// Meta's messages; no session, sign-in or CSRF (signed).
Route::get('social-engagement/webhook', [WebhookController::class, 'verify'])->name('social-engagement.webhook');
Route::post('social-engagement/webhook', [WebhookController::class, 'receive']);

// Super-admins and org-admins; the controllers limit them to their organisations.
Route::middleware(['web', 'auth', 'ensure.social.manager'])->prefix('social-engagement')->name('social-engagement.')->group(function () {
    // The settings of the organisation chosen in the header (form social-gallery-settings).
    Route::get('gallery', [GalleryController::class, 'index'])->name('gallery');
    Route::put('gallery/{uid}', [GalleryController::class, 'update'])->where('uid', Uid::PATTERN)->name('gallery.update');

    // Connect Instagram: a page that says what we read, Facebook, and back.
    Route::get('gallery/{uid}/connect', [GalleryController::class, 'connect'])->where('uid', Uid::PATTERN)->name('gallery.connect');
    Route::post('gallery/{uid}/connect', [GalleryController::class, 'start'])->where('uid', Uid::PATTERN)->middleware('throttle:10,1,social-connect')->name('gallery.start');
    Route::post('gallery/{uid}/disconnect', [GalleryController::class, 'disconnect'])->where('uid', Uid::PATTERN)->name('gallery.disconnect');
    Route::get('connect/callback', [GalleryController::class, 'callback'])->middleware('throttle:20,1,social-connect-back')->name('connect.callback');

    // The platform's own account (super-admins).
    Route::get('platform/connect', [GalleryController::class, 'connect'])->name('platform.connect');
    Route::post('platform/connect', [GalleryController::class, 'start'])->middleware('throttle:10,1,social-connect')->name('platform.start');
    Route::post('platform/disconnect', [GalleryController::class, 'disconnect'])->name('platform.disconnect');

    // Event hashtags (generic table social-hashtag-table).
    Route::get('hashtags/data', [HashtagController::class, 'data'])->name('hashtags.data');
    Route::get('hashtags/data/{uid}', [HashtagController::class, 'record'])->where('uid', Uid::PATTERN)->name('hashtags.record');
    Route::put('hashtags/{uid}', [HashtagController::class, 'update'])->where('uid', Uid::PATTERN)->name('hashtags.update');

    // Instagram posts (generic table social-post-table).
    Route::get('posts', [PostController::class, 'index'])->name('posts');
    Route::get('posts/data', [PostController::class, 'data'])->name('posts.data');
    Route::get('posts/data/{uid}', [PostController::class, 'record'])->where('uid', Uid::PATTERN)->name('posts.record');
    Route::get('posts/{uid}/summary', [PostController::class, 'summary'])->where('uid', Uid::PATTERN)->name('posts.summary');
    Route::post('posts/{uid}/show', [PostController::class, 'show'])->where('uid', Uid::PATTERN)->name('posts.show');
    Route::post('posts/{uid}/hide', [PostController::class, 'hide'])->where('uid', Uid::PATTERN)->name('posts.hide');
});
