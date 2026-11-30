<?php

namespace Tests\Feature\Reports;

use App\Enums\ActivityType;
use App\Enums\DiscordStatus;
use App\Models\Activity;
use App\Models\Census;
use App\Models\Division;
use App\Models\Member;
use App\Models\RankAction;
use App\Models\User;
use App\Repositories\DivisionRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class DivisionReportControllerTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function division_reports_render_their_inertia_pages(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        $pages = [
            'division.census'           => 'division/reports/census',
            'division.retention-report' => 'division/reports/retention',
            'division.voice-report'     => 'division/reports/voice',
            'division.promotions'       => 'division/reports/promotions',
            'division.transfer-report'  => 'division/reports/transfers',
        ];

        foreach ($pages as $route => $component) {
            $this->actingAs($officer)
                ->get(route($route, $division->slug))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component($component)
                    ->where('division.slug', $division->slug));
        }
    }

    #[Test]
    public function census_report_requires_authentication()
    {
        $division = $this->createActiveDivision();

        $response = $this->get(route('division.census', $division->slug));

        $response->assertRedirect('/login');
    }

    #[Test]
    public function retention_report_requires_authentication()
    {
        $division = $this->createActiveDivision();

        $response = $this->get(route('division.retention-report', $division->slug));

        $response->assertRedirect('/login');
    }

    #[Test]
    public function the_voice_report_lists_members_with_no_forum_division_first(): void
    {
        $division = $this->createActiveDivision();
        $officer  = $this->createOfficer($division);
        $this->createMember(['division_id' => $division->id, 'name' => 'Disconnected', 'last_voice_status' => DiscordStatus::DISCONNECTED]);
        $this->createMember(['division_id' => $division->id, 'name' => 'Orphaned', 'last_voice_status' => DiscordStatus::CONNECTED, 'forum_division_missing_since' => now()]);
        $this->createMember(['division_id' => $division->id, 'name' => 'Fine', 'last_voice_status' => DiscordStatus::CONNECTED]);

        $this->actingAs($officer)
            ->get(route('division.voice-report', $division->slug))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.total', 2)
                ->where('stats.noForumDivision', 1)
                ->where('stats.disconnected', 1)
                ->where('members.0.status', 'no_forum_division')
                ->where('members.0.statusLabel', 'No forum division')
                ->where('members.1.status', 'disconnected'));
    }

    #[Test]
    public function voice_report_requires_authentication()
    {
        $division = $this->createActiveDivision();

        $response = $this->get(route('division.voice-report', $division->slug));

        $response->assertRedirect('/login');
    }

    #[Test]
    public function promotions_report_requires_authentication()
    {
        $division = $this->createActiveDivision();

        $response = $this->get(route('division.promotions', $division->slug));

        $response->assertRedirect('/login');
    }

    #[Test]
    public function division_repository_recruits_query_uses_enum_value()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        $this->createRecruitActivities($division, $officer, 4);

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(6)->format('Y-m-d');
        $end        = now()->endOfMonth()->format('Y-m-d');

        $recruits = $repository->recruitsLast6Months($division->id, $start, $end);

        $this->assertGreaterThan(0, $recruits->sum('recruits'));
        $this->assertEquals(4, $recruits->sum('recruits'));
    }

    #[Test]
    public function division_repository_removals_query_uses_enum_value()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        $this->createRemovalActivities($division, $officer, 3);

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(6)->format('Y-m-d');
        $end        = now()->endOfMonth()->format('Y-m-d');

        $removals = $repository->removalsLast6Months($division->id, $start, $end);

        $this->assertGreaterThan(0, $removals->sum('removals'));
        $this->assertEquals(3, $removals->sum('removals'));
    }

    #[Test]
    public function division_repository_population_query_returns_census_data()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        Census::factory()->create([
            'division_id' => $division->id,
            'count'       => 150,
            'created_at'  => now()->subMonth(),
        ]);

        Census::factory()->create([
            'division_id' => $division->id,
            'count'       => 175,
            'created_at'  => now(),
        ]);

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(6)->format('Y-m-d');
        $end        = now()->endOfMonth()->format('Y-m-d');

        $population = $repository->populationLast6Months($division->id, $start, $end);

        $this->assertGreaterThan(0, $population->count());
    }

    #[Test]
    public function activity_queries_work_with_integer_backed_enum()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $member   = $this->createMember(['division_id' => $division->id]);

        Activity::create([
            'name'         => ActivityType::RECRUITED,
            'subject_type' => Member::class,
            'subject_id'   => $member->id,
            'user_id'      => $officer->id,
            'division_id'  => $division->id,
            'created_at'   => now(),
        ]);

        $activity = Activity::where('name', ActivityType::RECRUITED)
            ->where('division_id', $division->id)
            ->first();

        $this->assertNotNull($activity);
        $this->assertInstanceOf(ActivityType::class, $activity->name);
        $this->assertEquals(ActivityType::RECRUITED, $activity->name);
        $this->assertEquals(1, $activity->getRawOriginal('name'));
    }

    #[Test]
    public function activity_removed_enum_stores_correct_integer()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $member   = $this->createMember(['division_id' => $division->id]);

        Activity::create([
            'name'         => ActivityType::REMOVED,
            'subject_type' => Member::class,
            'subject_id'   => $member->id,
            'user_id'      => $officer->id,
            'division_id'  => $division->id,
            'created_at'   => now(),
        ]);

        $activity = Activity::where('name', ActivityType::REMOVED)
            ->where('division_id', $division->id)
            ->first();

        $this->assertNotNull($activity);
        $this->assertEquals(ActivityType::REMOVED, $activity->name);
        $this->assertEquals(3, $activity->getRawOriginal('name'));
    }

    #[Test]
    public function recruits_and_removals_can_be_queried_together()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        $this->createRecruitActivities($division, $officer, 5);
        $this->createRemovalActivities($division, $officer, 2);

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(6)->format('Y-m-d');
        $end        = now()->endOfMonth()->format('Y-m-d');

        $recruits = $repository->recruitsLast6Months($division->id, $start, $end);
        $removals = $repository->removalsLast6Months($division->id, $start, $end);

        $this->assertEquals(5, $recruits->sum('recruits'));
        $this->assertEquals(2, $removals->sum('removals'));
        $this->assertEquals(3, $recruits->sum('recruits') - $removals->sum('removals'));
    }

    #[Test]
    public function recruits_query_filters_by_date_range()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        $this->createRecruitActivities($division, $officer, 3, now()->subMonths(2));
        $this->createRecruitActivities($division, $officer, 2, now()->subMonths(8));

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(3)->format('Y-m-d');
        $end        = now()->format('Y-m-d');

        $recruits = $repository->recruitsLast6Months($division->id, $start, $end);

        $this->assertEquals(3, $recruits->sum('recruits'));
    }

    #[Test]
    public function removals_query_filters_by_date_range()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        $this->createRemovalActivities($division, $officer, 4, now()->subMonths(1));
        $this->createRemovalActivities($division, $officer, 6, now()->subMonths(10));

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(3)->format('Y-m-d');
        $end        = now()->format('Y-m-d');

        $removals = $repository->removalsLast6Months($division->id, $start, $end);

        $this->assertEquals(4, $removals->sum('removals'));
    }

    #[Test]
    public function recruits_query_filters_by_division()
    {
        $officer       = $this->createOfficer();
        $division      = $officer->member->division;
        $otherDivision = $this->createActiveDivision();

        $this->createRecruitActivities($division, $officer, 3);
        $this->createRecruitActivities($otherDivision, $officer, 5);

        $repository = app(DivisionRepository::class);
        $start      = now()->subMonths(6)->format('Y-m-d');
        $end        = now()->endOfMonth()->format('Y-m-d');

        $recruits = $repository->recruitsLast6Months($division->id, $start, $end);

        $this->assertEquals(3, $recruits->sum('recruits'));
    }

    #[Test]
    public function rank_action_approved_can_be_queried()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $member   = $this->createMember(['division_id' => $division->id]);

        RankAction::factory()->approved()->create([
            'member_id'   => $member->id,
            'approved_at' => now(),
        ]);

        $approvedActions = RankAction::whereNotNull('approved_at')
            ->whereHas('member', fn ($q) => $q->where('division_id', $division->id))
            ->get();

        $this->assertEquals(1, $approvedActions->count());
    }

    #[Test]
    public function census_data_can_be_created_and_queried()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        Census::factory()->create([
            'division_id'        => $division->id,
            'count'              => 100,
            'weekly_voice_count' => 75,
            'created_at'         => now(),
        ]);

        $census = Census::where('division_id', $division->id)->first();

        $this->assertNotNull($census);
        $this->assertEquals(100, $census->count);
        $this->assertEquals(75, $census->weekly_voice_count);
    }

    #[Test]
    public function members_with_discord_issues_can_be_queried()
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        Member::factory()->create([
            'division_id'       => $division->id,
            'last_voice_status' => DiscordStatus::DISCONNECTED,
        ]);

        Member::factory()->create([
            'division_id'       => $division->id,
            'last_voice_status' => DiscordStatus::NEVER_CONNECTED,
        ]);

        Member::factory()->create([
            'division_id'       => $division->id,
            'last_voice_status' => DiscordStatus::CONNECTED,
        ]);

        $disconnectedCount = Member::where('division_id', $division->id)
            ->whereIn('last_voice_status', [
                DiscordStatus::DISCONNECTED,
                DiscordStatus::NEVER_CONNECTED,
                DiscordStatus::NEVER_CONFIGURED,
            ])
            ->count();

        $this->assertEquals(2, $disconnectedCount);
    }

    #[Test]
    public function turnover_report_shows_correct_member_counts_per_period(): void
    {
        $admin    = $this->createAdmin();
        $division = $this->createActiveDivision();

        $this->createMember(['division_id' => $division->id, 'join_date' => now()->subDays(10)]);
        $this->createMember(['division_id' => $division->id, 'join_date' => now()->subDays(10)]);
        $this->createMember(['division_id' => $division->id, 'join_date' => now()->subDays(45)]);
        $this->createMember(['division_id' => $division->id, 'join_date' => now()->subDays(75)]);

        $this->actingAs($admin)
            ->get(route('reports.division-turnover'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('reports/turnover')
                ->where('divisions', function ($divisions) use ($division) {
                    $row = collect($divisions)->firstWhere('name', $division->name);

                    return $row['last30'] === 2 && $row['last60'] === 3 && $row['last90'] === 4;
                }));
    }

    private function createRecruitActivities(Division $division, User $officer, int $count, $date = null): void
    {
        $date = $date ?? now();

        for ($i = 0; $i < $count; $i++) {
            $member = $this->createMember(['division_id' => $division->id]);

            Activity::create([
                'name'         => ActivityType::RECRUITED,
                'subject_type' => Member::class,
                'subject_id'   => $member->id,
                'user_id'      => $officer->id,
                'division_id'  => $division->id,
                'created_at'   => $date,
            ]);
        }
    }

    private function createRemovalActivities(Division $division, User $officer, int $count, $date = null): void
    {
        $date = $date ?? now();

        for ($i = 0; $i < $count; $i++) {
            $member = $this->createMember(['division_id' => $division->id]);

            Activity::create([
                'name'         => ActivityType::REMOVED,
                'subject_type' => Member::class,
                'subject_id'   => $member->id,
                'user_id'      => $officer->id,
                'division_id'  => $division->id,
                'created_at'   => $date,
            ]);
        }
    }
}
