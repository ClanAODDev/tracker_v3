<?php

namespace Tests\Feature;

use App\Channels\BotChannel;
use App\Enums\Rank;
use App\Enums\Role;
use App\Filament\Mod\Resources\RankActionResource\Pages\EditRankAction;
use App\Jobs\UpdateRankForMember;
use App\Models\RankAction;
use App\Models\User;
use App\Notifications\Channel\NotifyDivisionFailedPromotionAcceptance;
use App\Notifications\Channel\NotifyDivisionPromotionAcceptanceExpired;
use App\Notifications\DM\NotifyMemberPromotionPendingAcceptance;
use Filament\Facades\Filament;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class PromotionAcceptanceTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private $division;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('mod');
        $this->division = $this->createActiveDivision();
    }

    private function divisionLeader(): User
    {
        $commander = $this->createCommander($this->division);

        return User::factory()->create([
            'member_id' => $commander->id,
            'name'      => $commander->name,
            'role'      => Role::SENIOR_LEADER,
        ]);
    }

    private function approvedPromotion(array $memberAttributes = [], array $actionAttributes = []): RankAction
    {
        $member = $this->createMember(array_merge([
            'rank'        => Rank::PRIVATE,
            'division_id' => $this->division->id,
            'discord_id'  => '123456789012345678',
        ], $memberAttributes));

        return RankAction::factory()->approved()->create(array_merge([
            'member_id' => $member->id,
            'rank'      => Rank::SPECIALIST,
        ], $actionAttributes));
    }

    private function expiredPromotion(array $actionAttributes = []): RankAction
    {
        return $this->approvedPromotion(actionAttributes: array_merge([
            'acceptance_sent_at' => now()->subMinutes(config('aod.rank.promotion_acceptance_mins') + 5),
        ], $actionAttributes));
    }

    #[Test]
    public function sending_the_acceptance_dm_records_when_it_was_sent(): void
    {
        $action = $this->approvedPromotion();

        $payload = (new NotifyMemberPromotionPendingAcceptance($action))->toBot($action->member);

        $this->assertNotEmpty($payload);
        $this->assertNotNull($action->fresh()->acceptance_sent_at);
    }

    #[Test]
    public function a_member_without_discord_alerts_officers_instead_of_failing_silently(): void
    {
        Notification::fake();
        $action = $this->approvedPromotion(['discord_id' => null]);

        $payload = (new NotifyMemberPromotionPendingAcceptance($action))->toBot($action->member);

        $this->assertSame([], $payload);
        $this->assertNull($action->fresh()->acceptance_sent_at);
        Notification::assertSentTo($this->division, NotifyDivisionFailedPromotionAcceptance::class);
    }

    #[Test]
    public function a_failed_dm_alerts_officers_and_clears_the_sent_marker(): void
    {
        Notification::fake();
        $action = $this->approvedPromotion(actionAttributes: ['acceptance_sent_at' => now()]);

        (new NotifyMemberPromotionPendingAcceptance($action))->failed(new \RuntimeException('boom'));

        $this->assertNull($action->fresh()->acceptance_sent_at);
        Notification::assertSentTo($this->division, NotifyDivisionFailedPromotionAcceptance::class);
    }

    #[Test]
    public function an_unknown_discord_member_alerts_officers(): void
    {
        Notification::fake();
        $action = $this->approvedPromotion();

        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new ClientException(
                'Unknown member',
                new Request('POST', 'members/123'),
                new Response(404, [], '{"error":"Unknown member"}')
            ),
        ]))]);

        $notification = new NotifyMemberPromotionPendingAcceptance($action);
        (new BotChannel($client, app(Logger::class)))->send($action->member, $notification);

        Notification::assertSentTo($this->division, NotifyDivisionFailedPromotionAcceptance::class);
    }

    #[Test]
    public function command_notifies_officers_once_for_an_expired_acceptance(): void
    {
        Notification::fake();
        $action = $this->expiredPromotion();

        $this->artisan('tracker:notify-expired-promotions')->assertSuccessful()->expectsOutputToContain('Notified: 1');
        $this->artisan('tracker:notify-expired-promotions')->assertSuccessful()->expectsOutputToContain('Notified: 0');

        Notification::assertSentToTimes($this->division, NotifyDivisionPromotionAcceptanceExpired::class, 1);
        $this->assertNotNull($action->fresh()->acceptance_expiry_notified_at);
    }

    #[Test]
    public function command_ignores_actions_that_are_not_expired_unsent_or_resolved(): void
    {
        Notification::fake();
        $this->approvedPromotion(actionAttributes: ['acceptance_sent_at' => now()->subHour()]);
        $this->approvedPromotion();
        $this->expiredPromotion(['accepted_at' => now()]);
        $this->expiredPromotion(['declined_at' => now()]);
        $this->expiredPromotion(['denied_at' => now()]);

        $this->artisan('tracker:notify-expired-promotions')->assertSuccessful();

        Notification::assertNothingSent();
    }

    #[Test]
    public function requeueing_rearms_the_expiry_alert(): void
    {
        $action = $this->expiredPromotion(['acceptance_expiry_notified_at' => now()]);

        $action->markAcceptanceSent();

        $this->assertNull($action->fresh()->acceptance_expiry_notified_at);
        $this->assertTrue($action->fresh()->acceptance_sent_at->isToday());
    }

    #[Test]
    public function dry_run_sends_nothing_and_leaves_state_untouched(): void
    {
        Notification::fake();
        $action = $this->expiredPromotion();

        $this->artisan('tracker:notify-expired-promotions --dry-run')->assertSuccessful();

        Notification::assertNothingSent();
        $this->assertNull($action->fresh()->acceptance_expiry_notified_at);
    }

    #[Test]
    public function a_division_leader_can_force_accept_an_unanswered_promotion(): void
    {
        Bus::fake([UpdateRankForMember::class]);
        $this->actingAs($this->divisionLeader());
        $action = $this->expiredPromotion();

        Livewire::test(EditRankAction::class, ['record' => $action->getRouteKey()])
            ->assertActionVisible('forceAccept')
            ->callAction('forceAccept')
            ->assertHasNoActionErrors();

        $this->assertNotNull($action->fresh()->accepted_at);
        $this->assertCount(1, $action->fresh()->comments);
        Bus::assertDispatched(UpdateRankForMember::class);
    }

    #[Test]
    public function force_accept_is_not_offered_once_the_member_has_declined(): void
    {
        $this->actingAs($this->divisionLeader());
        $action = $this->expiredPromotion(['declined_at' => now()]);

        Livewire::test(EditRankAction::class, ['record' => $action->getRouteKey()])
            ->assertActionHidden('forceAccept');
    }

    #[Test]
    public function force_accept_is_not_offered_for_an_officer_rank_that_has_not_been_awarded(): void
    {
        $this->actingAs($this->divisionLeader());
        $action = $this->approvedPromotion(actionAttributes: ['rank' => Rank::TRAINER]);

        $this->assertFalse($action->canForceAccept());

        Livewire::test(EditRankAction::class, ['record' => $action->getRouteKey()])
            ->assertActionHidden('forceAccept');
    }

    #[Test]
    public function officer_alerts_point_to_force_accept_and_the_rank_action(): void
    {
        $action = $this->expiredPromotion();
        $action->load('member');

        $expired = json_encode((new NotifyDivisionPromotionAcceptanceExpired($action))->toBot($this->division));
        $failed  = json_encode((new NotifyDivisionFailedPromotionAcceptance($action, 'Some reason.'))->toBot($this->division));

        foreach ([$expired, $failed] as $payload) {
            $this->assertStringContainsString('Force Accept', $payload);
            $this->assertStringContainsString("rank-actions\\/{$action->id}\\/edit", $payload);
        }
    }
}
