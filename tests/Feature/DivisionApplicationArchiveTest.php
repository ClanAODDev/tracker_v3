<?php

namespace Tests\Feature;

use App\Enums\ApplicationOutcome;
use App\Jobs\PurgeDepartedPendingRegistrations;
use App\Jobs\PurgePendingDiscordRegistrations;
use App\Models\ArchivedDivisionApplication;
use App\Models\DivisionApplication;
use App\Models\User;
use App\Services\AODBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;

class DivisionApplicationArchiveTest extends TestCase
{
    use CreatesDivisions;
    use RefreshDatabase;

    #[Test]
    public function closing_an_application_keeps_the_answers_without_anything_about_the_discord_account(): void
    {
        $application = $this->application(submittedDaysAgo: 3);

        $application->close(ApplicationOutcome::Removed);

        $this->assertModelMissing($application);
        $archived = ArchivedDivisionApplication::sole();
        $this->assertSame([['label' => 'Why join?', 'value' => 'Friends play']], $archived->responses);
        $this->assertSame($application->division_id, $archived->division_id);
        $this->assertSame(ApplicationOutcome::Removed, $archived->outcome);
        $this->assertSame(3, (int) $archived->submitted_at->diffInDays($archived->closed_at));
        $this->assertEqualsCanonicalizing(
            ['id', 'division_id', 'member_id', 'responses', 'outcome', 'submitted_at', 'closed_at'],
            array_keys($archived->getAttributes()),
        );
    }

    #[Test]
    public function answers_to_questions_left_out_of_the_archive_are_not_kept(): void
    {
        $application = $this->application();
        $field       = $application->division->applicationFields()->create(['type' => 'text', 'label' => 'Name', 'skip_archive' => true]);
        $application->update(['responses' => [
            $field->id     => ['label' => 'Name', 'value' => 'Nightowl'],
            $field->id + 1 => ['label' => 'Removed question', 'value' => 'Kestrel', 'skip_archive' => true],
            $field->id + 2 => ['label' => 'Why join?', 'value' => 'Friends play'],
        ]]);

        $application->close(ApplicationOutcome::Removed);

        $this->assertSame([['label' => 'Why join?', 'value' => 'Friends play']], ArchivedDivisionApplication::sole()->responses);
    }

    #[Test]
    public function deleting_the_pending_account_archives_its_application(): void
    {
        $application = $this->application();

        $application->user->delete();

        $this->assertSame(ApplicationOutcome::Removed, ArchivedDivisionApplication::sole()->outcome);
    }

    #[Test]
    public function the_daily_cleanup_archives_expired_applications(): void
    {
        $application = $this->application(submittedDaysAgo: 40);

        (new PurgePendingDiscordRegistrations)->handle();

        $this->assertModelMissing($application);
        $this->assertSame(ApplicationOutcome::Expired, ArchivedDivisionApplication::sole()->outcome);
    }

    #[Test]
    public function a_recent_application_on_a_stale_account_is_archived_before_the_account_is_removed(): void
    {
        $application = $this->application(submittedDaysAgo: 1);
        $application->user->forceFill(['created_at' => now()->subDays(40)])->save();

        (new PurgePendingDiscordRegistrations)->handle();

        $this->assertModelMissing($application->user);
        $this->assertSame(ApplicationOutcome::Expired, ArchivedDivisionApplication::sole()->outcome);
    }

    #[Test]
    public function applicants_who_leave_discord_are_archived_as_left(): void
    {
        $application = $this->application(submittedDaysAgo: 2);
        $application->user->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->mock(AODBotService::class)->shouldReceive('isInServer')->andReturnFalse();

        app()->call([new PurgeDepartedPendingRegistrations, 'handle']);

        $this->assertSame(ApplicationOutcome::Left, ArchivedDivisionApplication::sole()->outcome);
    }

    #[Test]
    public function archived_applications_are_kept_indefinitely_without_a_limit(): void
    {
        config(['aod.application_archive_months' => null]);
        $this->application()->close(ApplicationOutcome::Removed);
        $this->travel(5)->years();

        (new PurgePendingDiscordRegistrations)->handle();

        $this->assertSame(1, ArchivedDivisionApplication::count());
    }

    #[Test]
    public function a_configured_limit_removes_only_archived_applications_older_than_it(): void
    {
        config(['aod.application_archive_months' => '12']);
        $this->application()->close(ApplicationOutcome::Removed);
        $this->travel(13)->months();
        ArchivedDivisionApplication::sole()->replicate()->fill(['closed_at' => now()->subMonths(11)])->save();

        (new PurgePendingDiscordRegistrations)->handle();

        $this->assertTrue(ArchivedDivisionApplication::sole()->closed_at->greaterThan(now()->subMonths(12)));
    }

    private function application(int $submittedDaysAgo = 0): DivisionApplication
    {
        $user = User::factory()->create(['member_id' => null, 'discord_id' => '123456789012345678']);

        return DivisionApplication::factory()->create([
            'user_id'     => $user->id,
            'division_id' => $this->createActiveDivision()->id,
            'responses'   => [7 => ['label' => 'Why join?', 'value' => 'Friends play']],
            'created_at'  => now()->subDays($submittedDaysAgo),
        ]);
    }
}
