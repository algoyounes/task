<?php

declare(strict_types=1);

namespace Tests\Integration\Profile;

use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileValidationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('badUsernames')]
    public function test_a_profile_with_a_bad_username_is_not_created(string $username): void
    {
        $account = $this->createAccount();

        try {
            $this->app->make(ProfileService::class)->create([
                Profile::ACCOUNT_ID_COLUMN => $account->getId(),
                Profile::USERNAME_COLUMN => $username,
            ]);
            $this->fail('The profile was created');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(Profile::USERNAME_COLUMN, $exception->errors());
        }

        $this->assertSame(0, Profile::query()->count());
    }

    public static function badUsernames(): array
    {
        return [
            'parent path' => ['..'],
            'path traversal' => ['../admin'],
            'slash' => ['ada/lovelace'],
            'space' => ['ada lovelace'],
            'leading dot' => ['.ada'],
            'too long' => [str_repeat('a', 65)],
        ];
    }

    public function test_a_profile_without_an_account_is_not_created(): void
    {
        $this->expectException(ValidationException::class);

        $this->app->make(ProfileService::class)->create([Profile::USERNAME_COLUMN => 'ada_lovelace']);
    }
}
