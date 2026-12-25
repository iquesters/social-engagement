<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Support\Caption;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Tests\TestCase;

class ReaderTest extends TestCase
{
    private function read(): array
    {
        return app(Reader::class)->read();
    }

    /** One organisation with a gallery and one event; the platform's account is connected. Gives the event's hashtag. */
    private function club(array $gallery = []): string
    {
        $this->settings();
        $this->account();
        $this->gallery($club = $this->makeOrganisation(), more: $gallery);
        $this->makeEvent($club);

        return '#'.SocialHashtag::query()->sole()->tag;
    }

    public function test_a_post_needs_the_platform_the_organiser_and_the_hashtag(): void
    {
        $tag = $this->club();
        $this->instagram(['900' => [
            $this->instagramPost('1', "Great day with @BookClub {$tag}!"),
            $this->instagramPost('2', "No organiser {$tag}"),
            $this->instagramPost('3', 'With @bookclub but no hashtag'),
            $this->instagramPost('4', "Another name @bookclub_pune {$tag}"),
            $this->instagramPost('5', "The API left the @ out: bookclub. {$tag}"),
            $this->instagramPost('6', "A longer hashtag @bookclub {$tag}x"),
        ]]);

        $this->assertSame(['accounts' => 1, 'posts' => 2, 'new' => 2, 'gone' => 0], $this->read());
        $this->assertEqualsCanonicalizing(['1', '5'], SocialPost::query()->pluck('external_id')->all());
        $this->assertSame(2, SocialPostPlacement::query()->where('status', 'shown')->where('created_by', 0)->count());
        // Again: nothing twice.
        $this->assertSame(0, $this->read()['new']);
        $this->assertSame(2, SocialPostPlacement::query()->count());
    }

    public function test_an_organisers_own_account_tells_that_they_are_tagged(): void
    {
        $this->settings();
        $this->account();
        $this->gallery($club = $this->makeOrganisation());
        $this->account($club, '901', 'bookclub');
        $this->makeEvent($club);
        $tag = '#'.SocialHashtag::query()->sole()->tag;
        $this->instagram([
            '900' => [$this->instagramPost('1', $tag)],
            // 1: both tagged. 2: the platform named in the text. 3: the platform is missing.
            '901' => [$this->instagramPost('1', $tag), $this->instagramPost('2', "{$tag} @platform"), $this->instagramPost('3', $tag)],
        ]);

        $this->read();
        $this->assertEqualsCanonicalizing(['1', '2'], SocialPost::query()->pluck('external_id')->all());

        // Without the platform's rule the organiser and the hashtag are enough.
        $this->settings(['platform_tag_required' => false]);
        $this->read();
        $this->assertSame(3, SocialPost::query()->count());
    }

    public function test_approve_first_waits_and_a_hidden_post_stays_hidden(): void
    {
        $tag = $this->club(['approve_first' => true]);
        $this->instagram(['900' => [$this->instagramPost('1', "@bookclub {$tag}")]]);
        $this->read();
        $placement = SocialPostPlacement::query()->sole();
        $this->assertSame(SocialPostPlacement::WAITING, $placement->status);

        $placement->update(['status' => SocialPostPlacement::HIDDEN]);
        $this->read();
        $this->assertSame(SocialPostPlacement::HIDDEN, $placement->fresh()->status);
        // Also when they take the hashtag out and put it back.
        foreach (['@bookclub', "@bookclub {$tag}"] as $caption) {
            $this->instagram(['900' => [$this->instagramPost('1', $caption)]]);
            $this->read();
        }
        $this->assertSame(SocialPostPlacement::HIDDEN, SocialPostPlacement::query()->sole()->status);
    }

    public function test_a_post_leaves_when_its_hashtag_is_taken_out_or_it_is_deleted(): void
    {
        $tag = $this->club();
        $second = $this->instagramPost('2', "@bookclub {$tag}");
        $this->instagram(['900' => [$this->instagramPost('1', "@bookclub {$tag}"), $second]]);
        $this->read();

        $this->instagram(['900' => [$this->instagramPost('1', '@bookclub changed my mind'), $second]]);
        $this->read();
        $this->assertSame('2', SocialPost::query()->sole()->external_id);

        // Deleted on Instagram: one odd answer deletes nothing, a day of them does.
        $this->instagram(['900' => []]);
        $this->read();
        $this->assertSame(1, SocialPost::query()->count());
        $this->travel(25)->hours();
        $this->assertSame(1, $this->read()['gone']);
        $this->assertSame(0, SocialPostPlacement::query()->count());
    }

    public function test_a_list_that_was_not_read_deletes_nothing(): void
    {
        $tag = $this->club();
        $this->instagram(['900' => [$this->instagramPost('1', "@bookclub {$tag}")]]);
        $this->read();
        $this->travel(3)->days();

        $this->instagram(['900' => 4]); // Too many calls: later again.
        $this->read();
        $this->assertSame(1, SocialPost::query()->count());
        $this->assertSame(SocialAccount::CONNECTED, SocialAccount::query()->sole()->status);

        $this->instagram(['900' => 190]); // The access is gone.
        $this->read();
        $this->assertSame(SocialAccount::BROKEN, SocialAccount::query()->sole()->status);
        $this->assertSame(1, SocialPost::query()->count());
        // It is no longer asked until someone connects again.
        $this->assertSame(0, $this->read()['accounts']);
    }

    public function test_each_reading_gives_a_fresh_picture_address(): void
    {
        $tag = $this->club();
        foreach (['old', 'new'] as $address) {
            $this->instagram(['900' => [$this->instagramPost('1', "@bookclub {$tag}", ['media_url' => "https://scontent.cdninstagram.com/{$address}.jpg"])]]);
            $this->read();
        }
        $this->assertSame('https://scontent.cdninstagram.com/new.jpg', SocialPost::query()->sole()->media_url);
    }

    public function test_every_page_is_read_and_no_token_is_in_an_address(): void
    {
        $tag = $this->club();
        $this->fakeInstagram(fn ($request) => str_contains($request->url(), 'after=second')
            ? Http::response(['data' => [$this->instagramPost('2', "@bookclub {$tag}")]])
            : Http::response(['data' => [$this->instagramPost('1', "@bookclub {$tag}")], 'paging' => ['cursors' => ['after' => 'second'], 'next' => 'https://graph.facebook.com/x?access_token=token-900']]));

        $this->assertSame(2, $this->read()['new']);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => ! $request->hasHeader('Authorization', 'Bearer token-900') || str_contains($request->url(), 'token-900') || str_contains($request->url(), 'app-secret'));
        $this->assertStringNotContainsString('token-900', (string) DB::table('social_accounts')->value('access_token'));
    }

    public function test_only_safe_addresses_are_kept(): void
    {
        $tag = $this->club();
        $this->instagram(['900' => [
            $this->instagramPost('1', "@bookclub {$tag}", ['permalink' => 'javascript:alert(1)']),
            $this->instagramPost('2', "@bookclub {$tag}", ['permalink' => 'https://instagram.com.evil.test/p/2']),
            $this->instagramPost('3', "@bookclub {$tag}", ['media_url' => 'javascript:alert(1)']),
        ]]);
        $this->read();
        $this->assertSame(['3', null], [SocialPost::query()->sole()->external_id, SocialPost::query()->sole()->media_url]);
    }

    public function test_an_ended_hashtag_is_free_and_gets_no_new_posts(): void
    {
        $tag = $this->club();
        $this->travel(40)->days();
        $this->instagram(['900' => [$this->instagramPost('1', "@bookclub {$tag}")]]);
        $this->read();
        $this->assertSame([SocialHashtag::ENDED, null], [SocialHashtag::query()->sole()->status, SocialHashtag::query()->sole()->tag_in_use]);
        $this->assertSame(0, SocialPost::query()->count());
    }

    public function test_the_command_reads_once_in_its_time_and_only_when_on(): void
    {
        $this->artisan('social-engagement:read')->expectsOutputToContain('off')->assertSuccessful();
        $this->settings();
        $this->account();
        $this->instagram(['900' => []]);
        $this->artisan('social-engagement:read')->assertSuccessful();
        $this->artisan('social-engagement:read')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travel(61)->minutes();
        $this->artisan('social-engagement:read')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_old_posts_are_deleted_after_the_days_set(): void
    {
        $tag = $this->club();
        $this->instagram(['900' => [$this->instagramPost('1', "@bookclub {$tag}", ['timestamp' => now()->subYears(2)->toIso8601String()])]]);
        $this->read();
        // Its hashtag still works.
        $this->artisan('social-engagement:prune')->assertSuccessful();
        $this->assertSame(1, SocialPost::query()->count());
        SocialHashtag::query()->update(['tag_in_use' => null, 'status' => SocialHashtag::ENDED]);
        $this->artisan('social-engagement:prune')->assertSuccessful();
        $this->assertSame(0, SocialPost::query()->count());
    }

    public function test_captions_in_other_scripts_and_names_as_typed(): void
    {
        $this->assertSame(['পুনর্মিলনী২০২৭', 'meet'], Caption::hashtags('#পুনর্মিলনী২০২৭ দারুণ #Meet, #meet'));
        $this->assertSame('riverside.alumni', Caption::handle('https://www.instagram.com/Riverside.Alumni/?hl=en'));
        $this->assertNull(Caption::handle('two words'));
    }
}
