<?php

namespace Tests\Feature\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesMembers;

class RecruitingForumNameMessagesTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function a_missing_name_is_reported_as_the_forum_discord_name(): void
    {
        $officer = $this->createOfficer();

        $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), ['division' => $officer->member->division->slug, 'forum_name' => ''])
            ->assertStatus(422)
            ->assertJsonPath('errors.forum_name.0', 'The Forum/Discord name field is required.');
    }

    #[Test]
    public function a_name_with_special_characters_is_reported_as_the_forum_discord_name(): void
    {
        $officer = $this->createOfficer();

        $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), ['division' => $officer->member->division->slug, 'forum_name' => '<b>'])
            ->assertStatus(422)
            ->assertJsonPath('errors.forum_name.0', 'Forum/Discord name cannot contain HTML special characters (< > & " \').');
    }
}
