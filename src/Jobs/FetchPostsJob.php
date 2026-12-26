<?php

namespace Iquesters\SocialEngagement\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Iquesters\Foundation\Support\Deploying;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Support\Settings;

/** Reads these posts again: an organisation's admin pressed "Fetch now". */
class FetchPostsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Instagram takes this many in one call. */
    public const AT_ONCE = 50;

    public int $tries = 3;

    /** Seconds before the 2nd and 3rd try. */
    public array $backoff = [60, 300];

    /** @param  list<int>  $postIds */
    public function __construct(public array $postIds) {}

    public function handle(Reader $reader): void
    {
        if (Settings::on()) {
            Deploying::work('fetching Instagram posts', fn () => $reader->fetch(SocialPost::query()->whereIn('id', $this->postIds)->get()));
        }
    }
}
