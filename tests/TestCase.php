<?php

namespace Iquesters\SocialEngagement\Tests;

use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\ServiceProvider as BreadcrumbsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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

    /** A connected account; no organisation: the platform's. */
    protected function account(?Organisation $organisation = null, string $id = '900', string $username = 'platform'): SocialAccount
    {
        return SocialAccount::create(['organisation_id' => $organisation?->id, 'external_id' => $id, 'username' => $username, 'page_id' => '1', 'access_token' => 'token-'.$id, 'status' => SocialAccount::CONNECTED]);
    }

    /** A post as Instagram lists it. */
    protected function instagramPost(string $id, string $caption, array $more = []): array
    {
        return $more + ['id' => $id, 'caption' => $caption, 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/'.$id.'.jpg', 'permalink' => 'https://www.instagram.com/p/'.$id.'/', 'timestamp' => '2026-12-20T10:00:00+0000', 'comments_count' => 2, 'like_count' => 5, 'username' => 'someone'];
    }

    /** Instagram answers this from now on (what was faked before is forgotten). */
    protected function fakeInstagram(callable|array $answers): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($answers);
    }

    /** What Instagram lists for each account from now on: account id => posts, or an error code. */
    protected function instagram(array $lists): void
    {
        $this->fakeInstagram(function ($request) use ($lists) {
            foreach ($lists as $id => $list) {
                if (str_contains($request->url(), '/'.$id.'/tags')) {
                    return is_int($list) ? Http::response(['error' => ['message' => 'Instagram says no', 'code' => $list]], 400) : Http::response(['data' => $list]);
                }
            }

            return Http::response(['error' => ['message' => 'Unexpected', 'code' => 1]], 500);
        });
    }
}
