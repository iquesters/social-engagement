<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Iquesters\Event\Models\Event;
use Iquesters\SocialEngagement\Instagram\InstagramFailed;
use Iquesters\SocialEngagement\Jobs\ReadMention;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Support\Caption;
use Iquesters\SocialEngagement\Support\Reader;
use Iquesters\SocialEngagement\Support\Webhook;
use Iquesters\SocialEngagement\Tests\TestCase;

class ReaderTest extends TestCase
{
    /** One organisation with a gallery and one event; the platform's account is connected. Gives the event's hashtag. */
    private function club(array $gallery = []): string
    {
        $this->settings();
        $this->account();
        $this->gallery($club = $this->makeOrganisation(), more: $gallery);
        $this->makeEvent($club);

        return '#'.SocialHashtag::query()->sole()->tag;
    }

    /** Someone opens the event's page. */
    private function visit(): ?array
    {
        return $this->getJson('/api/social-engagement/v1/public/events/'.Event::query()->sole()->uid.'/gallery')->assertOk()->json('response_schema.data');
    }

    public function test_meta_checks_the_address_with_the_token_we_show(): void
    {
        $ask = fn (string $token) => $this->get('/social-engagement/webhook?hub.mode=subscribe&hub.challenge=1158201444&hub.verify_token='.$token);
        $this->assertNull(Webhook::verifyToken());
        $ask('')->assertForbidden();
        $this->settings();
        $ask('wrong')->assertForbidden();
        $this->assertSame('1158201444', $ask((string) Webhook::verifyToken())->assertOk()->getContent());
        $this->assertStringNotContainsString('app-secret', (string) Webhook::verifyToken());
    }

    public function test_only_a_signed_message_about_a_post_that_names_us_is_taken(): void
    {
        $this->settings();
        $this->account();
        Queue::fake();
        $this->meta(['media_id' => '1'], signature: 'sha256=wrong')->assertForbidden();
        $this->meta(['media_id' => '1'], signature: '')->assertForbidden();
        $this->meta(['media_id' => '1', 'comment_id' => '5'])->assertOk(); // Only in a comment.
        $this->meta(['media_id' => '1'], field: 'comments')->assertOk();
        $this->meta(['media_id' => '1'], account: '999')->assertOk(); // Nobody connected it.
        $this->meta(['media_id' => '1){id}'])->assertOk();
        Queue::assertNothingPushed();
        $this->meta(['media_id' => '1'])->assertOk();
        Queue::assertPushed(ReadMention::class, 1);

        $this->settings(['enabled' => false]);
        $this->meta(['media_id' => '2'])->assertOk();
        Queue::assertPushed(ReadMention::class, 1);
    }

    public function test_nothing_asks_instagram_on_a_timer(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command)->filter(fn (string $command) => str_contains($command, 'social-engagement'));
        $this->assertCount(1, $commands);
        $this->assertStringContainsString('social-engagement:prune', (string) $commands->first());
    }

    public function test_a_post_needs_the_platform_the_organiser_and_the_hashtag(): void
    {
        $tag = $this->club();
        $this->posted(
            $this->instagramPost('1', "@platform Great day with @BookClub {$tag}!"),
            $this->instagramPost('2', "@platform No organiser {$tag}"),
            $this->instagramPost('3', '@platform With @bookclub but no hashtag'),
            $this->instagramPost('4', "@platform Another name @bookclub_pune {$tag}"),
            $this->instagramPost('5', "The API left the @ out: platform bookclub. {$tag}"),
            $this->instagramPost('6', "@platform A longer hashtag @bookclub {$tag}x"),
            $this->instagramPost('7', "Only @bookclub {$tag}"),
        );
        $this->assertEqualsCanonicalizing(['1', '5'], SocialPost::query()->pluck('external_id')->all());
        $this->assertSame(2, SocialPostPlacement::query()->where('status', 'shown')->where('created_by', 0)->count());
        // Told again: nothing twice.
        $this->meta(['media_id' => '1'])->assertOk();
        $this->assertSame([2, 2], [SocialPost::query()->count(), SocialPostPlacement::query()->count()]);

        // Without the platform's rule the organiser and the hashtag are enough.
        $this->settings(['platform_tag_required' => false]);
        $this->meta(['media_id' => '7'])->assertOk();
        $this->assertSame(3, SocialPost::query()->count());
    }

    public function test_an_organisers_own_account_is_told_too(): void
    {
        $this->settings(['platform_tag_required' => false]);
        $this->gallery($club = $this->makeOrganisation());
        $this->account($club, '901', 'bookclub');
        $this->makeEvent($club);
        $this->instagram([$this->instagramPost('1', '@bookclub #'.SocialHashtag::query()->sole()->tag)]);
        $this->meta(['media_id' => '1'], account: '901')->assertOk();
        $this->assertSame('1', SocialPost::query()->sole()->external_id);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer token-901'));
    }

    public function test_approve_first_waits_and_a_hidden_post_stays_hidden(): void
    {
        $tag = $this->club(['approve_first' => true]);
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        $placement = SocialPostPlacement::query()->sole();
        $this->assertSame(SocialPostPlacement::WAITING, $placement->status);

        $placement->update(['status' => SocialPostPlacement::HIDDEN]);
        // Also when they take the hashtag out and put it back.
        foreach (['@platform @bookclub', "@platform @bookclub {$tag}"] as $caption) {
            $this->posted($this->instagramPost('1', $caption));
        }
        $this->assertSame(SocialPostPlacement::HIDDEN, SocialPostPlacement::query()->sole()->status);
    }

    public function test_a_visit_after_a_while_reads_the_posts_again_in_one_call(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"), $this->instagramPost('2', "@platform @bookclub {$tag}"), $this->instagramPost('3', "@platform @bookclub {$tag}"));

        // 1 has a new picture address; 2 took the hashtag out; 3 was deleted.
        $this->instagram([$this->instagramPost('1', "@platform @bookclub {$tag}", ['media_url' => 'https://scontent.cdninstagram.com/new.jpg']), $this->instagramPost('2', '@platform @bookclub changed my mind')]);
        $this->assertSame(3, $this->visit()['total']);
        Http::assertNothingSent();

        $this->travel(7)->hours();
        $data = $this->visit();
        Http::assertSentCount(1);
        // One odd answer deletes nothing: 3 goes after a day.
        $this->assertEqualsCanonicalizing(['1', '3'], SocialPost::query()->pluck('external_id')->all());
        $this->assertContains('https://scontent.cdninstagram.com/new.jpg', array_column($data['posts'], 'media_url'));
        $this->visit();
        Http::assertSentCount(1);

        $this->travel(18)->hours();
        $this->assertSame(1, $this->visit()['total']);
        $this->assertSame('1', SocialPost::query()->sole()->external_id);
    }

    public function test_when_instagram_does_not_answer_nothing_is_deleted_and_it_is_tried_again(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        $this->travel(3)->days();

        $this->instagram(4); // Too many calls: later again.
        $this->assertSame(1, $this->visit()['total']);
        $this->visit();
        Http::assertSentCount(1);
        $this->assertSame(SocialAccount::CONNECTED, SocialAccount::query()->sole()->status);
        try {
            app(Reader::class)->mention('900', '2');
            $this->fail('The job must try again.');
        } catch (InstagramFailed) {
        }

        $this->travel(11)->minutes();
        $this->instagram(190); // The access is gone.
        $this->assertSame(1, $this->visit()['total']);
        $this->assertSame(SocialAccount::BROKEN, SocialAccount::query()->sole()->status);
        // It is no longer asked until someone connects again.
        $this->travel(11)->minutes();
        $this->visit();
        Http::assertSentCount(1);
    }

    public function test_a_post_that_is_not_found_yet_is_tried_later(): void
    {
        $this->club();
        $this->instagram([]);
        $job = (new ReadMention('900', '1'))->withFakeQueueInteractions();
        $job->handle(app(Reader::class));
        $job->assertReleased(60);
    }

    public function test_no_token_is_in_an_address(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => ! $request->hasHeader('Authorization', 'Bearer token-900') || str_contains($request->url(), 'token-900') || str_contains($request->url(), 'app-secret'));
        $this->assertStringNotContainsString('token-900', (string) DB::table('social_accounts')->value('access_token'));
    }

    public function test_only_safe_addresses_are_kept(): void
    {
        $tag = $this->club();
        $this->posted(
            $this->instagramPost('1', "@platform @bookclub {$tag}", ['permalink' => 'javascript:alert(1)']),
            $this->instagramPost('2', "@platform @bookclub {$tag}", ['permalink' => 'https://instagram.com.evil.test/p/2']),
            $this->instagramPost('3', "@platform @bookclub {$tag}", ['media_url' => 'javascript:alert(1)']),
        );
        $this->assertSame(['3', null], [SocialPost::query()->sole()->external_id, SocialPost::query()->sole()->media_url]);
    }

    public function test_an_ended_hashtag_is_free_and_gets_no_new_posts(): void
    {
        $tag = $this->club();
        $this->travel(40)->days();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        $this->assertSame(0, SocialPost::query()->count());
        $this->artisan('social-engagement:prune')->assertSuccessful();
        $this->assertSame([SocialHashtag::ENDED, null], [SocialHashtag::query()->sole()->status, SocialHashtag::query()->sole()->tag_in_use]);
    }

    public function test_old_posts_are_deleted_after_the_days_set(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->subYears(2)->toIso8601String()]));
        // Its hashtag still works.
        $this->artisan('social-engagement:prune')->assertSuccessful();
        $this->assertSame(1, SocialPost::query()->count());
        $this->travel(40)->days();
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
