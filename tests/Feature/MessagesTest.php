<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Iquesters\Foundation\Support\Hook;
use Iquesters\Foundation\Support\Messages;
use Iquesters\SocialEngagement\Database\Seeders\SocialEngagementSeeder;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Support\Moderation;
use Iquesters\SocialEngagement\Tests\TestCase;

/** The hook of a reported post, and the message the organisation's admins get. */
class MessagesTest extends TestCase
{
    /** @var list<array{0: string, 1: mixed, 2: array}> hook, subject, data */
    private array $fired = [];

    /** @var list<array{0: string, 1: array, 2: array}> message, person, values */
    private array $messages = [];

    /** From now on someone hears the hooks, as iquesters/notifications does. */
    private function listen(): void
    {
        Hook::listen('social-engagement.post.reported', function ($subject, array $data, string $hook) {
            $this->fired[] = [$hook, $subject, $data];
            foreach (Messages::on($hook) as $key => $message) {
                if ($message['when'] && ! $message['when']($subject, $data)) {
                    continue;
                }
                $to = $message['to']($subject, $data);
                foreach (array_is_list($to) ? $to : [$to] as $person) {
                    $this->messages[] = [$key, $person, $message['values']($subject, $data, $person)];
                }
            }
        });
    }

    public function test_a_reported_post_tells_every_admin_of_the_organisation(): void
    {
        $this->seed(SocialEngagementSeeder::class);
        $this->settings();
        $this->account();
        $this->gallery($club = $this->makeOrganisation());
        $this->makeEvent($club);
        $text = '@platform @bookclub #'.SocialHashtag::query()->sole()->tag;
        $this->posted($this->instagramPost('1', $text), $this->instagramPost('2', $text));
        $admins = [$this->memberOf($club, 'admin'), $this->memberOf($club, 'admin')];
        $this->memberOf($club);
        [$first, $second] = SocialPostPlacement::query()->orderBy('id')->get()->all();
        // Nobody listens (iquesters/notifications isn't installed): everything works.
        Moderation::report($first->post, 'other', null, $this->makeUser()->id);
        $this->assertSame(SocialPostPlacement::REPORTED, $first->fresh()->status);

        $this->listen();
        Moderation::report($second->post, 'other', null, $this->makeUser()->id);
        // Hidden already: a second report tells nobody.
        Moderation::report($second->post, 'other', null, $this->makeUser()->id);

        $this->assertCount(1, $this->fired);
        $this->assertTrue($second->is($this->fired[0][1]));
        $this->assertSame(array_map(fn ($admin) => ['social.post_reported', ['email' => $admin->email, 'name' => $admin->name, 'user_id' => $admin->id],
            ['name' => $admin->name, 'organisation' => 'Book Club', 'link' => route('social-engagement.posts')]], $admins), $this->messages);
        $message = Messages::get('social.post_reported');
        $this->assertSame([['email'], [], 'social-engagement'], [$message['default'], $message['short'], $message['module']]);
    }
}
