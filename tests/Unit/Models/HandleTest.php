<?php

namespace Tests\Unit\Models;

use App\Models\Handle;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HandleTest extends TestCase
{
    #[Test]
    public function it_matches_any_value_when_no_regex_is_set()
    {
        $handle = Handle::factory()->make(['regex' => null]);

        $this->assertTrue($handle->matches('anything at all'));
        $this->assertTrue($handle->matches(''));
        $this->assertTrue($handle->matches(null));
    }

    #[Test]
    public function it_matches_values_against_its_regex()
    {
        $handle = Handle::factory()->make(['regex' => '/^[0-9]+$/']);

        $this->assertTrue($handle->matches('76561198000000000'));
        $this->assertFalse($handle->matches('not-numeric'));
    }

    #[Test]
    public function a_blank_value_is_always_considered_a_match()
    {
        $handle = Handle::factory()->make(['regex' => '/^[0-9]+$/']);

        $this->assertTrue($handle->matches(null));
        $this->assertTrue($handle->matches(''));
    }

    #[Test]
    public function a_broken_regex_fails_closed_instead_of_crashing()
    {
        $handle = Handle::factory()->make(['regex' => 'not a valid pattern']);

        $this->assertFalse($handle->matches('anything'));
    }

    #[Test]
    public function it_has_no_client_pattern_without_a_regex()
    {
        $this->assertNull(Handle::factory()->make(['regex' => null])->clientPattern());
    }

    #[Test]
    public function it_converts_a_pcre_regex_to_a_browser_pattern()
    {
        $handle = Handle::factory()->make(['regex' => '/^[a-zA-Z0-9_.-]{3,16}(?:#\d{3})?\z/']);

        $this->assertSame(
            ['source' => '^[a-zA-Z0-9_.-]{3,16}(?:#\d{3})?$', 'flags' => ''],
            $handle->clientPattern(),
        );
    }

    #[Test]
    public function it_keeps_the_unicode_flag_and_property_escapes()
    {
        $handle = Handle::factory()->make(['regex' => '/^\p{L}[\p{L}\p{N}]{2,11}#[0-9]{4,8}$/u']);

        $this->assertSame(
            ['source' => '^\p{L}[\p{L}\p{N}]{2,11}#[0-9]{4,8}$', 'flags' => 'u'],
            $handle->clientPattern(),
        );
    }

    #[Test]
    public function it_gives_no_client_pattern_for_constructs_a_browser_cannot_run()
    {
        foreach (['/^(?i)abc$/', '/^a++b$/', '/^\Gabc$/', '/^abc$/x', 'not a pattern'] as $regex) {
            $this->assertNull(Handle::factory()->make(['regex' => $regex])->clientPattern(), $regex);
        }
    }

    #[Test]
    public function steam_profiles_have_no_client_pattern_because_urls_are_normalized_first()
    {
        $handle = Handle::factory()->make(['type' => Handle::STEAM_PROFILE, 'regex' => '/^7656119[0-9]{10}$/']);

        $this->assertNull($handle->clientPattern());
    }
}
