<?php

namespace Tests\Unit\Services;

use App\Services\ForumProcedureService;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ForumProcedureServiceTest extends TestCase
{
    public static function outOfRangeIds(): array
    {
        return [
            'zero'       => [0],
            'negative'   => [-5],
            'discord id' => [395448095015567360],
            'int max+1'  => [ForumProcedureService::MAX_USER_ID + 1],
        ];
    }

    #[Test]
    #[DataProvider('outOfRangeIds')]
    public function it_skips_the_forum_for_ids_outside_the_int_range(int $userId): void
    {
        DB::shouldReceive('connection')->never();

        $service = new ForumProcedureService;

        $this->assertNull($service->getUser($userId));
        $this->assertNull($service->setUserRank($userId, 'Pvt'));
        $this->assertNull($service->setUserDivision($userId, 'Test'));
        $this->assertNull($service->setDiscordInfo($userId, '1', 'tag'));
    }

    #[Test]
    public function it_accepts_ids_inside_the_int_range(): void
    {
        $this->assertTrue(ForumProcedureService::isValidUserId(1));
        $this->assertTrue(ForumProcedureService::isValidUserId(ForumProcedureService::MAX_USER_ID));
    }

    public static function divisionNames(): array
    {
        return [
            'ampersand'       => ['War & Soul', 'War &amp; Soul'],
            'already escaped' => ['War &amp; Soul', 'War &amp; Soul'],
            'apostrophe'      => ["Bluntz' Reserves", "Bluntz' Reserves"],
            'plain'           => ['Battlefield', 'Battlefield'],
        ];
    }

    #[Test]
    #[DataProvider('divisionNames')]
    public function it_sends_the_division_in_the_forums_escaped_form(string $name, string $expected): void
    {
        $connection = Mockery::mock();
        $connection->shouldReceive('select')
            ->once()
            ->withArgs(fn (string $sql, array $params) => $params['division'] === $expected)
            ->andReturn([]);

        DB::shouldReceive('connection')->with('aod_forums')->andReturn($connection);

        (new ForumProcedureService)->setUserDivision(98809, $name);
    }
}
