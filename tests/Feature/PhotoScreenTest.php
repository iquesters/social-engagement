<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Iquesters\Event\Models\Event;
use Iquesters\Event\Support\EventMenus;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\SocialEngagement\Database\Seeders\SocialEngagementSeeder;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Support\Moderation;
use Iquesters\SocialEngagement\Support\PublicGallery;
use Iquesters\SocialEngagement\Tests\TestCase;

/** The photo screen for the hall: /screen/{key}/photos. */
class PhotoScreenTest extends TestCase
{
    private const KEY = 'aB3dE6gH9jK2mN5pQ8sT1vW4xY7zA0cD';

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
        $this->event->forceFill(['feature_screens' => true, 'screen_key' => self::KEY, 'screen_theme' => 'light'])->save();
        $this->tag = SocialHashtag::query()->sole()->tag;
    }

    private function tagged(string $id, array $more = []): array
    {
        return $this->instagramPost($id, "@platform @bookclub #{$this->tag}", $more);
    }

    private function data(): array
    {
        return $this->getJson('/screen/'.self::KEY.'/photos/data')->assertOk()->json('response_schema.data');
    }

    public function test_the_screen_shows_the_events_photos_with_name_likes_and_comments(): void
    {
        $this->posted($this->tagged('1'), $this->tagged('2', ['media_type' => 'VIDEO', 'thumbnail_url' => 'https://scontent.cdninstagram.com/cover.jpg']));
        $this->get('/screen/'.self::KEY.'/photos')->assertOk()->assertSee('data-theme="light"', false)->assertSee('Annual Reunion')->assertSee('Book Club');

        $data = $this->data();
        $this->assertSame(['light', "Post on Instagram with @platform @bookclub #{$this->tag} and your photo shows here."], [$data['theme'], $data['how_to']]);
        $post = SocialPost::query()->where('external_id', '2')->sole();
        $this->assertSame(['uid' => $post->uid, 'media_url' => 'https://scontent.cdninstagram.com/cover.jpg', 'type' => 'video', 'username' => $post->username, 'likes' => 5, 'comments' => 2], $data['photos'][0]);
        $this->assertCount(2, $data['photos']);

        // Hidden by the organiser: gone with the next ask.
        Moderation::hide($post->placements()->sole());
        $this->assertCount(1, $this->data()['photos']);
    }

    public function test_only_the_newest_photos_go_round(): void
    {
        $this->posted($this->tagged('1'));
        $first = SocialPost::query()->sole();
        $placement = $first->placements()->sole();
        for ($i = 2; $i <= PublicGallery::ON_SCREEN + 3; $i++) {
            $post = $first->replicate(['uid'])->forceFill(['external_id' => (string) $i, 'posted_at' => now()->addMinutes($i), 'media_url' => $i === 5 ? null : "https://scontent.cdninstagram.com/{$i}.jpg"]);
            $post->save();
            $placement->replicate(['uid'])->forceFill(['post_id' => $post->id])->save();
        }
        $photos = $this->data()['photos'];
        $this->assertCount(PublicGallery::ON_SCREEN, $photos);
        $this->assertSame('https://scontent.cdninstagram.com/'.(PublicGallery::ON_SCREEN + 3).'.jpg', $photos[0]['media_url']);
        // One without a picture is left out.
        $this->assertNotContains(null, array_column($photos, 'media_url'));
        $this->assertSame('https://scontent.cdninstagram.com/3.jpg', end($photos)['media_url']);
    }

    public function test_it_is_there_for_a_members_only_event_and_a_cancelled_one_asks_for_no_photos(): void
    {
        $this->posted($this->tagged('1'));
        $this->event->update(['visibility' => Event::VISIBILITY_MEMBERS]);
        $this->assertCount(1, $this->data()['photos']);

        $this->event->update(['status' => Event::STATUS_CANCELLED]);
        $this->assertSame([1, null], [count($this->data()['photos']), $this->data()['how_to']]);
    }

    public function test_there_is_no_photo_screen_without_a_gallery_or_the_events_screen(): void
    {
        $missing = function () {
            $this->get('/screen/'.self::KEY.'/photos')->assertNotFound();
            $this->getJson('/screen/'.self::KEY.'/photos/data')->assertNotFound();
        };
        $this->data();
        $this->get('/screen/'.strrev(self::KEY).'/photos')->assertNotFound();

        $this->event->forceFill(['feature_screens' => false])->save();
        $missing();
        $this->event->forceFill(['feature_screens' => true, 'status' => Event::STATUS_DRAFT])->save();
        $missing();
        $this->event->forceFill(['status' => Event::STATUS_PUBLISHED])->save();
        $this->data();

        SocialGallery::query()->update(['active' => false]);
        $missing();
        SocialGallery::query()->update(['active' => true]);
        $this->settings(['enabled' => false]);
        $missing();
    }

    public function test_manage_event_has_the_photo_screen_in_its_feedback_menu(): void
    {
        $entry = fn () => array_column(EventMenus::of($this->event->fresh())['Feedback'] ?? [], 'url', 'label')['Photo screen'] ?? null;
        $this->assertSame(url('/screen/'.self::KEY.'/photos'), $entry());

        // The first time it is asked for, the screen gets its key.
        $this->event->forceFill(['screen_key' => null])->save();
        $this->assertSame($entry(), url('/screen/'.$this->event->fresh()->screen_key.'/photos'));
        $this->assertSame(32, strlen((string) $this->event->fresh()->screen_key));

        $this->event->forceFill(['status' => Event::STATUS_DRAFT])->save();
        $this->assertNull($entry());
        $this->event->forceFill(['status' => Event::STATUS_PUBLISHED, 'feature_screens' => false])->save();
        $this->assertNull($entry());
        $this->event->forceFill(['feature_screens' => true])->save();
        SocialGallery::query()->update(['active' => false]);
        $this->assertNull($entry());
    }
}
