<?php

namespace Tests\Unit;

use App\Models\Member;
use App\Models\RankAction;
use App\Notifications\DM\NotifyMemberOfficerPromotionPendingAcceptance;
use App\Notifications\DM\NotifyMemberPromotionPendingAcceptance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PromotionPendingAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private function description(string $notification): string
    {
        $member = Member::factory()->create(['discord_id' => '123456789012345678']);
        $action = RankAction::factory()->create(['member_id' => $member->id]);

        $message = new $notification($action)->toBot($member);

        $this->assertSame('members/123456789012345678', $message['api_uri']);

        return $message['body']['embeds'][0]['description'];
    }

    #[Test]
    public function the_promotion_dms_survive_being_queued(): void
    {
        foreach ([NotifyMemberPromotionPendingAcceptance::class, NotifyMemberOfficerPromotionPendingAcceptance::class] as $notification) {
            $member = Member::factory()->create(['discord_id' => '123456789012345678']);
            $action = RankAction::factory()->create(['member_id' => $member->id]);

            $queued = unserialize(serialize(new $notification($action)));

            $this->assertSame('members/123456789012345678', $queued->toBot($member)['api_uri']);
        }
    }

    #[Test]
    public function the_standard_promotion_dm_congratulates_the_member(): void
    {
        $text = $this->description(NotifyMemberPromotionPendingAcceptance::class);

        $this->assertStringStartsWith("**Congratulations!** You have received a promotion! Visit the following URL to accept or decline this promotion!\r\n\r\n[View Promotion](", $text);
        $this->assertStringContainsString('/promotion/', $text);
    }

    #[Test]
    public function the_officer_promotion_dm_uses_its_own_greeting(): void
    {
        $text = $this->description(NotifyMemberOfficerPromotionPendingAcceptance::class);

        $this->assertStringStartsWith("**Congratulations on your promotion!**! Visit the following URL to accept or decline this promotion!\r\n\r\n[View Promotion](", $text);
    }
}
