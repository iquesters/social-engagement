<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Iquesters\Event\Models\Event;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationProfile;
use Iquesters\SocialEngagement\Database\Seeders\SocialEngagementSeeder;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;
use Iquesters\SocialEngagement\Support\Moderation;
use Iquesters\SocialEngagement\Tests\TestCase;

class PublicGalleryTest extends TestCase
{
    private Organisation $club;

    private Event $event;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SocialEngagementSeeder::class);
        $this->settings();
        $this->account();
        $this->gallery($this->club = $this->makeOrganisation());
        $this->event = $this->makeEvent($this->club);
        $this->tag = SocialHashtag::query()->sole()->tag;
        $this->posted($this->instagramPost('1', "@platform @bookclub #{$this->tag}"), $this->instagramPost('2', "@platform @bookclub #{$this->tag}"));
    }

    private function shown(?Event $event = null): ?array
    {
        return $this->getJson('/api/social-engagement/v1/public/events/'.($event ?? $this->event)->uid.'/gallery')->assertOk()->json('response_schema.data');
    }

    public function test_visitors_see_the_posts_and_how_to_join(): void
    {
        $data = $this->shown();
        $this->assertSame(2, $data['total']);
        $this->assertSame('https://www.instagram.com/p/2/', $data['posts'][0]['url']);
        $this->assertSame(['@platform', '@bookclub', '#'.$this->tag], [$data['how_to']['platform'], $data['how_to']['organiser'], $data['how_to']['hashtag']]);
        $this->assertSame("Post on Instagram with @platform @bookclub #{$this->tag} and your photo shows here.", $data['how_to']['text']);
        $this->assertSame([5, 2, 'image', 'instagram'], [$data['posts'][0]['likes'], $data['posts'][0]['comments'], $data['posts'][0]['type'], $data['posts'][0]['source']]);
        $this->assertSame(max(array_column($data['posts'], 'fetched_at')), $data['fetched_at']);
        $this->assertCount(5, $data['report_reasons']);
        $this->assertStringNotContainsString('token', (string) json_encode($data));
    }

    public function test_a_cancelled_event_keeps_its_posts_and_asks_for_no_new_ones(): void
    {
        $this->event->update(['status' => Event::STATUS_CANCELLED]);
        $this->assertSame([2, null], [$this->shown()['total'], $this->shown()['how_to']]);
    }

    public function test_a_video_shows_its_cover_and_several_pictures_the_first(): void
    {
        $text = "@platform @bookclub #{$this->tag}";
        $picture = fn (string $name) => "https://scontent.cdninstagram.com/{$name}.jpg";
        $this->posted(
            $this->instagramPost('3', $text, ['media_type' => 'VIDEO', 'media_url' => 'https://scontent.cdninstagram.com/3.mp4', 'thumbnail_url' => $picture('cover')]),
            // With licensed music Instagram gives no video; hidden likes are left out.
            array_diff_key($this->instagramPost('4', $text, ['media_type' => 'VIDEO', 'thumbnail_url' => $picture('music')]), ['media_url' => 1, 'like_count' => 1]),
            $this->instagramPost('5', $text, ['media_type' => 'CAROUSEL_ALBUM', 'children' => ['data' => [['media_type' => 'IMAGE', 'media_url' => $picture('first')], ['media_type' => 'IMAGE', 'media_url' => $picture('second')]]]]),
            $this->instagramPost('6', $text, ['media_type' => 'CAROUSEL_ALBUM', 'children' => ['data' => [['media_type' => 'VIDEO', 'media_url' => 'https://scontent.cdninstagram.com/6.mp4', 'thumbnail_url' => $picture('child')]]]]),
        );
        $posts = array_column($this->shown()['posts'], null, 'url');
        $this->assertSame(['video', $picture('cover')], [$posts['https://www.instagram.com/p/3/']['type'], $posts['https://www.instagram.com/p/3/']['media_url']]);
        $this->assertSame([$picture('music'), null], [$posts['https://www.instagram.com/p/4/']['media_url'], $posts['https://www.instagram.com/p/4/']['likes']]);
        $this->assertSame(['album', $picture('first')], [$posts['https://www.instagram.com/p/5/']['type'], $posts['https://www.instagram.com/p/5/']['media_url']]);
        $this->assertSame($picture('child'), $posts['https://www.instagram.com/p/6/']['media_url']);
    }

    public function test_twelve_posts_come_at_a_time(): void
    {
        $this->posted(...array_map(fn (int $id) => $this->instagramPost((string) $id, "@platform @bookclub #{$this->tag}"), range(3, 14)));
        $data = $this->shown();
        $this->assertSame([14, 12, 2], [$data['total'], count($data['posts']), $data['last_page']]);
        $this->getJson('/api/social-engagement/v1/public/events/'.$this->event->uid.'/gallery?page=2')->assertOk()->assertJsonCount(2, 'response_schema.data.posts');
    }

    public function test_the_posts_of_both_hashtags_show_once(): void
    {
        $this->secondHashtag(SocialHashtag::query()->sole(), 'clubparty');
        $this->posted($this->instagramPost('1', "@platform @bookclub #{$this->tag} #clubparty"), $this->instagramPost('2', "@platform @bookclub #{$this->tag}"), $this->instagramPost('3', '@platform @bookclub #clubparty'));
        $this->assertSame([3, '#clubparty'], [$this->shown()['total'], $this->shown()['how_to']['hashtag']]);
    }

    public function test_nothing_shows_when_it_is_off_or_the_event_is_not_theirs_to_see(): void
    {
        $members = $this->makeEvent($this->club, ['title' => 'Members night', 'visibility' => Event::VISIBILITY_MEMBERS]);
        $this->assertNull($this->shown($members));
        $this->actingAs($this->memberOf($this->club));
        $this->assertSame(0, $this->shown($members)['total']);

        $this->settings(['enabled' => false]);
        $this->assertNull($this->shown());
    }

    public function test_an_organisation_shows_the_posts_of_its_public_events(): void
    {
        $url = "/api/social-engagement/v1/public/organisations/{$this->club->uid}/gallery";
        $this->getJson($url)->assertOk()->assertJsonPath('response_schema.data', null); // It has no public page.
        $this->club->setMetaValue(OrganisationProfile::PUBLIC_PAGE, '1');
        $this->getJson($url)->assertOk()->assertJsonPath('response_schema.data.total', 2);
        $this->event->update(['visibility' => Event::VISIBILITY_MEMBERS]);
        $this->getJson($url)->assertOk()->assertJsonPath('response_schema.data', null);
    }

    public function test_a_report_hides_a_post_until_an_admin_has_looked(): void
    {
        $report = '/api/social-engagement/v1/public/posts/'.$this->shown()['posts'][0]['uid'].'/report';
        // Only someone signed in.
        $this->postJson($report, ['reason' => 'other'])->assertUnauthorized();
        $this->assertSame(0, SocialPostReport::query()->count());
        $member = $this->makeUser();
        $this->actingAs($member);
        $this->postJson($report, ['reason' => 'because'])->assertStatus(422);
        $this->postJson($report, ['reason' => 'in_photo', 'note' => 'Please remove'])->assertOk();
        $this->assertSame(1, $this->shown()['total']);
        $placement = SocialPostPlacement::query()->where('status', SocialPostPlacement::REPORTED)->sole();
        $this->assertSame([$member->id, $member->id], [(int) SocialPostReport::query()->sole()->user_id, (int) SocialPostReport::query()->sole()->created_by]);
        // Read again: still hidden.
        $this->meta(['media_id' => $placement->post->external_id])->assertOk();
        $this->assertSame(1, $this->shown()['total']);

        // Kept by an admin: the next report tells them, and doesn't hide it by itself.
        Moderation::show($placement);
        $this->postJson($report, ['reason' => 'other'])->assertOk();
        $this->assertSame(2, $this->shown()['total']);
        $this->assertSame(['kept', 'open'], SocialPostReport::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_post_hidden_after_a_report_and_shown_again_is_not_hidden_by_the_next_report(): void
    {
        $uids = array_column($this->shown()['posts'], 'uid');
        $this->actingAs($this->makeUser());
        $report = fn (string $uid) => $this->postJson("/api/social-engagement/v1/public/posts/{$uid}/report", ['reason' => 'other'])->assertOk();
        $report($uids[0]);
        $placement = SocialPostPlacement::query()->where('status', SocialPostPlacement::REPORTED)->sole();
        Moderation::hide($placement);
        $this->assertSame(1, $this->shown()['total']);
        Moderation::show($placement);
        $report($uids[0]);
        $this->assertSame(2, $this->shown()['total']);
        $this->assertSame(['removed', 'open'], SocialPostReport::query()->orderBy('id')->pluck('status')->all());

        // Never reported before: hidden and shown again, its first report hides it.
        $other = SocialPostPlacement::query()->whereKeyNot($placement->id)->sole();
        Moderation::hide($other);
        Moderation::show($other);
        $report($uids[1]);
        $this->assertSame(1, $this->shown()['total']);
    }

    public function test_a_post_one_organisation_kept_is_still_hidden_by_a_report_for_another_and_after_a_change(): void
    {
        $other = $this->makeOrganisation('Other Club');
        $this->gallery($other, 'otherclub');
        $theirs = $this->makeEvent($other, ['title' => 'Their Party']);
        $tag = SocialHashtag::query()->where('subject_uid', $theirs->uid)->sole()->tag;
        $text = "@platform @bookclub @otherclub #{$this->tag} #{$tag}";
        $this->posted($this->instagramPost('9', $text));
        $places = SocialPostPlacement::query()->whereHas('post', fn ($q) => $q->where('external_id', '9'))->orderBy('id')->get();
        $status = fn (): array => $places->map(fn (SocialPostPlacement $place) => $place->fresh()->status)->all();
        $report = fn () => Moderation::report($places[0]->post, 'other', null, $this->makeUser()->id);

        $report();
        Moderation::show($places[0]);
        $places[1]->fresh()->update(['status' => SocialPostPlacement::SHOWN]);
        $report();
        $this->assertSame([SocialPostPlacement::SHOWN, SocialPostPlacement::REPORTED], $status());
        // More likes change nothing; another text has to be looked at again.
        $this->posted($this->instagramPost('9', $text, ['like_count' => 80]));
        $report();
        $this->assertSame(SocialPostPlacement::SHOWN, $status()[0]);
        $this->posted($this->instagramPost('9', $text.' and more'));
        $report();
        $this->assertSame(SocialPostPlacement::REPORTED, $status()[0]);
    }

    public function test_reports_are_limited(): void
    {
        $this->actingAs($this->makeUser());
        $url = '/api/social-engagement/v1/public/posts/'.$this->event->uid.'/report';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, ['reason' => 'other'])->assertOk();
        }
        $this->postJson($url, ['reason' => 'other'])->assertStatus(429);
    }
}
