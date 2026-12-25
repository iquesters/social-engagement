<?php

namespace Iquesters\SocialEngagement\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Iquesters\Foundation\Support\MasterList;
use Iquesters\SocialEngagement\Database\Seeders\SocialEngagementSeeder;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\Models\SocialPost;
use Iquesters\SocialEngagement\Models\SocialPostPlacement;
use Iquesters\SocialEngagement\Models\SocialPostReport;
use Iquesters\SocialEngagement\Support\Moderation;
use Iquesters\SocialEngagement\Support\Webhook;
use Iquesters\SocialEngagement\Tests\TestCase;

class AdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SocialEngagementSeeder::class);
        $this->settings();
    }

    public function test_the_settings_follow_the_header_and_each_admin_has_only_theirs(): void
    {
        $club = $this->makeOrganisation('Book Club');
        $other = $this->makeOrganisation('Other Club');
        $admin = $this->memberOf($club, 'admin');

        $this->actingAs($admin)->get('/social-engagement/gallery')->assertOk()->assertSee('Book Club')->assertDontSee('Other Club');
        $this->putJson("/social-engagement/gallery/{$club->uid}", ['active' => true, 'handle' => 'https://instagram.com/BookClub', 'new_posts' => 'approve'])->assertOk()->assertJsonPath('data.handle', '@bookclub');
        $this->assertTrue(SocialGallery::for($club->id)->approve_first);
        $this->assertSame($admin->id, (int) SocialGallery::for($club->id)->created_by);
        $this->assertDatabaseHas('activities', ['action' => 'social-engagement.gallery_changed', 'organisation_id' => $club->id]);

        $this->get('/social-engagement/gallery')->assertSee('@platform, your name and the event');
        $this->putJson("/social-engagement/gallery/{$club->uid}", ['active' => true, 'handle' => 'two words', 'new_posts' => 'show'])->assertJsonValidationErrors('handle');
        // Their name is optional.
        $this->putJson("/social-engagement/gallery/{$club->uid}", ['active' => true, 'handle' => '', 'new_posts' => 'show'])->assertOk()->assertJsonPath('data.handle', '');
        $this->get('/social-engagement/gallery')->assertSee('@platform and the event')->assertDontSee('your name and');
        $this->putJson("/social-engagement/gallery/{$other->uid}", ['active' => true, 'handle' => 'x', 'new_posts' => 'show'])->assertNotFound();
        // Only super-admins connect Instagram.
        $this->get('/social-engagement/gallery')->assertDontSee('Connect Instagram');
        $this->get('/social-engagement/platform/connect')->assertNotFound();
        $this->get('/social-engagement/connect/callback?code=abc&state=x')->assertNotFound();
        $this->postJson('/social-engagement/platform/connect')->assertNotFound();
        $this->postJson('/social-engagement/platform/disconnect')->assertNotFound();
        $this->actingAs($this->memberOf($club))->get('/social-engagement/gallery')->assertForbidden();
    }

    public function test_switching_on_makes_the_hashtags_of_coming_events(): void
    {
        $club = $this->makeOrganisation();
        $this->makeEvent($club);
        $this->assertSame(0, SocialHashtag::query()->count());
        $this->actingAs($this->memberOf($club, 'admin'))->putJson("/social-engagement/gallery/{$club->uid}", ['active' => true, 'handle' => '@bookclub', 'new_posts' => 'show'])->assertOk();

        $row = $this->getJson('/social-engagement/hashtags/data')->assertOk()->json('response_schema.data.0');
        $this->assertSame('Annual Reunion', $row['event']);
        // Nobody changes it: people may have posted with it already.
        $this->putJson("/social-engagement/hashtags/{$row['uid']}", ['tag' => 'ourparty'])->assertNotFound();
        $this->assertSame($row['hashtag'], '#'.SocialHashtag::query()->sole()->tag);

        $stranger = $this->memberOf($this->makeOrganisation('Other'), 'admin');
        $this->actingAs($stranger)->getJson("/social-engagement/hashtags/data/{$row['uid']}")->assertNotFound();
        $this->getJson('/social-engagement/hashtags/data')->assertOk()->assertJsonPath('response_schema.data', []);
    }

    /** The person's Facebook Pages, once they come back with a code; $unlisted: chosen, but left out of Facebook's list. */
    private function facebook(array $pages, array $unlisted = []): void
    {
        $this->fakeInstagram([
            '*/oauth/access_token' => Http::sequence()->push(['access_token' => 'short-token'])->push(['access_token' => 'long-token']),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/me/accounts*' => Http::response(['data' => $pages]),
            '*/debug_token' => Http::response(['data' => ['granular_scopes' => [['scope' => 'pages_show_list'] + ($unlisted ? ['target_ids' => array_column([...$pages, ...$unlisted], 'id')] : [])]]]),
        ] + collect($unlisted)->mapWithKeys(fn (array $page) => ['*/'.$page['id'].'?*' => Http::response($page)])->all());
    }

    /** Continue to Facebook; gives the secret that must come back. */
    private function goToFacebook(string $address): string
    {
        $url = $this->postJson($address)->assertOk()->json('redirect_url');
        $this->assertStringStartsWith('https://www.facebook.com/v23.0/dialog/oauth?', $url);
        $this->assertStringNotContainsString('app-secret', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['state'];
    }

    public function test_connecting_and_disconnecting(): void
    {
        $this->actingAs($this->makeUser('super-admin'));
        $address = '/social-engagement/platform/connect';
        $this->get($address)->assertOk()->assertSee('We only read posts that name you');
        $state = $this->goToFacebook($address);
        $this->facebook([
            ['id' => '1', 'access_token' => 'page-1', 'instagram_business_account' => ['id' => '55', 'username' => 'another']],
            ['id' => '2', 'access_token' => 'page-2', 'instagram_business_account' => ['id' => '56', 'username' => 'Platform']],
            ['id' => '3', 'access_token' => 'page-3'],
        ]);

        $this->get("/social-engagement/connect/callback?code=abc&state={$state}")->assertRedirect('/social-engagement/gallery')->assertSessionHas('success', 'Connected: @Platform.');
        $account = SocialAccount::platform();
        $this->assertSame(['56', 'page-2', '2'], [$account->external_id, $account->access_token, $account->page_id]);
        // Meta tells us about posts that name it.
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/2/subscribed_apps') && $request->data()['subscribed_fields'] === 'feed' && $request->hasHeader('Authorization', 'Bearer page-2'));
        $this->assertStringNotContainsString('page-2', (string) DB::table('social_accounts')->value('access_token'));
        $this->assertStringNotContainsString('page-2', (string) json_encode($account));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'app-secret') || str_contains($request->url(), '-token'));
        $this->get('/social-engagement/gallery')->assertOk()->assertSee('@Platform');
        // The answer works once.
        $this->get("/social-engagement/connect/callback?code=abc&state={$state}")->assertSessionHas('error');

        $this->postJson('/social-engagement/platform/disconnect')->assertOk();
        $this->assertNull(SocialAccount::platform());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/2/subscribed_apps') && ($request->data()['method'] ?? null) === 'delete');
        $this->assertDatabaseHas('activities', ['action' => 'social-engagement.disconnected']);
    }

    public function test_a_chosen_page_left_out_of_facebooks_list_is_asked_directly(): void
    {
        $this->actingAs($this->makeUser('super-admin'));
        $state = $this->goToFacebook('/social-engagement/platform/connect');
        $this->facebook(
            [['id' => '701', 'access_token' => 'page-1', 'instagram_business_account' => ['id' => '55', 'username' => 'another']]],
            [['id' => '702', 'access_token' => 'page-2', 'instagram_business_account' => ['id' => '56', 'username' => 'platform']]],
        );

        $this->get("/social-engagement/connect/callback?code=abc&state={$state}")->assertSessionHas('success', 'Connected: @platform.');
        $account = SocialAccount::platform();
        $this->assertSame(['56', 'page-2', '702'], [$account->external_id, $account->access_token, $account->page_id]);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/701?'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'app-secret') || str_contains($request->url(), '-token'));
    }

    public function test_a_wrong_answer_connects_nothing(): void
    {
        $this->actingAs($this->makeUser('super-admin'));
        $address = '/social-engagement/platform/connect';

        $this->goToFacebook($address);
        $this->get('/social-engagement/connect/callback?code=abc&state=forged')->assertSessionHas('error');
        // Cancelled on Facebook.
        $state = $this->goToFacebook($address);
        $this->get("/social-engagement/connect/callback?error=access_denied&state={$state}")->assertSessionHas('error', 'Not connected. You can try again any time.');
        // Another account than the name in the settings; no account at all.
        foreach ([[['id' => '1', 'access_token' => 'p', 'instagram_business_account' => ['id' => '55', 'username' => 'another']]], []] as $pages) {
            $state = $this->goToFacebook($address);
            $this->facebook($pages);
            $this->get("/social-engagement/connect/callback?code=abc&state={$state}")->assertSessionHas('error');
        }
        // Too long ago.
        $state = $this->goToFacebook($address);
        $this->travel(16)->minutes();
        $this->get("/social-engagement/connect/callback?code=abc&state={$state}")->assertSessionHas('error');
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_a_super_admin_connects_the_platforms_account(): void
    {
        $this->makeOrganisation();
        $this->actingAs($this->makeUser('super-admin'))->get('/social-engagement/gallery')->assertOk()->assertSee('/social-engagement/connect/callback')->assertSee('/social-engagement/webhook')->assertSee((string) Webhook::verifyToken());
        $this->get('/social-engagement/platform/connect')->assertOk();
        $state = $this->goToFacebook('/social-engagement/platform/connect');
        $this->facebook([['id' => '1', 'access_token' => 'p', 'instagram_business_account' => ['id' => '900', 'username' => 'platform']]]);
        $this->get("/social-engagement/connect/callback?code=abc&state={$state}")->assertSessionHas('success');
        $this->assertSame('900', SocialAccount::platform()->external_id);
    }

    public function test_posts_and_reports_are_handled_by_their_own_admins(): void
    {
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club);
        $this->makeEvent($club);
        $this->posted($this->instagramPost('1', '@platform @bookclub #'.SocialHashtag::query()->sole()->tag.' <script>alert(1)</script>'));
        $placement = SocialPostPlacement::query()->sole();
        SocialPostReport::create(['placement_id' => $placement->id, 'reason' => 'mine', 'note' => 'Please', 'status' => 'open']);
        // Another by a member: the admin sees who.
        $member = $this->memberOf($club);
        $this->actingAs($member)->postJson('/api/social-engagement/v1/public/posts/'.$placement->post->uid.'/report', ['reason' => 'other'])->assertOk();

        $stranger = $this->memberOf($this->makeOrganisation('Other'), 'admin');
        $this->actingAs($stranger)->postJson("/social-engagement/posts/{$placement->uid}/hide")->assertNotFound();
        $this->get("/social-engagement/posts/{$placement->uid}/summary")->assertNotFound();

        $this->actingAs($this->memberOf($club, 'admin'))->getJson('/social-engagement/posts/data?status=reported')->assertOk()->assertJsonPath('response_schema.data.0.username', '@someone');
        $this->get("/social-engagement/posts/{$placement->uid}/summary")->assertOk()->assertSee('It is my post')->assertSee('(Deleted user, ', false)->assertSee('('.$member->name.', ', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->postJson("/social-engagement/posts/{$placement->uid}/hide")->assertOk()->assertJsonPath('data.status', 'hidden');
        $this->assertSame(['removed', 'removed'], SocialPostReport::query()->pluck('status')->all());
        $this->postJson("/social-engagement/posts/{$placement->uid}/show")->assertOk()->assertJsonPath('data.status', 'shown');
        $this->assertDatabaseHas('activities', ['action' => 'social-engagement.post_hidden', 'organisation_id' => $club->id]);
        $this->get('/social-engagement/posts')->assertRedirect();
    }

    public function test_a_caption_and_an_event_title_are_no_html_in_the_lists(): void
    {
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club);
        $this->makeEvent($club, ['title' => 'Meet <b>2027</b>']);
        $this->posted($this->instagramPost('1', '<img src=x onerror=alert(1)> @platform @bookclub #'.SocialHashtag::query()->sole()->tag));
        $this->actingAs($this->memberOf($club, 'admin'));
        foreach (['posts', 'hashtags'] as $list) {
            $row = $this->getJson("/social-engagement/{$list}/data")->assertOk()->json('response_schema.data.0');
            $this->assertDoesNotMatchRegularExpression('/[<>]/', implode(' ', $row));
            $this->assertStringContainsString('Meet ‹b›2027', $row['event']);
        }
    }

    public function test_hiding_a_post_with_both_hashtags_of_an_event_hides_it_everywhere_in_it(): void
    {
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club);
        $event = $this->makeEvent($club);
        $old = SocialHashtag::query()->sole();
        $this->secondHashtag($old, 'clubparty');
        $this->posted($this->instagramPost('1', "@platform @bookclub #{$old->tag} #clubparty"), $this->instagramPost('2', '@platform @bookclub #clubparty'));
        $this->actingAs($this->memberOf($club, 'admin'));
        $shown = fn (): int => $this->getJson("/api/social-engagement/v1/public/events/{$event->uid}/gallery")->assertOk()->json('response_schema.data.total');
        $this->assertSame(2, $shown());
        foreach (['1', '2'] as $id) {
            $place = SocialPostPlacement::query()->whereHas('post', fn ($q) => $q->where('external_id', $id))->oldest('id')->firstOrFail();
            $this->postJson("/social-engagement/posts/{$place->uid}/hide")->assertOk()->assertJsonPath('data.status', 'hidden');
        }
        $this->assertSame(0, $shown());
        // The other hashtag is written into the text later: still hidden.
        $this->posted($this->instagramPost('2', "@platform @bookclub #{$old->tag} #clubparty"));
        $this->assertSame([4, 0], [SocialPostPlacement::query()->count(), $shown()]);
        $this->postJson("/social-engagement/posts/{$place->uid}/show")->assertOk();
        $this->assertSame(1, $shown());
    }

    public function test_the_posts_are_sorted_by_when_they_were_posted(): void
    {
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club);
        $this->makeEvent($club);
        $text = '@platform @bookclub #'.SocialHashtag::query()->sole()->tag;
        // Saved in another order than they were posted.
        foreach (['1' => '2026-12-20', '2' => '2026-12-18', '3' => '2026-12-22'] as $id => $day) {
            $this->posted($this->instagramPost((string) $id, $text, ['username' => 'person'.$id, 'timestamp' => $day.'T10:00:00+0000']));
        }
        $this->actingAs($this->memberOf($club, 'admin'));
        $names = fn (string $sort): array => array_column($this->getJson('/social-engagement/posts/data?sort='.$sort)->assertOk()->json('response_schema.data'), 'username');
        $this->assertSame(['@person2', '@person1', '@person3'], $names('when'));
        $this->assertSame(['@person3', '@person1', '@person2'], $names('-when'));
        // The status sorts by what is seen: "deleted" is not the saved one.
        SocialPost::query()->where('external_id', '1')->sole()->update(['missing_since' => now(), 'gone_at' => now()]);
        $this->assertSame('@person1', $names('status_label')[0]);
        $this->assertSame('@person1', $names('-status_label')[2]);
    }

    public function test_a_new_report_on_a_kept_post_can_be_closed_with_show(): void
    {
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club);
        $this->makeEvent($club);
        $this->posted($this->instagramPost('1', '@platform @bookclub #'.SocialHashtag::query()->sole()->tag));
        $this->actingAs($this->memberOf($club, 'admin'));
        $place = SocialPostPlacement::query()->sole();
        $canShow = fn (): string => $this->getJson('/social-engagement/posts/data')->assertOk()->json('response_schema.data.0.can_show');
        $report = fn () => Moderation::report($place->post, 'other', null, $this->makeUser()->id);
        $this->assertSame('0', $canShow());

        $report();
        $this->postJson("/social-engagement/posts/{$place->uid}/show")->assertOk()->assertJsonPath('data.can_show', '0');
        $report();
        $this->assertSame([SocialPostPlacement::SHOWN, '1'], [$place->fresh()->status, $canShow()]);
        $this->postJson("/social-engagement/posts/{$place->uid}/show")->assertOk()->assertJsonPath('data.can_show', '0');
        $this->assertSame('0', $canShow());
        $this->assertSame(0, SocialPostReport::query()->where('status', SocialPostReport::OPEN)->count());
    }

    public function test_a_waiting_post_instagram_does_not_find_opens_and_comes_back(): void
    {
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club, 'bookclub', ['approve_first' => true]);
        $this->makeEvent($club);
        $this->posted($post = $this->instagramPost('1', '@platform @bookclub #'.SocialHashtag::query()->sole()->tag, ['timestamp' => now()->toIso8601String()]));
        $this->actingAs($this->memberOf($club, 'admin'));
        $place = SocialPostPlacement::query()->sole();
        $listed = fn (string $filter = ''): array => array_column($this->getJson('/social-engagement/posts/data'.$filter)->assertOk()->json('response_schema.data'), 'status_label');

        $this->instagram([]);
        $this->travel(7)->hours();
        $this->get("/social-engagement/posts/{$place->uid}/summary")->assertOk()->assertSee('@platform @bookclub');
        $this->assertNotNull($place->post->fresh()->missing_since);
        // Listed as deleted, with nothing to show or hide.
        $this->assertSame([['Deleted'], ['Deleted'], []], [$listed(), $listed('?status=deleted'), $listed('?status=waiting')]);
        $this->getJson("/social-engagement/posts/data/{$place->uid}")->assertJsonPath('response_schema.data.can_show', '0')->assertJsonPath('response_schema.data.can_hide', '0');
        // Found again a day later, when the list is opened.
        $this->instagram([$post]);
        $this->travel(25)->hours();
        $this->assertSame([['Waiting for you'], [], ['Waiting for you']], [$listed(), $listed('?status=deleted'), $listed('?status=waiting')]);
        // Not found twice, a day apart: the record stays.
        $this->instagram([]);
        $this->travel(4)->days();
        $this->get("/social-engagement/posts/{$place->uid}/summary")->assertOk();
        $this->travel(25)->hours();
        $this->assertSame(['Deleted'], $listed());
        $this->assertNotNull($place->post->fresh()->gone_at);
        $this->get("/social-engagement/posts/{$place->uid}/summary")->assertOk()->assertSee('Deleted')->assertDontSee('@platform @bookclub');
    }

    public function test_an_admin_fetches_the_posts_with_a_gap_and_a_limit(): void
    {
        $this->settings(['fetch_times_per_day' => 2, 'fetch_gap_minutes' => 30]);
        $club = $this->makeOrganisation();
        $this->account();
        $this->gallery($club);
        $this->makeEvent($club);
        $this->actingAs($this->memberOf($club, 'admin'));
        $address = "/social-engagement/gallery/{$club->uid}/fetch";
        $this->postJson($address)->assertStatus(422); // No posts yet.
        $text = '@platform @bookclub #'.SocialHashtag::query()->sole()->tag;
        $this->posted($this->instagramPost('1', $text), $this->instagramPost('2', $text));
        $this->get('/social-engagement/gallery')->assertOk()->assertSee('2 of 2 fetches left in 24 hours.')->assertDontSee('You can fetch again');

        // 1 has more likes; 2 was deleted.
        $this->instagram([$this->instagramPost('1', $text, ['like_count' => 9])]);
        $this->postJson($address)->assertOk();
        Http::assertSentCount(1);
        $posts = SocialPost::query()->orderBy('external_id')->get();
        $this->assertSame([9, true, false], [$posts[0]->like_count, $posts[0]->missing_since === null, $posts[1]->missing_since === null]);

        $this->travel(29)->minutes();
        $this->postJson($address)->assertStatus(429);
        $this->get('/social-engagement/gallery')->assertSee('1 of 2 fetches left in 24 hours. You can fetch again at')->assertSee('disabled>Fetch now', false);
        $this->travel(2)->minutes();
        $this->get('/social-engagement/gallery')->assertDontSee('You can fetch again');
        $this->postJson($address)->assertOk();
        // Not found twice within a day: asked about once more tomorrow.
        $this->assertNull($posts[1]->fresh()->gone_at);
        $this->travel(31)->minutes();
        $this->postJson($address)->assertStatus(429);
        $this->get('/social-engagement/gallery')->assertSee('0 of 2 fetches left in 24 hours. You can fetch again at');
        $this->travel(24)->hours();
        $this->postJson($address)->assertOk();
        $this->assertNotNull($posts[1]->fresh()->gone_at);
        // On Instagram again (it was private): only Fetch now finds it.
        $this->instagram([$this->instagramPost('1', $text), $this->instagramPost('2', $text)]);
        $this->travel(31)->minutes();
        $this->postJson($address)->assertOk();
        $this->assertSame([null, null, $text], [$posts[1]->fresh()->missing_since, $posts[1]->fresh()->gone_at, $posts[1]->fresh()->caption]);

        $this->actingAs($this->memberOf($this->makeOrganisation('Other'), 'admin'))->postJson($address)->assertNotFound();
    }

    public function test_the_words_are_in_master_data(): void
    {
        $this->assertDatabaseHas('master_data', ['key' => 'social_post_status']);
        $this->assertSame(['Shown', 'Deleted'], [MasterList::label('social_post_status', 'shown'), MasterList::label('social_post_status', 'deleted')]);
        $this->assertCount(5, MasterList::options('social_report_reason'));
    }
}
