<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Illuminate\Validation\ValidationException;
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

    public function test_a_change_keeps_the_old_one_counting_and_can_go_back(): void
    {
        $this->settings();
        $this->gallery($club = $this->makeOrganisation());
        $old = $this->of($this->makeEvent($club));

        $new = Hashtags::change($old, '#BookClubParty');
        $this->assertSame('bookclubparty', $new->tag);
        $this->assertSame([SocialHashtag::OLD, $old->tag], [$old->fresh()->status, $old->fresh()->tag_in_use]);

        $this->assertTrue(Hashtags::change($new, $old->tag)->is($old));
        $this->assertSame(2, SocialHashtag::query()->count());
    }

    public function test_a_taken_or_unusable_hashtag_is_refused(): void
    {
        $this->settings();
        $this->gallery($club = $this->makeOrganisation());
        $first = $this->of($this->makeEvent($club, ['title' => 'Picnic']));
        $second = $this->of($this->makeEvent($club, ['title' => 'Quiz']));
        foreach ([$first->tag, 'two words', '2027', 'ab', '<b>x</b>', str_repeat('a', 61)] as $typed) {
            try {
                Hashtags::change($second->fresh(), $typed);
                $refused = false;
            } catch (ValidationException) {
                $refused = true;
            }
            $this->assertTrue($refused, "Accepted: {$typed}");
            $this->assertSame(SocialHashtag::CURRENT, $second->fresh()->status);
        }
    }
}
