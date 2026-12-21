<?php

namespace Tests\Feature\Console;

use App\Models\DivisionApplication;
use App\Models\Handle;
use App\Models\MemberHandle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class MergeDuplicateHandlesTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function it_only_reports_without_the_apply_flag(): void
    {
        [$keep, $duplicate] = $this->duplicatePair();
        MemberHandle::factory()->create(['handle_id' => $keep->id]);
        $row = MemberHandle::factory()->create(['handle_id' => $duplicate->id]);

        $this->artisan('tracker:merge-duplicate-handles')->assertSuccessful();

        $this->assertDatabaseHas('handles', ['id' => $duplicate->id]);
        $this->assertSame($duplicate->id, $row->fresh()->handle_id);
    }

    #[Test]
    public function it_keeps_the_most_used_type_and_moves_everything_onto_it(): void
    {
        [$keep, $duplicate] = $this->duplicatePair();
        $member             = $this->createMember();
        MemberHandle::factory()->count(4)->create(['handle_id' => $keep->id]);
        $moved    = MemberHandle::factory()->create(['handle_id' => $duplicate->id, 'member_id' => $member->id]);
        $division = $this->createDivision();
        DB::table('division_handle')->insert(['division_id' => $division->id, 'handle_id' => $duplicate->id]);
        $application = DivisionApplication::factory()->forDivision($division)->create(['handle_id' => $duplicate->id, 'handle_value' => 'abc']);

        $this->artisan('tracker:merge-duplicate-handles', ['--apply' => true])->assertSuccessful();

        $this->assertDatabaseMissing('handles', ['id' => $duplicate->id]);
        $this->assertSame($keep->id, $moved->fresh()->handle_id);
        $this->assertDatabaseHas('division_handle', ['division_id' => $division->id, 'handle_id' => $keep->id]);
        $this->assertSame($keep->id, $application->fresh()->handle_id);
    }

    #[Test]
    public function it_never_leaves_a_member_with_two_primaries_on_one_platform(): void
    {
        [$keep, $duplicate] = $this->duplicatePair();
        $member             = $this->createMember();
        MemberHandle::factory()->create(['handle_id' => $keep->id, 'member_id' => $member->id, 'primary' => true]);
        $moved = MemberHandle::factory()->create(['handle_id' => $duplicate->id, 'member_id' => $member->id, 'primary' => true]);

        $this->artisan('tracker:merge-duplicate-handles', ['--apply' => true])->assertSuccessful();

        $this->assertFalse((bool) $moved->fresh()->primary);
        $this->assertSame(1, MemberHandle::where('member_id', $member->id)->where('handle_id', $keep->id)->where('primary', true)->count());
    }

    #[Test]
    public function it_does_not_duplicate_a_division_that_already_offers_the_kept_type(): void
    {
        [$keep, $duplicate] = $this->duplicatePair();
        $division           = $this->createDivision();
        DB::table('division_handle')->insert([
            ['division_id' => $division->id, 'handle_id' => $keep->id],
            ['division_id' => $division->id, 'handle_id' => $duplicate->id],
        ]);

        $this->artisan('tracker:merge-duplicate-handles', ['--apply' => true])->assertSuccessful();

        $this->assertSame(1, DB::table('division_handle')->where('division_id', $division->id)->where('handle_id', $keep->id)->count());
        $this->assertSame(0, DB::table('division_handle')->where('handle_id', $duplicate->id)->count());
    }

    #[Test]
    public function it_leaves_groups_with_different_validation_rules_for_review(): void
    {
        $first  = Handle::create(['label' => 'Battle Tag', 'type' => 'battle_tag', 'regex' => '/^a$/']);
        $second = Handle::create(['label' => 'battle tag', 'type' => 'battle_tag_2', 'regex' => '/^b$/']);

        $this->artisan('tracker:merge-duplicate-handles', ['--apply' => true])->assertSuccessful();

        $this->assertDatabaseHas('handles', ['id' => $first->id]);
        $this->assertDatabaseHas('handles', ['id' => $second->id]);
    }

    #[Test]
    public function it_reports_when_there_is_nothing_to_merge(): void
    {
        Handle::create(['label' => 'Steam', 'type' => 'steam_a']);
        Handle::create(['label' => 'Epic', 'type' => 'epic_a']);

        $this->artisan('tracker:merge-duplicate-handles')
            ->expectsOutput('No duplicate handle types found.')
            ->assertSuccessful();
    }

    private function duplicatePair(): array
    {
        return [
            Handle::create(['label' => 'Battle Tag', 'type' => 'battle_tag']),
            Handle::create(['label' => 'battle tag', 'type' => 'battle_tag_dupe']),
        ];
    }
}
