<?php

namespace Iquesters\SocialEngagement\Support;

/** What a post's text says: its hashtags, and whether it names an account. */
final class Caption
{
    /** @return list<string> lower case, without # */
    public static function hashtags(?string $text): array
    {
        // Combining marks belong to a letter in Bengali, Hindi and others.
        preg_match_all('/[#＃]([\p{L}\p{M}\p{N}_]+)/u', (string) $text, $found);

        return array_values(array_unique(array_map('mb_strtolower', $found[1] ?? [])));
    }

    /** The account's name as a word of its own, with or without @ (Instagram's API may leave the @ out). */
    public static function names(?string $text, string $handle): bool
    {
        if ($handle === '') {
            return false;
        }

        // Not as a hashtag, nor as part of a longer name; a full stop may end the sentence.
        return preg_match('/(?<![\p{L}\p{N}_.#])@?'.preg_quote($handle, '/').'(?![\p{L}\p{N}_]|\.[\p{L}\p{N}_])/iu', (string) $text) === 1;
    }

    /** "@Name", "name" or the profile's address as the bare name in lower case; null when it is none of these. */
    public static function handle(?string $typed): ?string
    {
        $name = trim((string) $typed);
        $name = preg_replace('#^(?:https?://)?(?:www\.)?instagram\.com/#i', '', $name) ?? '';
        $name = ltrim(preg_replace('#[/?].*$#', '', $name) ?? '', '@');

        return preg_match('/^[A-Za-z0-9._]{1,30}$/D', $name) ? strtolower($name) : null;
    }
}
