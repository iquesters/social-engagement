<?php

namespace Iquesters\SocialEngagement\Support;

use Iquesters\SocialEngagement\Jobs\ReadMentionJob;
use Iquesters\SocialEngagement\Models\SocialAccount;

/**
 * Meta's messages: "someone named this account in a post". Each is signed with the Meta app's
 * secret. The post itself is read by a queued job, so Meta has its answer at once.
 */
final class Webhook
{
    /** What the Meta app must send when it checks the address: made from the app's secret, so there is nothing more to keep. */
    public static function verifyToken(): ?string
    {
        $secret = Settings::conf()->facebook_app_secret;

        return $secret === '' ? null : substr(hash_hmac('sha256', 'social-engagement webhook', $secret), 0, 32);
    }

    /** The address to enter in the Meta app (Webhooks, Instagram, field "mentions"). */
    public static function address(): string
    {
        return route('social-engagement.webhook');
    }

    public static function signed(string $body, string $signature): bool
    {
        $secret = Settings::conf()->facebook_app_secret;

        return $secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature);
    }

    /** One message can hold many. */
    public static function receive(string $body): void
    {
        $message = json_decode($body, true);
        if (! Settings::on() || ! is_array($message) || ($message['object'] ?? null) !== 'instagram') {
            return;
        }
        foreach (array_filter((array) ($message['entry'] ?? []), 'is_array') as $entry) {
            $account = self::id($entry['id'] ?? null);
            foreach (array_filter((array) ($entry['changes'] ?? []), 'is_array') as $change) {
                $post = self::id($change['value']['media_id'] ?? null);
                // With a comment_id: named in a comment, not in the post itself.
                if (($change['field'] ?? null) === 'mentions' && $account && $post && empty($change['value']['comment_id'])
                    && SocialAccount::query()->where('external_id', $account)->where('status', SocialAccount::CONNECTED)->exists()) {
                    ReadMentionJob::dispatch($account, $post);
                }
            }
        }
    }

    private static function id(mixed $id): ?string
    {
        return (is_string($id) || is_int($id)) && ctype_digit((string) $id) && strlen((string) $id) <= 64 ? (string) $id : null;
    }
}
