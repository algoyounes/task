<?php

declare(strict_types=1);

namespace Tests\Integration\Profile;

use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_is_found_by_part_of_its_username(): void
    {
        $account = $this->createAccount();
        $profileService = $this->app->make(ProfileService::class);
        $profileService->create([Profile::ACCOUNT_ID_COLUMN => $account->getId(), Profile::USERNAME_COLUMN => 'madison420ivy']);
        $profileService->create([Profile::ACCOUNT_ID_COLUMN => $account->getId(), Profile::USERNAME_COLUMN => 'ada_lovelace']);

        $usernames = $profileService->getByUsernameSearch('son420')->map(fn (Profile $profile) => $profile->getUsername());

        $this->assertSame(['madison420ivy'], $usernames->all());
    }

    public function test_a_search_returns_at_most_twenty_profiles(): void
    {
        $account = $this->createAccount();

        for ($i = 0; $i < 21; $i++) {
            $this->createProfile($account, "creator{$i}");
        }

        $this->assertCount(20, $this->app->make(ProfileService::class)->getByUsernameSearch('creator'));
    }
}
