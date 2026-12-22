<?php

namespace App\Services;

use App\Enums\ForumGroup;
use App\Models\Member;
use App\Notifications\Channel\NotifyAdminDuplicateEmailLogin;
use Exception;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Log;
use RuntimeException;

class AODForumService
{
    private const string AGENT = 'AOD Division Tracker';

    private const string DEFAULT_TOKEN_PARAM = 'authcode2';

    private const string INFO_URL = 'https://www.clanaod.net/forums/aodinfo.php';

    private const string MODCP_URL = 'https://www.clanaod.net/forums/modcp/aodmember.php';

    private const string SUCCESS = 'saved_user_x_successfully';

    const REMOVE_FROM_AOD = 'remaod';

    const ADD_TO_AOD = 'addaod';

    const CREATE_USER = 'newuser';

    public const string TRANSPORT_ERROR = 'Error: forum request failed';

    public static function isTransportError(string $message): bool
    {
        return str_contains($message, self::TRANSPORT_ERROR);
    }

    public static function request(string $url, array $options = []): array|string
    {
        $tokenParam = $options['_token_param'] ?? self::DEFAULT_TOKEN_PARAM;
        unset($options['_token_param']);

        $params = array_merge($options, [
            $tokenParam => self::generateToken(),
        ]);

        try {
            $resp = Http::withUserAgent(self::AGENT)
                ->timeout(config('aod.external_request.timeout'))
                ->connectTimeout(config('aod.external_request.connect_timeout'))
                ->retry(config('aod.external_request.retry_times'), config('aod.external_request.retry_delay_ms'))
                ->get($url, $params);

            $last = strip_tags($resp->body())
                |> (fn (string $text) => preg_replace('/\s+/', ' ', $text))
                |> trim(...)
                |> (fn (string $text) => explode(' ', $text))
                |> array_last(...);

        } catch (Exception $e) {
            $status = $e instanceof RequestException ? $e->response->status() : null;

            Log::error('Forum request failed', [
                'url'    => $url,
                'action' => $options['do'] ?? null,
                'status' => $status,
                'error'  => $status ? "HTTP {$status}" : $e->getMessage(),
            ]);

            return self::TRANSPORT_ERROR . ($status ? " (HTTP {$status})" : '');
        }

        $json = $resp->json();

        return $json ?? $last;
    }

    /**
     * Adds a forum account to AOD (ForumGroup::MEMBER)
     */
    public static function addForumMember(
        int $impersonatingMemberId,
        int $memberIdBeingAdded,
        string $rank,
        string $name,
        string $division
    ): array|string {
        $response = self::request(self::MODCP_URL, [
            '_token_param' => 'authcode',
            'aod_userid'   => $impersonatingMemberId,
            'do'           => self::ADD_TO_AOD,
            'aodname'      => $name,
            'rank'         => $rank,
            'division'     => $division,
            'u'            => $memberIdBeingAdded,
        ]);

        if (! is_string($response) || ! str_contains($response, self::SUCCESS)) {
            throw new RuntimeException("Failed to add member to AOD - $name - $response");
        }

        return true;
    }

    /**
     * Removes a forum account from AOD
     */
    public static function removeForumMember(
        int $memberIdBeingRemoved,
        int $impersonatingMemberId,
    ): array|string {
        $response = self::request(self::MODCP_URL, [
            '_token_param' => 'authcode',
            'aod_userid'   => $impersonatingMemberId,
            'do'           => self::REMOVE_FROM_AOD,
            'u'            => $memberIdBeingRemoved,
        ]);

        if (! is_string($response) || ! str_contains($response, self::SUCCESS)) {
            throw new RuntimeException("Failed to remove member $memberIdBeingRemoved - $response");
        }

        return true;
    }

    /**
     * Creates a new forum account
     */
    public static function createForumAccount(
        int $impersonatingMemberId,
        string $username,
        string $email,
        string $dateOfBirth,
        string $password,
        string $discordId,
        ForumGroup $forumGroup = ForumGroup::AWAITING_MODERATION,
    ): array {
        $response = self::postRequest(self::MODCP_URL, [
            'aod_userid'  => $impersonatingMemberId,
            'do'          => self::CREATE_USER,
            'username'    => $username,
            'email'       => $email,
            'dob'         => $dateOfBirth,
            'password'    => $password,
            'discord_id'  => $discordId,
            'usergroupid' => $forumGroup->value,
        ]);

        if (is_string($response) && str_contains($response, 'saved_user') && str_contains($response, 'successfully')) {
            return ['success' => true];
        }

        $error = match (true) {
            is_string($response)      => $response,
            isset($response['error']) => (string) $response['error'],
            default                   => 'Unknown error',
        };

        if (str_contains($error, 'invalid_user_specified')) {
            $error = "Forum rejected the request (invalid_user_specified). The username '{$username}' may already be taken, or the impersonating user ({$impersonatingMemberId}) may be invalid.";
        }

        return [
            'success' => false,
            'error'   => $error,
        ];
    }

    public static function postRequest(string $url, array $options = []): array|string
    {
        $params = array_merge($options, [
            'authcode' => self::generateToken(),
        ]);

        try {
            $resp = Http::withUserAgent(self::AGENT)
                ->timeout(config('aod.external_request.timeout'))
                ->connectTimeout(config('aod.external_request.connect_timeout'))
                ->retry(config('aod.external_request.retry_times'), config('aod.external_request.retry_delay_ms'))
                ->asForm()
                ->post($url, $params);

            $json = $resp->json();

            if ($json !== null) {
                return $json;
            }

            $clean = strip_tags($resp->body());
            $clean = preg_replace('/\s+/', ' ', $clean);

            return trim($clean);
        } catch (Exception $e) {
            $error = $e instanceof RequestException
                ? self::forumErrorText($e->response->body(), $e->response->status())
                : $e->getMessage();

            Log::error('Forum POST request failed', [
                'url'    => $url,
                'action' => $options['do'] ?? null,
                'error'  => $error,
            ]);

            return ['error' => $error];
        }
    }

    private static function forumErrorText(string $body, int $status): string
    {
        $text = preg_replace('#<(style|script)\b.*?</\1>#is', ' ', $body)
            |> strip_tags(...)
            |> html_entity_decode(...)
            |> (fn (string $text) => preg_replace('/\s+/', ' ', $text))
            |> trim(...);

        return sprintf('HTTP %d: %s', $status, mb_substr($text, 0, 300));
    }

    public static function fetchInfo(array $params = []): array|string
    {
        return self::request(self::INFO_URL, $params);
    }

    public function authenticate(string $username, #[\SensitiveParameter] string $password): ?array
    {
        $member = app(ForumProcedureService::class)->checkUser($username, $password);

        if (! $member || ! ($member->valid ?? false)) {
            return null;
        }

        return [
            'clan_id' => (int) $member->userid,
            'email'   => $member->email,
            'roles'   => array_merge(
                array_map(intval(...), explode(',', $member->membergroupids)),
                [(int) $member->usergroupid]
            ),
        ];
    }

    /**
     * Resolve a login identifier (forum username or email) to a forum username.
     *
     * Returns null when the identifier matches no account, or when an email
     * matches more than one forum account (logged for review).
     */
    public function resolveLoginUsername(string $identifier, ?string $ip = null): ?string
    {
        $identifier = trim($identifier);

        if (! filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return $identifier;
        }

        try {
            $results = DB::connection('aod_forums')
                ->select('CALL get_user_by_email(:email)', ['email' => $identifier]);
        } catch (Exception $exception) {
            Log::error('resolveLoginUsername failed: ' . $exception->getMessage());

            return null;
        }

        if (count($results) > 1) {
            $emailHash = hash('sha256', strtolower($identifier));

            Log::warning('Forum login rejected: email matches multiple forum accounts', [
                'email_hash'  => $emailHash,
                'match_count' => count($results),
            ]);

            $this->alertDuplicateEmailLogin($emailHash, $results, $ip);

            return null;
        }

        return $results === [] ? null : $results[0]->username;
    }

    /**
     * Alert the admin channel once per email per hour so repeated attempts don't flood Discord.
     */
    private function alertDuplicateEmailLogin(string $emailHash, array $results, ?string $ip): void
    {
        if (! Cache::add('forum-duplicate-email-alert:' . $emailHash, true, now()->addHour())) {
            return;
        }

        Notification::route('admin', config('aod.msgt-channel'))
            ->notify(new NotifyAdminDuplicateEmailLogin(
                array_map(fn ($row) => $row->username, $results),
                $ip,
            ));
    }

    public function getUserByEmail(string $email): ?object
    {
        try {
            $results = DB::connection('aod_forums')
                ->select('CALL get_user_by_email(:email)', ['email' => $email]);
        } catch (Exception $exception) {
            Log::error('getUserByEmail failed: ' . $exception->getMessage());

            return null;
        }

        return array_first($results);
    }

    public function userExists(string $username, int $adminUserId): bool
    {
        try {
            $results = DB::connection('aod_forums')
                ->select('CALL user_exists(:user_name, :user_id)', [
                    'user_name' => $username,
                    'user_id'   => $adminUserId,
                ]);
        } catch (Exception $exception) {
            Log::error('userExists check failed: ' . $exception->getMessage());

            return false;
        }

        return ! empty($results);
    }

    public static function removalBlocker(Member $member): ?string
    {
        if (! Member::isValidForumName($member->name)) {
            return 'The username contains characters the forum stores as HTML entities (e.g. &lt; &gt; &amp;), so the forum rejects the removal. Manual intervention required.';
        }

        if (self::hasForumUsernameConflict($member->clan_id, $member->name)) {
            return "The username '{$member->name}' is already in use by a different forum account. Manual intervention required.";
        }

        return null;
    }

    public static function hasForumUsernameConflict(int $clanId, string $name): bool
    {
        return (new self)->userExists($name, $clanId);
    }

    private static function generateToken(): string
    {
        $currentMinute = (int) floor(time() / 60) * 60;

        return hash_hmac('sha256', (string) $currentMinute, config('aod.token'));
    }
}
