<?php

declare(strict_types=1);

namespace Tests\Integration\Profile;

use FansApi\Common\Contracts\ProfileRefresherContract;
use FansApi\Common\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShowProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_refresh_replaces_the_cached_profile(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, attributes: [Profile::LIKES_COLUMN => 120000]);

        $this->getJson('/profiles/madison420ivy')->assertOk()->assertJsonPath('likes', 120000);

        Http::fake(['*' => Http::response(self::fixture('new-format'))]);
        $this->app->make(ProfileRefresherContract::class)->refresh($account, 'madison420ivy');

        $this->getJson('/profiles/madison420ivy')->assertOk()->assertJsonPath('likes', 121000);
    }

    public function test_a_profile_shows_its_fields(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, attributes: [Profile::LIKES_COLUMN => 120000]);
        Http::fake(['*' => Http::response(self::fixture('real-profile'))]);
        $this->app->make(ProfileRefresherContract::class)->refresh($account, 'madison420ivy');

        $this->getJson('/profiles/madison420ivy')
            ->assertOk()
            ->assertJsonMissingPath('fields')
            ->assertJsonPath('payload.name', 'Madison Ivy')
            ->assertJsonPath('payload.postsCount', 184)
            ->assertJsonPath('payload.photosCount', 723)
            ->assertJsonPath('payload.videosCount', 209)
            ->assertJsonPath('payload.favoritedCount', 617374)
            ->assertJsonPath('payload.isVerified', true)
            ->assertJsonPath('payload.joinDate', '2018-11-11T00:00:00+00:00');
    }

    public function test_a_bad_username_is_rejected(): void
    {
        $this->getJson('/profiles/ada%20lovelace')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_an_unknown_profile_returns_not_found(): void
    {
        $this->getJson('/profiles/nobody')->assertNotFound();
    }
}
