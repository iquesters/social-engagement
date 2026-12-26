<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Iquesters\Event\Models\Event;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Support\Hashtags;
use Iquesters\SocialEngagement\Tests\TestCase;

class HashtagTest extends TestCase
{
    private function of(Event $event): SocialHashtag
    {
        return SocialHashtag::query()->where('subject_uid', $event->uid)->where('status', 'current')->sole();
    }

    public function test_a_published_event_gets_its_own_hashtag(): void
    {
        $this->settings();
        $this->gallery($club = $this->makeOrganisation('Book Club'));
        $this->gallery($school = $this->makeOrganisation('River School'), 'river');
        $year = now()->addWeek()->format('Y');
        $first = $this->makeEvent($club, ['title' => "The 4th Annual Alumni Meet {$year}"]);
        $second = $this->makeEvent($school, ['title' => '4th Annual Alumni Meet']);
        $third = $this->makeEvent($school, ['title' => '4th Annual Alumni Meet']);

        $this->assertSame('4thannualalumnimeet'.$year, $this->of($first)->tag);
        $this->assertSame('rs4thannualalumnimeet'.$year, $this->of($second)->tag);
        $this->assertStringStartsWith('4thannualalumnimeet'.$year, $this->of($third)->tag);
        $this->assertSame(3, SocialHashtag::query()->distinct()->count('tag_in_use'));

        // A new title keeps the hashtag: people know it. Its end follows the event.
        $first->update(['title' => 'Something else', 'starts_at' => now()->addMonth()]);
        $this->assertSame('4thannualalumnimeet'.$year, $this->of($first)->tag);
        $this->assertTrue($this->of($first)->active_until->greaterThan(now()->addDays(55)));
    }

    public function test_drafts_and_organisations_without_a_gallery_get_none(): void
    {
        $this->settings();
        $this->makeEvent($this->makeOrganisation());
        $this->gallery($other = $this->makeOrganisation('Other'), 'other');
        $this->makeEvent($other, ['status' => Event::STATUS_DRAFT]);
        $this->assertSame(0, SocialHashtag::query()->count());
    }

    public function test_a_hashtag_ends_when_its_end_is_in_the_past_now(): void
    {
        $this->settings(['hashtag_days_after_event' => 365]);
        $this->gallery($club = $this->makeOrganisation());
        $first = $this->of($this->makeEvent($club));
        $this->travel(60)->days();
        $second = $this->of($event = $this->makeEvent($club, ['title' => 'Winter Meet']));
        // Fewer days: the first event was too long ago.
        $this->settings(['hashtag_days_after_event' => 30]);
        Hashtags::refresh();
        $this->assertSame([SocialHashtag::ENDED, null], [$first->fresh()->status, $first->fresh()->tag_in_use]);
        $this->assertSame(SocialHashtag::CURRENT, $second->fresh()->status);
        // Its date is corrected to one of long ago: no new posts at once.
        $event->update(['starts_at' => now()->subDays(50)]);
        $this->assertTrue($second->fresh()->active_until->isPast());
        Hashtags::refresh();
        $this->assertSame(SocialHashtag::ENDED, $second->fresh()->status);
    }

    public function test_an_event_whose_hashtag_was_taken_after_it_ended_gets_another(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        $this->settings();
        $this->gallery($club = $this->makeOrganisation());
        $old = $this->of($first = $this->makeEvent($club));
        $this->travel(40)->days();
        Hashtags::refresh();
        // A later event with the same title and year.
        $this->assertSame($old->tag, $this->of($this->makeEvent($club))->tag);

        $first->update(['starts_at' => now()->addWeek()]);
        $this->assertNotSame($old->tag, $this->of($first)->tag);
        $this->assertSame(SocialHashtag::ENDED, $old->fresh()->status);
    }
}
