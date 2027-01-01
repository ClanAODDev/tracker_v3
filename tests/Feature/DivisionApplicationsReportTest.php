<?php

namespace Tests\Feature;

use App\Enums\ApplicationOutcome;
use App\Models\ArchivedDivisionApplication;
use App\Models\Division;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class DivisionApplicationsReportTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function it_summarizes_only_this_divisions_applications_in_the_date_range(): void
    {
        $division = $this->createActiveDivision();
        $officer  = $this->createOfficer($division);
        $this->archive($division, ApplicationOutcome::Recruited, daysAgo: 10, openDays: 2);
        $this->archive($division, ApplicationOutcome::Expired, daysAgo: 40, openDays: 30);
        $this->archive($division, ApplicationOutcome::Left, daysAgo: 800, openDays: 1);
        $this->archive($this->createActiveDivision(), ApplicationOutcome::Recruited, daysAgo: 10, openDays: 2);

        $this->actingAs($officer)
            ->get(route('division.applications-report', $division))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('division/reports/applications')
                ->where('stats.total', 2)
                ->where('stats.recruited', 1)
                ->where('stats.recruitedPercent', 50)
                ->where('stats.averageDays', 2)
                ->has('series', 12)
                ->has('applications', 2)
                ->where('applications.0.responses.0.label', 'Why join & stay?')
                ->where('applications.0.responses.0.values', ['Friends play']));
    }

    #[Test]
    public function members_who_cannot_recruit_cannot_read_the_report(): void
    {
        $division = $this->createActiveDivision();
        $member   = $this->createMemberWithUser(['division_id' => $division->id]);

        $this->actingAs($member)
            ->get(route('division.applications-report', $division))
            ->assertForbidden();
    }

    private function archive(Division $division, ApplicationOutcome $outcome, int $daysAgo, int $openDays): void
    {
        ArchivedDivisionApplication::create([
            'division_id'  => $division->id,
            'responses'    => [['label' => '<p>Why join &amp; stay?</p>', 'value' => 'Friends play']],
            'outcome'      => $outcome,
            'submitted_at' => now()->subDays($daysAgo),
            'closed_at'    => now()->subDays($daysAgo)->addDays($openDays),
        ]);
    }
}
