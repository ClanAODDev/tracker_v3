<?php

namespace App\Services;

use App\Jobs\SyncDivisionDns;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Throwable;

class CloudflareDnsService
{
    public const PROTECTED_SUBDOMAINS = [
        'www',
        'ps2',           // legacy planetside reference
        'test',          // dev-deployment of website
        'tracker',
        'tracker-dev',
        'vb5',           // upgrade forums environment
        'nextcloud',
        'monitorss',
    ];

    /**
     * Domains do not require CNAMEs
     */
    public const DNS_EXCLUDED_SLUGS = ['floater', 'bluntz-reserves'];

    private const string CNAME_TARGET = 'clanaod.net';

    private const string API_BASE = 'https://api.cloudflare.com/client/v4';

    private readonly ?string $zoneId;

    public ?string $zoneDomain;

    public function __construct()
    {
        $this->zoneId     = config('services.cloudflare.zone_id');
        $this->zoneDomain = config('services.cloudflare.zone_domain');
    }

    public function isConfigured(): bool
    {
        return filled($this->zoneId) && filled($this->zoneDomain);
    }

    public function previewSync(): HtmlString
    {
        try {
            $result   = new SyncDivisionDns(dryRun: true)->handle($this);
            $toCreate = collect($result['created']);
            $toDelete = collect($result['deleted']);

            if ($toCreate->isEmpty() && $toDelete->isEmpty()) {
                return new HtmlString('<p>No changes needed — DNS is already in sync.</p>');
            }

            $fqdn = fn (string $s) => "{$s}.{$this->zoneDomain}";
            $list = fn ($items) => '<ul style="margin:.25rem 0 0 1rem">'
                . $items->map(fn ($s) => '<li>' . e($fqdn($s)) . '</li>')->join('')
                . '</ul>';

            $lines = [];
            if ($toCreate->isNotEmpty()) {
                $lines[] = '<strong>Would create:</strong>' . $list($toCreate);
            }
            if ($toDelete->isNotEmpty()) {
                $lines[] = '<strong>Would delete:</strong>' . $list($toDelete);
            }

            return new HtmlString(implode('', $lines));
        } catch (Throwable $e) {
            return new HtmlString('Unable to fetch current DNS records: ' . e($e->getMessage()));
        }
    }

    public function listCnames(): Collection
    {
        $records = [];
        $page    = 1;

        do {
            $response = $this->http()
                ->get(self::API_BASE . "/zones/{$this->zoneId}/dns_records", [
                    'type'     => 'CNAME',
                    'per_page' => 100,
                    'page'     => $page,
                ])
                ->throw();

            $body       = $response->json();
            $records    = array_merge($records, $body['result'] ?? []);
            $totalPages = $body['result_info']['total_pages'] ?? 1;
            $page++;
        } while ($page <= $totalPages);

        return collect($records)
            ->filter(fn ($r) => str_ends_with($r['name'], '.' . $this->zoneDomain))
            ->keyBy(fn ($r) => str_replace('.' . $this->zoneDomain, '', $r['name']));
    }

    public function createCname(string $subdomain): void
    {
        $this->http()->post(self::API_BASE . "/zones/{$this->zoneId}/dns_records", [
            'type'    => 'CNAME',
            'name'    => $subdomain . '.' . $this->zoneDomain,
            'content' => self::CNAME_TARGET,
            'proxied' => true,
            'ttl'     => 1,
        ]);
    }

    public function deleteCname(string $recordId): void
    {
        $this->http()->delete(self::API_BASE . "/zones/{$this->zoneId}/dns_records/{$recordId}");
    }

    private function http(): PendingRequest
    {
        $request = Http::withToken(config('services.cloudflare.api_key'));

        // handle IP-restriction with SOCKS5H proxy for local testing
        $proxy = config('services.cloudflare.proxy');
        if ($proxy) {
            $request = $request->withOptions(['proxy' => $proxy]);
        }

        return $request;
    }
}
