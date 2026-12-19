<?php

namespace Tests\Unit\Jobs;

use App\Enums\ForumGroup;
use App\Jobs\AddClanMember;
use App\Jobs\SyncDiscordMember;
use App\Notifications\Channel\NotifyDivisionForumAddFailed;
use App\Notifications\DM\NotifyAdderForumAddFailed;
use App\Services\ForumProcedureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class AddClanMemberTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private ForumProcedureService $procedureService;

    protected function setUp(): void
    {
        parent::setUp();
        config(['aod.token' => 'test-token']);
        $this->procedureService = Mockery::mock(ForumProcedureService::class);
        $this->procedureService->shouldReceive('getUser')->byDefault()->andReturn(null);
        $this->procedureService->shouldReceive('setDiscordInfo')->byDefault()->andReturn((object) ['rows_matched' => 1, 'rows_affected' => 1]);
        $this->procedureService->shouldReceive('setUserDivision')->byDefault()->andReturn(null);
    }

    #[Test]
    public function job_can_be_instantiated()
    {
        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $job = new AddClanMember($member, 12345);

        $this->assertInstanceOf(AddClanMember::class, $job);
    }

    #[Test]
    public function job_calls_forum_service_with_correct_parameters()
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);
        $adminId  = 12345;

        $job = new AddClanMember($member, $adminId);
        $job->handle($this->procedureService);

        Http::assertSent(function ($request) use ($member, $adminId) {
            $url = $request->url();

            return str_contains($url, "aod_userid={$adminId}")
                && str_contains($url, "u={$member->clan_id}")
                && str_contains($url, 'do=addaod');
        });
    }

    #[Test]
    public function job_resends_the_division_by_name_after_adding_the_member(): void
    {
        Http::fake(['*' => Http::response('saved_user_x_successfully', 200)]);
        Bus::fake([SyncDiscordMember::class]);

        $division = $this->createActiveDivision(['name' => 'War & Soul']);
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('setUserDivision')
            ->once()
            ->with($member->clan_id, 'War & Soul')
            ->andReturn(null);

        new AddClanMember($member, 12345)->handle($this->procedureService);
    }

    #[Test]
    public function job_does_not_resend_the_division_when_the_add_fails(): void
    {
        Http::fake(['*' => Http::response('Error: no permission', 403)]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldNotReceive('setUserDivision');

        $this->expectException(\RuntimeException::class);
        new AddClanMember($member, 12345)->handle($this->procedureService);
    }

    #[Test]
    public function job_includes_aod_prefix_in_member_name()
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember([
            'division_id' => $division->id,
            'name'        => 'TestPlayer',
        ]);

        $job = new AddClanMember($member, 12345);
        $job->handle($this->procedureService);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), urlencode('AOD_TestPlayer'));
        });
    }

    #[Test]
    public function job_throws_exception_on_failure()
    {
        Http::fake([
            '*' => Http::response('error_invalid_user', 200),
        ]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $job = new AddClanMember($member, 12345);

        $this->expectException(\RuntimeException::class);
        $job->handle($this->procedureService);
    }

    #[Test]
    public function job_diagnoses_banned_user_on_failure()
    {
        Http::fake([
            '*' => Http::response('error_invalid_user', 200),
        ]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::BANNED->value]);

        $job = new AddClanMember($member, 12345);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('banned');
        $job->handle($this->procedureService);
    }

    #[Test]
    public function job_sets_discord_info_before_adding_member(): void
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember([
            'division_id' => $division->id,
            'discord_id'  => '987654321',
            'discord'     => 'TestUser#1234',
        ]);

        $callOrder = [];

        $this->procedureService->shouldReceive('setDiscordInfo')
            ->once()
            ->with($member->clan_id, '987654321', 'TestUser#1234')
            ->andReturnUsing(function () use (&$callOrder) {
                $callOrder[] = 'setDiscordInfo';
            });

        Http::assertNothingSent();

        $job = new AddClanMember($member, 12345);
        $job->handle($this->procedureService);

        $this->assertContains('setDiscordInfo', $callOrder);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'do=addaod'));
    }

    #[Test]
    public function job_skips_forum_add_when_already_an_aod_member(): void
    {
        Http::fake();
        Bus::fake([SyncDiscordMember::class]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::MEMBER->value]);

        $job = new AddClanMember($member, 12345);
        $job->handle($this->procedureService);

        Http::assertNothingSent();
        Bus::assertDispatched(SyncDiscordMember::class);
    }

    #[Test]
    public function job_skips_forum_add_when_already_a_sergeant(): void
    {
        Http::fake();
        Bus::fake([SyncDiscordMember::class]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::SERGEANT->value]);

        $job = new AddClanMember($member, 12345);
        $job->handle($this->procedureService);

        Http::assertNothingSent();
        Bus::assertDispatched(SyncDiscordMember::class);
    }

    #[Test]
    public function job_adds_member_when_forum_group_is_eligible(): void
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);
        Bus::fake([SyncDiscordMember::class]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::REGISTERED_USER->value]);

        $job = new AddClanMember($member, 12345);
        $job->handle($this->procedureService);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'do=addaod'));
        Bus::assertDispatched(SyncDiscordMember::class);
    }

    #[Test]
    public function job_diagnoses_awaiting_email_on_failure()
    {
        Http::fake([
            '*' => Http::response('error_invalid_user', 200),
        ]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::AWAITING_EMAIL_CONFIRMATION->value]);

        $job = new AddClanMember($member, 12345);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not verified their email');
        $job->handle($this->procedureService);
    }

    #[Test]
    public function a_forum_http_error_is_reported_as_such_instead_of_a_misleading_group_reason(): void
    {
        Http::fake(['*' => Http::response('<html>blocked</html>', 403)]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::AWAITING_MODERATION->value]);

        try {
            new AddClanMember($member, 12345)->handle($this->procedureService);
            $this->fail('Expected a RuntimeException');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 403', $exception->getMessage());
            $this->assertStringNotContainsString('Reason:', $exception->getMessage());
        }
    }

    #[Test]
    public function an_eligible_group_is_not_blamed_when_the_forum_rejects_the_add(): void
    {
        Http::fake(['*' => Http::response('error_invalid_user', 200)]);

        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);

        $this->procedureService->shouldReceive('getUser')
            ->with($member->clan_id)
            ->andReturn((object) ['usergroupid' => ForumGroup::AWAITING_MODERATION->value]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('eligible group');
        new AddClanMember($member, 12345)->handle($this->procedureService);
    }

    #[Test]
    public function the_job_retries_with_backoff(): void
    {
        $member = $this->createMember(['division_id' => $this->createActiveDivision()->id]);
        $job    = new AddClanMember($member, 12345);

        $this->assertSame(4, $job->tries);
        $this->assertNotEmpty($job->backoff());
    }

    #[Test]
    public function final_failure_alerts_the_division_officers(): void
    {
        Notification::fake();
        $division = $this->createActiveDivision();
        $member   = $this->createMember(['division_id' => $division->id]);
        $adder    = $this->createMember(['division_id' => $division->id]);

        new AddClanMember($member, $adder->clan_id)->failed(new \RuntimeException('Failed to add member - HTTP 403'));

        Notification::assertSentTo($division, NotifyDivisionForumAddFailed::class);
    }

    #[Test]
    public function final_failure_without_a_division_alerts_the_person_who_added_them(): void
    {
        Notification::fake();
        $member = $this->createMember(['division_id' => 0]);
        $adder  = $this->createMember(['division_id' => $this->createActiveDivision()->id]);

        new AddClanMember($member, $adder->clan_id)->failed(new \RuntimeException('has no division'));

        Notification::assertSentTo($adder, NotifyAdderForumAddFailed::class);
    }
}
