<?php

namespace Tests\Unit;

use App\Enums\TagVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrdinalAndTagColorTest extends TestCase
{
    public static function ordinals(): array
    {
        return [
            [1, '1st'], [2, '2nd'], [3, '3rd'], [4, '4th'], [10, '10th'],
            [11, '11th'], [12, '12th'], [13, '13th'], [14, '14th'],
            [21, '21st'], [22, '22nd'], [23, '23rd'], [100, '100th'],
            [101, '101st'], [111, '111th'], [112, '112th'], [113, '113th'], [121, '121st'],
        ];
    }

    #[Test]
    #[DataProvider('ordinals')]
    public function ordinal_suffixes_handle_the_teens(int $number, string $expected): void
    {
        $this->assertSame($expected, ordSuffix($number));
    }

    #[Test]
    public function every_tag_visibility_has_a_distinct_badge_color(): void
    {
        $this->assertSame('success', TagVisibility::PUBLIC->color());
        $this->assertSame('warning', TagVisibility::OFFICERS->color());
        $this->assertSame('danger', TagVisibility::SENIOR_LEADERS->color());
    }
}
