<?php

namespace Tests\Feature;

use App\AOD\MemberAwardImage;
use App\Models\Member;
use App\Models\MemberAward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesMembers;

class AwardImageRoutesTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    #[RunInSeparateProcess]
    #[Test]
    public function award_image_routes_return_png_images()
    {
        $member = $this->createMember();

        $this->get("/members/{$member->clan_id}/my-awards.png")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get("/members/{$member->clan_id}/my-awards.png?award_count=4")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get("/members/{$member->clan_id}/my-awards-cluster.png")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get("/members/{$member->clan_id}-{$member->name}/my-awards.png")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    #[RunInSeparateProcess]
    #[Test]
    public function member_with_no_awards_returns_default_image()
    {
        $member = $this->createMember();

        $response = $this->get("/members/{$member->clan_id}/my-awards.png");

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $expectedImage = file_get_contents(public_path('images/dynamic-images/bgs/no-awards-base-image.png'));
        $this->assertEquals($expectedImage, $response->getContent());
    }

    #[Test]
    public function award_image_route_returns_a_plain_404_for_nonexistent_member()
    {
        $this->get('/members/999999/my-awards.png')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertContent('Not found');
    }

    private function countRenders(): object
    {
        $renders = new class
        {
            public int $count = 0;
        };

        $this->app->instance(MemberAwardImage::class, new class($renders) extends MemberAwardImage
        {
            public function __construct(private object $renders) {}

            public function generateAwardsImagePng(Member $member, bool $withBackground = false): string
            {
                $this->renders->count++;

                return 'png:' . json_encode(self::requestedOptions());
            }
        });

        return $renders;
    }

    #[Test]
    public function unknown_query_parameters_share_one_cached_image()
    {
        $renders = $this->countRenders();
        $member  = $this->createMember();

        $this->get("/members/{$member->clan_id}/my-awards.png?junk=1")->assertOk();
        $this->get("/members/{$member->clan_id}/my-awards.png?junk=2")->assertOk();
        $this->get("/members/{$member->clan_id}/my-awards.png?award_count=99")->assertOk();
        $this->get("/members/{$member->clan_id}/my-awards.png?award_count=4&junk=3")->assertOk();

        $this->assertSame(2, $renders->count);
    }

    #[Test]
    public function images_can_be_cached_downstream_and_revalidated()
    {
        $this->countRenders();
        $member = $this->createMember();
        $url    = "/members/{$member->clan_id}/my-awards-transparent.png";

        $response = $this->get($url)->assertOk();

        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=900', $response->headers->get('Cache-Control'));
        $this->assertNotEmpty($etag = $response->headers->get('ETag'));

        $this->get($url, ['If-None-Match' => $etag])->assertStatus(304);
    }

    #[Test]
    public function a_new_award_changes_the_image_straight_away()
    {
        $renders = $this->countRenders();
        $member  = $this->createMember();
        $url     = "/members/{$member->clan_id}/my-awards.png";

        $before = $this->get($url)->headers->get('ETag');
        $this->get($url);
        $this->assertSame(1, $renders->count);

        MemberAward::factory()->create(['member_id' => $member->id, 'approved' => true]);

        $after = $this->get($url)->headers->get('ETag');
        $this->assertSame(2, $renders->count);
        $this->assertNotSame($before, $after);
    }

    #[Test]
    public function image_routes_set_no_cookies()
    {
        $this->countRenders();
        $member = $this->createMember();

        $award = $this->get("/members/{$member->clan_id}/my-awards-transparent.png")->assertOk();
        $count = $this->get('/requests-count.png')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->assertSame([], $award->headers->getCookies());
        $this->assertSame([], $count->headers->getCookies());
    }
}
