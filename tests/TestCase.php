<?php

namespace Iquesters\SocialEngagement\Tests;

use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\ServiceProvider as BreadcrumbsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Iquesters\Commerce\CommerceServiceProvider;
use Iquesters\Event\EventServiceProvider;
use Iquesters\Event\Models\Event;
use Iquesters\Foundation\FoundationServiceProvider;
use Iquesters\Foundation\Support\ConfProvider;
use Iquesters\Foundation\Support\Uid;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\OrganisationServiceProvider;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\SocialEngagement\Enums\Module;
use Iquesters\SocialEngagement\Models\SocialAccount;
use Iquesters\SocialEngagement\Models\SocialGallery;
use Iquesters\SocialEngagement\Models\SocialHashtag;
use Iquesters\SocialEngagement\SocialEngagementServiceProvider;
use Iquesters\SocialEngagement\Tests\Fixtures\User;
use Iquesters\UserInterface\UserInterfaceServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\Attributes\WithMigration;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionServiceProvider;

use function Orchestra\Testbench\load_migration_paths;

#[WithMigration]
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Settings are cached before the test's transaction starts: start clean.
        Cache::flush();
        ConfProvider::forget();
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [
            PermissionServiceProvider::class,
            SanctumServiceProvider::class,
            BreadcrumbsServiceProvider::class,
            FoundationServiceProvider::class,
            UserInterfaceServiceProvider::class,
            OrganisationServiceProvider::class,
            CommerceServiceProvider::class,
            EventServiceProvider::class,
            SocialEngagementServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return ['Breadcrumbs' => Breadcrumbs::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('permission.cache.store', 'array');
    }

    /** Only says where they are: the tables are built once a run, and each test's changes are undone (loadMigrationsFrom() rebuilt them for every test). */
    protected function defineDatabaseMigrations(): void
    {
        load_migration_paths($this->app, __DIR__.'/database/migrations');
    }

    protected function makeUser(?string $role = null): User
    {
        $user = User::create([
            'name' => 'Test '.Str::random(6),
            'status' => 'active',
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => bcrypt(Str::random(20)),
        ]);

        if ($role) {
            Role::findOrCreate($role, 'web');
            $user->assignRole($role);
        }

        return $user;
    }

    protected function makeOrganisation(string $name = 'Book Club'): Organisation
    {
        return Organisation::create([
            'uid' => Uid::make(),
            'name' => $name,
            'description' => "{$name} organisation",
            'status' => 'active',
        ]);
    }

    /** A user who belongs to the organisation ("admin": its org-admin). */
    protected function memberOf(Organisation $organisation, string $role = 'user'): User
    {
        $user = $this->makeUser($role);
        OrganisationRoles::join($user, $organisation, $role === 'admin' ? 'org-admin' : 'member');

        return $user;
    }

    protected function makeEvent(Organisation $organisation, array $attributes = []): Event
    {
        return Event::create($attributes + [
            'organisation_id' => $organisation->id,
            'title' => 'Annual Reunion',
            'starts_at' => now()->addWeek()->setTime(18, 0),
            'status' => Event::STATUS_PUBLISHED,
            'visibility' => Event::VISIBILITY_PUBLIC,
            'registration_open' => true,
        ]);
    }

    protected function settings(array $changes = []): void
    {
        ConfProvider::from(Module::SOCIAL_ENGAGEMENT)->update($changes + [
            'enabled' => true, 'facebook_app_id' => '123', 'facebook_app_secret' => 'app-secret', 'platform_handle' => '@Platform',
        ]);
        ConfProvider::forget();
    }

    protected function gallery(Organisation $organisation, string $handle = 'bookclub', array $more = []): SocialGallery
    {
        return SocialGallery::create($more + ['organisation_id' => $organisation->id, 'active' => true, 'handle' => $handle]);
    }

    /** The event has this hashtag now, and the one before still counts. */
    protected function secondHashtag(SocialHashtag $before, string $tag): SocialHashtag
    {
        $before->update(['status' => SocialHashtag::ENDED]);

        return SocialHashtag::create(['tag' => $tag, 'tag_in_use' => $tag, 'status' => SocialHashtag::CURRENT] + $before->only(['organisation_id', 'subject_type', 'subject_uid', 'active_until']));
    }

    /** The platform's connected account. */
    protected function account(): SocialAccount
    {
        return SocialAccount::create(['external_id' => '900', 'username' => 'platform', 'page_id' => '1', 'access_token' => 'token-900', 'status' => SocialAccount::CONNECTED]);
    }

    /** A post as Instagram lists it. */
    protected function instagramPost(string $id, string $caption, array $more = []): array
    {
        return $more + ['id' => $id, 'caption' => $caption, 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/'.$id.'.jpg', 'permalink' => 'https://www.instagram.com/p/'.$id.'/', 'timestamp' => '2026-12-20T10:00:00+0000', 'like_count' => 5, 'comments_count' => 2, 'username' => 'someone'];
    }

    /** Instagram answers this from now on (what was faked before is forgotten). */
    protected function fakeInstagram(callable|array $answers): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($answers);
    }

    /** The posts Instagram has from now on, or an error code for every call. One left out was deleted: Instagram's own answer. */
    protected function instagram(array|int $posts): void
    {
        $posts = is_int($posts) ? $posts : array_column($posts, null, 'id');
        $this->fakeInstagram(function ($request) use ($posts) {
            if (is_int($posts)) {
                return Http::response(['error' => ['message' => 'Instagram says no', 'code' => $posts]], 400);
            }

            return Http::response(array_map(function (array $call) use ($posts) {
                preg_match('/mentioned_media\.media_id\((\d+)\)/', urldecode($call['relative_url']), $id);
                $post = $posts[$id[1]] ?? null;

                return ['code' => $post ? 200 : 400, 'body' => json_encode($post ? ['mentioned_media' => $post] : ['error' => ['message' => '(#10) This is not a valid organic media.', 'code' => 10]])];
            }, json_decode($request->data()['batch'], true)));
        });
    }

    /** Meta's message: someone named this account in a post. */
    protected function meta(array $value, string $account = '900', ?string $signature = null, string $field = 'mentions'): TestResponse
    {
        $body = (string) json_encode(['object' => 'instagram', 'entry' => [['id' => $account, 'time' => 1, 'changes' => [['field' => $field, 'value' => $value]]]]]);

        return $this->call('POST', '/social-engagement/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 'app-secret')], $body);
    }

    /** These posts are on Instagram, and Meta told us about each. */
    protected function posted(array ...$posts): void
    {
        $this->instagram($posts);
        foreach ($posts as $post) {
            $this->meta(['media_id' => (string) $post['id']])->assertOk();
        }
    }
}
