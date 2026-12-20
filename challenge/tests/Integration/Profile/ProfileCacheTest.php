<?php

declare(strict_types=1);

namespace Tests\Integration\Profile;

use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_second_lookup_is_read_from_the_cache(): void
    {
        $this->createProfile($this->createAccount(), 'madison420ivy');
        $profileService = $this->app->make(ProfileService::class);
        $profileService->findByUsername('madison420ivy');
        DB::table(Profile::TABLE)->where(Profile::USERNAME_COLUMN, 'madison420ivy')->delete();

        $this->assertSame('madison420ivy', $profileService->findByUsername('madison420ivy')?->getUsername());
    }
}
