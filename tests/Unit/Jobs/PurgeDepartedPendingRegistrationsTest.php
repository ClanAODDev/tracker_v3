<?php

namespace Tests\Unit\Jobs;

use App\Jobs\PurgeDepartedPendingRegistrations;
use App\Models\Division;
use App\Models\DivisionApplication;
use App\Models\User;
use App\Services\AODBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PurgeDepartedPendingRegistrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['aod.bot_api_base_url' => 'https://bot.test/api']);
    }

    private function pending(string $discordId, string $registered = '-2 days'): User
    {
        return User::factory()->pending()->create(['discord_id' => $discordId, 'created_at' => now()->modify($registered)]);
    }

    private function fakeBot(array $statusByDiscordId): void
    {
        Http::fake(function ($request) use ($statusByDiscordId) {
            $status = $statusByDiscordId[basename($request->url())] ?? 200;

            return match ($status) {
                404     => Http::response(['error' => 'Unknown member'], 404),
                200     => Http::response(['id' => basename($request->url())]),
                default => Http::response('error', $status),
            };
        });
    }

    #[Test]
    public function it_removes_only_registrations_whose_user_left_the_server(): void
    {
        $left      = $this->pending('111');
        $stayed    = $this->pending('222');
        $botError  = $this->pending('333');
        $tooRecent = $this->pending('444', '-2 hours');
        $stayed2   = $this->pending('555');
        $stayed3   = $this->pending('666');

        $application = DivisionApplication::create([
            'user_id'     => $left->id,
            'division_id' => Division::factory()->create()->id,
            'responses'   => [],
        ]);

        $this->fakeBot(['111' => 404, '333' => 500, '444' => 404]);
        Log::spy();

        (new PurgeDepartedPendingRegistrations)->handle(app(AODBotService::class));

        $this->assertModelMissing($left);
        $this->assertModelMissing($application);
        $this->assertModelExists($stayed);
        $this->assertModelExists($botError);
        $this->assertModelExists($tooRecent);
        $this->assertModelExists($stayed2);
        $this->assertModelExists($stayed3);

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $context['removed'] === [$left->discord_username] && $context['unchecked'] === 1)->once();
    }

    #[Test]
    public function it_deletes_nothing_when_most_users_look_departed(): void
    {
        $users = collect(['111', '222', '333', '444'])->map(fn (string $id) => $this->pending($id));

        $this->fakeBot(['111' => 404, '222' => 404, '333' => 404]);
        Log::spy();

        (new PurgeDepartedPendingRegistrations)->handle(app(AODBotService::class));

        $users->each(fn (User $user) => $this->assertModelExists($user));
        Log::shouldHaveReceived('warning')->once();
    }

    #[Test]
    public function members_are_never_removed(): void
    {
        $member = User::factory()->create(['discord_id' => '777', 'created_at' => now()->subDays(3)]);

        $this->fakeBot(['777' => 404]);

        (new PurgeDepartedPendingRegistrations)->handle(app(AODBotService::class));

        $this->assertModelExists($member);
    }

    #[Test]
    public function the_bot_check_only_treats_an_unknown_member_as_gone(): void
    {
        Http::fake([
            'bot.test/api/members/1' => Http::response(['id' => '1']),
            'bot.test/api/members/2' => Http::response(['error' => 'Unknown member'], 404),
            'bot.test/api/members/3' => Http::response('Not Found', 404),
            'bot.test/api/members/4' => Http::response('down', 503),
        ]);

        $bot = app(AODBotService::class);

        $this->assertTrue($bot->isInServer('1'));
        $this->assertFalse($bot->isInServer('2'));
        $this->assertNull($bot->isInServer('3'));
        $this->assertNull($bot->isInServer('4'));
    }
}
