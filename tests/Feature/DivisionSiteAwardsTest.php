<?php

namespace Tests\Feature;

use App\Jobs\PurgeSiteDivisionCache;
use App\Models\Award;
use App\Models\Division;
use App\Models\Member;
use App\Models\MemberAward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DivisionSiteAwardsTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->officer()->create(), ['division:read']);

        $this->division = Division::factory()->create();
    }

    private function awardWithRecipients(int $count, array $attributes = [], ?Division $division = null): Award
    {
        $division ??= $this->division;
        $award = Award::factory()->create(['division_id' => $division->id, ...$attributes]);

        Member::factory()->count($count)->create(['division_id' => $division->id])
            ->each(fn (Member $member) => MemberAward::factory()->approved()->create([
                'award_id'  => $award->id,
                'member_id' => $member->id,
            ]));

        return $award;
    }

    private function awards(): array
    {
        return $this->json('get', route('v1.divisions.show', $this->division->slug), ['include-awards' => true])
            ->assertOk()
            ->json('data.division.awards') ?? [];
    }

    #[Test]
    public function awards_are_only_included_when_requested()
    {
        $this->awardWithRecipients(2);

        $this->json('get', route('v1.divisions.show', $this->division->slug))
            ->assertOk()
            ->assertJsonMissingPath('data.division.awards');
    }

    #[Test]
    public function it_lists_the_divisions_claimed_awards_rarest_first()
    {
        $this->awardWithRecipients(7, ['name' => 'Common One']);
        $this->awardWithRecipients(2, ['name' => 'Rare One']);

        $awards = $this->awards();

        $this->assertSame(['Rare One', 'Common One'], array_column($awards, 'name'));
        $this->assertSame([2, 7], array_column($awards, 'recipients'));
        $this->assertSame('mythic', $awards[0]['rarity']);
        $this->assertSame('Mythic', $awards[0]['rarity_label']);
        $this->assertNull($awards[0]['tiers']);
    }

    #[Test]
    public function it_hides_unclaimed_hidden_inactive_and_other_divisions_awards()
    {
        $this->awardWithRecipients(2, ['name' => 'Shown']);
        Award::factory()->create(['division_id' => $this->division->id, 'name' => 'Unclaimed']);
        $this->awardWithRecipients(2, ['name' => 'Hidden', 'show_on_site' => false]);
        $this->awardWithRecipients(2, ['name' => 'Retired', 'active' => false]);
        $this->awardWithRecipients(2, ['name' => 'Elsewhere'], Division::factory()->create());
        $this->awardWithRecipients(2, ['name' => 'Clan Wide', 'division_id' => null]);

        $this->assertSame(['Shown'], array_column($this->awards(), 'name'));
    }

    #[Test]
    public function a_tiered_chain_is_one_entry_with_distinct_recipients()
    {
        $base = $this->awardWithRecipients(3, ['name' => 'Rank I', 'tiered_group_name' => 'Ladder', 'display_order' => 1]);
        $top  = Award::factory()->create([
            'division_id'           => $this->division->id,
            'name'                  => 'Rank II',
            'prerequisite_award_id' => $base->id,
            'display_order'         => 2,
        ]);
        MemberAward::factory()->approved()->create([
            'award_id'  => $top->id,
            'member_id' => $base->recipients()->first()->member_id,
        ]);

        $awards = $this->awards();

        $this->assertCount(1, $awards);
        $this->assertSame('Ladder', $awards[0]['name']);
        $this->assertSame(3, $awards[0]['recipients']);
        $this->assertSame(2, $awards[0]['tiers']);
    }

    #[Test]
    public function saving_an_award_purges_the_site_cache_for_its_division()
    {
        Queue::fake();

        $award = Award::factory()->create(['division_id' => $this->division->id]);
        $award->update(['show_on_site' => false]);

        Queue::assertPushed(PurgeSiteDivisionCache::class, fn (PurgeSiteDivisionCache $job) => $job->slug === $this->division->slug);
    }
}
