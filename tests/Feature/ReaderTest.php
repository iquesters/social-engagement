<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Iquesters\Event\Models\Event;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\SocialEngagement\Instagram\InstagramFailed;
use Iquesters\SocialEngagement\Jobs\ReadMentionJob;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Support\Caption;
use Iquesters\SocialEngagement\Support\Moderation;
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
        Log::spy();
        $this->meta(['media_id' => '1'], signature: 'sha256=wrong')->assertForbidden();
        $this->meta(['media_id' => '1'], signature: '')->assertForbidden();
        // A wrong app secret in the settings looks the same: the log says why no posts come.
        Log::shouldHaveReceived('warning')->withArgs(fn (string $line) => str_contains($line, 'wrong signature was refused'))->twice();
        $this->meta(['media_id' => '1', 'comment_id' => '5'])->assertOk(); // Only in a comment.
        $this->meta(['media_id' => '1'], field: 'comments')->assertOk();
        $this->meta(['media_id' => '1'], account: '999')->assertOk(); // Nobody connected it.
        $this->meta(['media_id' => '1){id}'])->assertOk();
        Queue::assertNothingPushed();
        $this->meta(['media_id' => '1'])->assertOk();
        Queue::assertPushed(ReadMentionJob::class, 1);

        $this->settings(['enabled' => false]);
        $this->meta(['media_id' => '2'])->assertOk();
        Queue::assertPushed(ReadMentionJob::class, 1);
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
    }

    public function test_without_the_organisers_name_the_platform_and_the_hashtag_are_enough(): void
    {
        $tag = $this->club(['handle' => null]);
        $this->posted(
            $this->instagramPost('1', "@platform Great day {$tag}!"),
            $this->instagramPost('2', "Only the hashtag {$tag}"),
            $this->instagramPost('3', '@platform but no hashtag'),
        );
        $this->assertSame(['1'], SocialPost::query()->pluck('external_id')->all());
        $this->assertSame("Post on Instagram with @platform {$tag} and your photo shows here.", $this->visit()['how_to']['text']);
        $this->assertNull($this->visit()['how_to']['organiser']);

        // They give it later: from now on it is needed; what was saved stays.
        SocialGallery::query()->sole()->update(['handle' => 'bookclub']);
        $this->posted($this->instagramPost('4', "@platform {$tag}"), $this->instagramPost('5', "@platform @bookclub {$tag}"));
        $this->assertEqualsCanonicalizing(['1', '5'], SocialPost::query()->pluck('external_id')->all());
    }

    public function test_a_gallery_starts_off_and_off_again_keeps_its_posts_but_shows_and_takes_none(): void
    {
        $tag = $this->club();
        $this->assertFalse(SocialGallery::create(['organisation_id' => $this->makeOrganisation('New Club')->id])->fresh()->active);
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        $this->assertSame(1, $this->visit()['total']);

        $gallery = SocialGallery::query()->where('handle', 'bookclub')->sole();
        $gallery->update(['active' => false]);
        $this->posted($this->instagramPost('2', "@platform @bookclub {$tag}"));
        $this->assertNull($this->visit());
        $this->assertSame(['1'], SocialPost::query()->pluck('external_id')->all());

        $gallery->update(['active' => true]);
        $this->assertSame(1, $this->visit()['total']);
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
        $new = ['timestamp' => now()->toIso8601String()];
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}", $new), $this->instagramPost('2', "@platform @bookclub {$tag}", $new), $this->instagramPost('3', "@platform @bookclub {$tag}", $new));

        // 1 has a new picture address; 2 took the hashtag out; 3 was deleted.
        $this->instagram([$this->instagramPost('1', "@platform @bookclub {$tag}", $new + ['media_url' => 'https://scontent.cdninstagram.com/new.jpg']), $this->instagramPost('2', '@platform @bookclub changed my mind', $new)]);
        $this->travel(5)->hours();
        $this->assertSame(3, $this->visit()['total']);
        Http::assertNothingSent();

        $this->travel(2)->hours();
        $data = $this->visit();
        Http::assertSentCount(1);
        $this->assertSame(['https://scontent.cdninstagram.com/new.jpg'], array_column($data['posts'], 'media_url'));
        // Both records stay; 3 is not asked about again for a day.
        $this->assertEqualsCanonicalizing(['1', '3'], SocialPost::query()->pluck('external_id')->all());
        $three = fn (): SocialPost => SocialPost::query()->where('external_id', '3')->sole();
        $this->assertSame([false, true, true], [$three()->missing_since === null, $three()->gone_at === null, $three()->caption !== null]);
        $this->travel(1)->hours();
        $this->assertSame(1, $this->visit()['total']);
        Http::assertSentCount(1);

        // Still not found a day later: kept without its text and picture, and never asked about again by a visit.
        $this->travel(24)->hours();
        $this->assertSame(1, $this->visit()['total']);
        $this->assertNotNull($three()->gone_at);
        $this->assertSame([null, null], [$three()->caption, $three()->media_url]);
        $this->travel(30)->days();
        $this->assertSame(1, $this->visit()['total']);
        $asked = urldecode(urldecode(Http::recorded()->last()[0]->body()));
        $this->assertStringContainsString('media_id(1)', $asked);
        $this->assertStringNotContainsString('media_id(3)', $asked);
        $this->assertSame(2, SocialPost::query()->count());
    }

    public function test_a_super_admin_sets_after_how_long_a_post_is_asked_about_again(): void
    {
        $tag = $this->club();
        $post = $this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->toIso8601String()]);
        $this->posted($post);
        $this->instagram([$post]);
        $this->settings(['check_first_day_hours' => 2, 'check_later_days' => 1]);
        $this->travel(119)->minutes();
        $this->visit();
        Http::assertNothingSent();
        $this->travel(2)->minutes();
        $this->visit();
        Http::assertSentCount(1);

        $this->travel(23)->hours(); // The first day is over.
        $this->visit();
        Http::assertSentCount(1);
        $this->travel(2)->hours();
        $this->visit();
        Http::assertSentCount(2);
    }

    public function test_a_super_admin_sets_after_how_long_a_missing_post_is_emptied(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->toIso8601String()]));
        $this->settings(['check_missing_hours' => 2]);
        $this->instagram([]);
        $this->travel(7)->hours();
        $this->visit();
        $post = SocialPost::query()->sole();
        $this->assertNotNull($post->missing_since);
        $this->travel(119)->minutes();
        $this->visit();
        $this->assertNotNull($post->fresh()->caption);
        $this->travel(2)->minutes();
        $this->visit();
        $this->assertSame([null, null], [$post->fresh()->caption, $post->fresh()->media_url]);
        $this->assertNotNull($post->fresh()->gone_at);
    }

    public function test_a_hidden_post_that_is_found_again_shows_again(): void
    {
        $tag = $this->club();
        $this->posted($post = $this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->toIso8601String()]));
        $this->instagram([]);
        $this->travel(7)->hours();
        $this->assertSame(0, $this->visit()['total']);
        $this->instagram([$post]);
        $this->travel(25)->hours();
        $this->assertSame(1, $this->visit()['total']);
    }

    public function test_after_the_first_day_a_post_is_asked_about_once_in_three_days(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->subDays(2)->toIso8601String()]));
        $this->instagram([$this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->subDays(2)->toIso8601String()])]);
        $this->travel(71)->hours();
        $this->visit();
        Http::assertNothingSent();
        $this->travel(2)->hours();
        $this->visit();
        $this->visit();
        Http::assertSentCount(1);
    }

    public function test_a_post_from_under_an_earlier_platform_name_stays(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        // Renamed on Instagram, and in the settings: nobody connects it again.
        $this->settings(['platform_handle' => '@newname']);
        $this->instagram([]);
        $this->travel(4)->days();
        $this->assertSame(1, $this->visit()['total']);
        Http::assertNothingSent();

        // One under the new name is asked about, and leaves when it is deleted.
        $this->posted($this->instagramPost('2', "@newname @bookclub {$tag}"));
        $this->assertSame(2, $this->visit()['total']);
        $this->instagram([]);
        $this->travel(4)->days();
        $this->assertSame(1, $this->visit()['total']);
        $this->assertNotNull(SocialPost::query()->where('external_id', '2')->sole()->missing_since);
    }

    public function test_when_instagram_does_not_answer_nothing_is_deleted_and_it_is_tried_again(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"));
        $this->travel(4)->days();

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
        $job = (new ReadMentionJob('900', '1'))->withFakeQueueInteractions();
        $job->handle(app(Reader::class));
        $job->assertReleased(60);
    }

    public function test_a_post_without_an_answer_is_tried_again(): void
    {
        $this->club();
        foreach ([['code' => 400, 'body' => json_encode(['error' => ['message' => 'Too many calls', 'code' => 4]])], null] as $item) {
            $this->fakeInstagram(fn () => Http::response([$item]));
            try {
                app(Reader::class)->mention('900', '1');
                $this->fail('The job must try again.');
            } catch (InstagramFailed) {
            }
            $account = SocialAccount::query()->sole();
            $this->assertSame(SocialAccount::CONNECTED, $account->status);
            $this->assertNotNull($account->last_error);
        }
    }

    public function test_only_deleted_posts_are_asked_about_and_the_connection_stays(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"), $this->instagramPost('2', "@platform @bookclub {$tag}"));
        $answers = ['1' => ['message' => '(#10) This is not a valid organic media.', 'code' => 10], '2' => ['message' => '(#100) Param media_id is not a valid instagram media ID', 'code' => 100]];
        $this->fakeInstagram(fn ($request) => Http::response(array_map(function (array $call) use ($answers) {
            preg_match('/media_id\((\d+)\)/', urldecode($call['relative_url']), $id);

            return ['code' => 400, 'body' => json_encode(['error' => $answers[$id[1]]])];
        }, json_decode($request->data()['batch'], true))));
        $this->travel(4)->days();
        $this->assertSame([0, 2], [$this->visit()['total'], SocialPost::query()->whereNotNull('missing_since')->count()]);
        $account = SocialAccount::query()->sole();
        $this->assertSame([SocialAccount::CONNECTED, null], [$account->status, $account->last_error]);
    }

    public function test_a_permission_that_is_gone_stops_the_connection_only_when_no_post_gets_an_answer(): void
    {
        $tag = $this->club();
        $post = $this->instagramPost('1', "@platform @bookclub {$tag}");
        $this->posted($post, $this->instagramPost('2', "@platform @bookclub {$tag}"));
        $refused = ['code' => 403, 'body' => json_encode(['error' => ['message' => '(#10) Application does not have permission for this action', 'code' => 10]])];
        $status = fn (): string => SocialAccount::query()->sole()->status;

        // One post only: the connection works.
        $this->fakeInstagram(fn ($request) => Http::response(array_map(fn (array $call) => str_contains(urldecode($call['relative_url']), 'media_id(1)')
            ? ['code' => 200, 'body' => json_encode(['mentioned_media' => $post])] : $refused, json_decode($request->data()['batch'], true))));
        $this->travel(4)->days();
        $this->assertSame([2, SocialAccount::CONNECTED], [$this->visit()['total'], $status()]);

        $this->fakeInstagram(fn ($request) => Http::response(array_map(fn () => $refused, json_decode($request->data()['batch'], true))));
        $this->travel(4)->days();
        $this->assertSame([2, SocialAccount::BROKEN], [$this->visit()['total'], $status()]);
        $this->assertSame(0, SocialPost::query()->whereNotNull('missing_since')->count());
    }

    public function test_when_the_account_itself_can_not_be_read_no_post_is_hidden_or_deleted(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}"), $this->instagramPost('2', "@platform @bookclub {$tag}"));
        // What Instagram really says then: the same code as for a post that is gone.
        $this->fakeInstagram(fn ($request) => Http::response(array_map(fn () => ['code' => 400, 'body' => json_encode(['error' => [
            'message' => "Unsupported get request. Object with ID '900' does not exist, cannot be loaded due to missing permissions, or does not support this operation.",
            'type' => 'GraphMethodException', 'code' => 100, 'error_subcode' => 33,
        ]])], json_decode($request->data()['batch'], true))));
        foreach (range(1, 3) as $visit) {
            $this->travel(4)->days();
            $this->assertSame(2, $this->visit()['total'], "Visit {$visit}");
        }
        $this->assertSame(0, SocialPost::query()->whereNotNull('missing_since')->count());
        $this->assertStringContainsString('does not exist', (string) SocialAccount::query()->sole()->last_error);
    }

    public function test_an_approved_post_waits_again_when_its_text_changes(): void
    {
        $tag = $this->club(['approve_first' => true]);
        $this->posted($this->instagramPost('1', $text = "@platform @bookclub {$tag}"));
        $status = fn (): string => SocialPostPlacement::query()->sole()->status;
        Moderation::show(SocialPostPlacement::query()->sole());
        // More likes: still the text they approved.
        $this->posted($this->instagramPost('1', $text, ['like_count' => 90]));
        $this->assertSame(SocialPostPlacement::SHOWN, $status());
        $this->posted($this->instagramPost('1', $text.' and something else'));
        $this->assertSame(SocialPostPlacement::WAITING, $status());

        // Also when it is changed while the gallery is off: it must not show once that is on again.
        Moderation::show(SocialPostPlacement::query()->sole());
        SocialGallery::query()->update(['active' => false]);
        $this->instagram([$this->instagramPost('1', $text.' and while it was off')]);
        app(Reader::class)->fetch(SocialPost::query()->get());
        $this->assertSame(SocialPostPlacement::WAITING, $status());
        SocialGallery::query()->update(['active' => true]);

        // Without approving first it stays.
        SocialGallery::query()->update(['approve_first' => false]);
        Moderation::show(SocialPostPlacement::query()->sole());
        $this->posted($this->instagramPost('1', $text.' and more'));
        $this->assertSame(SocialPostPlacement::SHOWN, $status());
    }

    public function test_a_mention_waits_until_someone_connects_again(): void
    {
        $tag = $this->club();
        // This one finds out that the access is gone.
        $this->instagram(190);
        $job = (new ReadMentionJob('900', '1'))->withFakeQueueInteractions();
        $job->job->attempts = 9;
        $job->handle(app(Reader::class));
        $job->assertReleased(7200);
        $this->assertSame(SocialAccount::BROKEN, SocialAccount::query()->sole()->status);
        // Told while it is broken: kept too.
        Queue::fake();
        $this->meta(['media_id' => '2'])->assertOk();
        Queue::assertPushed(ReadMentionJob::class, 1);

        SocialAccount::query()->sole()->update(['status' => SocialAccount::CONNECTED]);
        $this->instagram([$this->instagramPost('1', "@platform @bookclub {$tag}")]);
        $this->assertTrue(app(Reader::class)->mention('900', '1'));
        $this->assertSame(1, SocialPost::query()->count());
        // Connected, and Instagram never finds it: it ends.
        $job = (new ReadMentionJob('900', '3'))->withFakeQueueInteractions();
        $job->job->attempts = 9;
        $job->handle(app(Reader::class));
        $job->assertNotReleased();
    }

    public function test_the_system_reads_posts_not_the_person_who_has_the_page_open(): void
    {
        $tag = $this->club();
        $post = $this->instagramPost('1', "@platform @bookclub {$tag}");
        $this->posted($post);
        $this->travel(4)->days();
        $this->actingAs($this->makeUser());
        $this->instagram([['like_count' => 50] + $post]);
        $this->visit();
        $this->assertSame([50, 0, 0], [SocialPost::query()->sole()->like_count, SocialPost::query()->sole()->updated_by, SocialAccount::query()->sole()->updated_by]);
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

    public function test_an_earlier_events_posts_stay_there_when_a_later_event_gets_its_hashtag(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        $tag = $this->club();
        $first = SocialHashtag::query()->sole();
        $this->posted($old = $this->instagramPost('1', "@platform @bookclub {$tag}"));
        SocialPostPlacement::query()->sole()->update(['status' => SocialPostPlacement::HIDDEN]);
        $this->travel(40)->days();
        $this->artisan('social-engagement:prune')->assertSuccessful();
        // The same title and year: the hashtag is free again.
        $later = $this->makeEvent(Organisation::query()->findOrFail($first->organisation_id));
        $new = SocialHashtag::query()->where('subject_uid', $later->uid)->sole();
        $this->assertSame($first->tag, $new->tag);

        $this->instagram([$old, $this->instagramPost('2', "@platform @bookclub {$tag}")]);
        app(Reader::class)->fetch(SocialPost::query()->get());
        $this->assertSame([$first->id], SocialPostPlacement::query()->pluck('hashtag_id')->all());
        // A new post with it is the later event's, also when it is read again.
        $this->meta(['media_id' => '2'])->assertOk();
        app(Reader::class)->fetch(SocialPost::query()->get());
        $this->assertSame([$first->id, $new->id], SocialPostPlacement::query()->orderBy('id')->pluck('hashtag_id')->all());
    }

    public function test_old_posts_are_deleted_after_the_days_set(): void
    {
        $tag = $this->club();
        $this->posted($this->instagramPost('1', "@platform @bookclub {$tag}", ['timestamp' => now()->subYears(2)->toIso8601String()]));
        // Its hashtag still works.
        $this->artisan('social-engagement:prune')->assertSuccessful();
        $this->assertSame(1, SocialPost::query()->count());
        // Also while the galleries are off.
        $this->settings(['enabled' => false]);
        $this->travel(40)->days();
        $this->artisan('social-engagement:prune', ['--dry-run' => true])->expectsOutputToContain('Would delete 1 post(s)')->assertSuccessful();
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
