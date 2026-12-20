<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\OnlyFans\Response;

use FansApi\Common\Modules\OnlyFans\Response\ProfileResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileResponseTest extends TestCase
{
    public function test_a_real_profile_parses_with_its_fields(): void
    {
        $snapshot = $this->parse(self::fixture('real-profile'));

        $this->assertSame('Madison Ivy', $snapshot->getName());
        $this->assertSame('madison420ivy', $snapshot->getUsername());
        $this->assertStringStartsWith('https://public.onlyfans.com/files/', $snapshot->getAvatar());
        $this->assertSame(184, $snapshot->getPostsCount());
        $this->assertSame(723, $snapshot->getPhotosCount());
        $this->assertSame(209, $snapshot->getVideosCount());
        $this->assertSame(617374, $snapshot->getFavoritedCount());
        $this->assertNull($snapshot->getSubscribersCount());
        $this->assertTrue($snapshot->isVerified());
        $this->assertSame('2018-11-11', $snapshot->getJoinDate()->toDateString());
    }

    #[DataProvider('likesFormats')]
    public function test_both_likes_formats_parse_without_fields(string $fixture, int $likes): void
    {
        $snapshot = $this->parse(self::fixture($fixture));

        $this->assertSame($likes, $snapshot->getLikes());
        $this->assertNull($snapshot->getName());
        $this->assertNull($snapshot->isVerified());
        $this->assertNull($snapshot->getJoinDate());
    }

    public static function likesFormats(): array
    {
        return [
            'old format' => ['old-format', 120000],
            'new format' => ['new-format', 121000],
        ];
    }

    #[DataProvider('wrongTypes')]
    public function test_a_wrong_typed_field_is_dropped_and_the_likes_are_kept(string $key, mixed $value, string $getter): void
    {
        $snapshot = $this->parse([...self::fixture('real-profile'), $key => $value]);

        $this->assertNull($snapshot->{$getter}());
        $this->assertArrayNotHasKey($key, $snapshot->getPayload());
        $this->assertSame(617374, $snapshot->getLikes());
    }

    public static function wrongTypes(): array
    {
        return [
            'numeric name' => ['name', 5, 'getName'],
            'array avatar' => ['avatar', ['url' => 'x'], 'getAvatar'],
            'string posts count' => ['postsCount', '184', 'getPostsCount'],
            'negative photos count' => ['photosCount', -1, 'getPhotosCount'],
            'string verified flag' => ['isVerified', 'true', 'isVerified'],
            'unparsable join date' => ['joinDate', 'last year', 'getJoinDate'],
            'join date with milliseconds' => ['joinDate', '2018-11-11T00:00:00.000Z', 'getJoinDate'],
        ];
    }

    private function parse(array $body): ProfileResponse
    {
        return ProfileResponse::createFromArray($body, 1797611321606);
    }
}
