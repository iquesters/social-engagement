<?php

namespace Iquesters\SocialEngagement\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Iquesters\Foundation\Support\Deploying;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Support\Settings;

/** Reads the post Meta told us about. Later again when Instagram doesn't answer, or doesn't find the post yet. */
class ReadMentionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** Seconds before the 2nd, 3rd… try. */
    public array $backoff = [60, 300, 1800, 7200];

    public function __construct(public string $instagramId, public string $mediaId) {}

    public function handle(Reader $reader): void
    {
        if (! Settings::on()) {
            return;
        }
        $found = Deploying::work('reading an Instagram post', fn () => $reader->mention($this->instagramId, $this->mediaId));
        // Never found: deleted or made private meanwhile, which is no error.
        if (! $found && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 60);
        }
    }
}
