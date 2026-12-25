<?php

namespace Iquesters\SocialEngagement\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Iquesters\Foundation\Support\Deploying;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Support\Settings;

/**
 * Reads the post Meta told us about. Later again when Instagram doesn't answer, doesn't find the
 * post yet, or someone has to connect again first: Meta tells us only once.
 */
class ReadMentionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** A post Instagram doesn't find is tried this many times. */
    private const NOT_FOUND_TRIES = 5;

    /** Kept this long while Instagram doesn't answer or isn't connected. */
    private const KEEP_DAYS = 7;

    /** Seconds before the 2nd, 3rd… try; later ones as the last. */
    public array $backoff = [60, 300, 1800, 7200];

    public function __construct(public string $instagramId, public string $mediaId) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDays(self::KEEP_DAYS);
    }

    public function handle(Reader $reader): void
    {
        if (! Settings::on()) {
            return;
        }
        $found = Deploying::work('reading an Instagram post', fn () => $reader->mention($this->instagramId, $this->mediaId));
        // Never found: deleted or made private meanwhile, which is no error.
        if (! $found && ($this->attempts() < self::NOT_FOUND_TRIES || ! Settings::canRead())) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 7200);
        }
    }
}
