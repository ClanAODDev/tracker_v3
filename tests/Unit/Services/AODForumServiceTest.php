<?php

namespace Tests\Unit\Services;

use App\Services\AODForumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class AODForumServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['aod.token' => 'test-token']);
    }

    #[Test]
    public function request_makes_http_get_with_auth_token()
    {
        Http::fake([
            '*' => Http::response('success', 200),
        ]);

        AODForumService::request('https://example.com/test');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'authcode2=');
        });
    }

    #[Test]
    public function request_uses_custom_token_param()
    {
        Http::fake([
            '*' => Http::response('success', 200),
        ]);

        AODForumService::request('https://example.com/test', ['_token_param' => 'custom_auth']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'custom_auth=');
        });
    }

    #[Test]
    public function request_returns_json_when_response_is_json()
    {
        Http::fake([
            '*' => Http::response(['status' => 'ok', 'data' => 'test'], 200),
        ]);

        $result = AODForumService::request('https://example.com/test');

        $this->assertIsArray($result);
        $this->assertEquals('ok', $result['status']);
    }

    #[Test]
    public function request_returns_last_word_when_response_is_not_json()
    {
        Http::fake([
            '*' => Http::response('<html>Some text result</html>', 200),
        ]);

        $result = AODForumService::request('https://example.com/test');

        $this->assertEquals('result', $result);
    }

    #[Test]
    public function request_returns_error_message_on_exception()
    {
        Http::fake([
            '*' => Http::response('', 500),
        ]);

        Http::fake(function () {
            throw new \Exception('Connection failed');
        });

        $result = AODForumService::request('https://example.com/test');

        $this->assertEquals('Error: forum request failed', $result);
    }

    #[Test]
    public function request_reports_the_http_status_when_the_forum_rejects_the_request()
    {
        Http::fake(['*' => Http::response('<html>blocked</html>', 403)]);

        $result = AODForumService::request('https://example.com/test');

        $this->assertEquals('Error: forum request failed (HTTP 403)', $result);
        $this->assertTrue(AODForumService::isTransportError($result));
    }

    #[Test]
    public function add_forum_member_sends_correct_parameters()
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        AODForumService::addForumMember(
            impersonatingMemberId: 12345,
            memberIdBeingAdded: 67890,
            rank: 'PFC',
            name: 'TestMember',
            division: 'Test Division'
        );

        Http::assertSent(function ($request) {
            $url = $request->url();

            return str_contains($url, 'aod_userid=12345')
                && str_contains($url, 'do=addaod')
                && str_contains($url, 'aodname=TestMember')
                && str_contains($url, 'rank=PFC')
                && str_contains($url, 'division=Test')
                && str_contains($url, 'u=67890');
        });
    }

    #[Test]
    public function add_forum_member_does_not_throw_on_success()
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        $result = AODForumService::addForumMember(12345, 67890, 'PFC', 'TestMember', 'Test');

        $this->assertNotNull($result);
    }

    #[Test]
    public function add_forum_member_throws_exception_on_failure()
    {
        Http::fake([
            '*' => Http::response('error_invalid_user', 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to add member to AOD - TestMember');

        AODForumService::addForumMember(12345, 67890, 'PFC', 'TestMember', 'Test');
    }

    #[Test]
    public function remove_forum_member_sends_correct_parameters()
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        AODForumService::removeForumMember(
            memberIdBeingRemoved: 67890,
            impersonatingMemberId: 12345
        );

        Http::assertSent(function ($request) {
            $url = $request->url();

            return str_contains($url, 'aod_userid=12345')
                && str_contains($url, 'do=remaod')
                && str_contains($url, 'u=67890');
        });
    }

    #[Test]
    public function remove_forum_member_does_not_throw_on_success()
    {
        Http::fake([
            '*' => Http::response('saved_user_x_successfully', 200),
        ]);

        $result = AODForumService::removeForumMember(67890, 12345);

        $this->assertNotNull($result);
    }

    #[Test]
    public function remove_forum_member_throws_exception_on_failure()
    {
        Http::fake([
            '*' => Http::response('error_user_not_found', 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to remove member 67890');

        AODForumService::removeForumMember(67890, 12345);
    }

    #[Test]
    public function fetch_info_calls_info_url()
    {
        Http::fake([
            'https://www.clanaod.net/forums/aodinfo.php*' => Http::response(['status' => 'ok'], 200),
        ]);

        $result = AODForumService::fetchInfo(['user' => 123]);

        $this->assertIsArray($result);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'aodinfo.php');
        });
    }

    #[Test]
    public function fetch_info_passes_params()
    {
        Http::fake([
            '*' => Http::response(['name' => 'TestUser'], 200),
        ]);

        AODForumService::fetchInfo(['user_id' => 12345, 'include_ranks' => true]);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'user_id=12345')
                && str_contains($request->url(), 'include_ranks=1');
        });
    }

    #[Test]
    public function create_forum_account_returns_the_forums_own_error_text()
    {
        Http::fake(['*' => Http::response(
            '<html><head><style>body{color:red}</style></head><body><h1>Error</h1><p>The username you entered is too short.</p></body></html>',
            400
        )]);

        $result = AODForumService::createForumAccount(
            impersonatingMemberId: 12345,
            username: 'Ryn',
            email: 'ryn@example.com',
            dateOfBirth: '2000-01-15',
            password: 'password123',
            discordId: '123456789',
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('HTTP 400', $result['error']);
        $this->assertStringContainsString('The username you entered is too short.', $result['error']);
        $this->assertStringNotContainsString('color:red', $result['error']);
    }
}
