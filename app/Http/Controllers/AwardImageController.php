<?php

namespace App\Http\Controllers;

use App\AOD\MemberAwardCluster;
use App\AOD\MemberAwardImage;
use App\Models\Member;
use App\Models\MemberAward;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class AwardImageController extends Controller
{
    private const int BROWSER_CACHE_SECONDS = 900;

    public function awards(Request $request, string $identifier, MemberAwardImage $service): Response
    {
        return $this->image($request, $identifier, 'member_awards', MemberAwardImage::requestedOptions(), fn (Member $member) => $service->generateAwardsImagePng($member, withBackground: true));
    }

    public function transparent(Request $request, string $identifier, MemberAwardImage $service): Response
    {
        return $this->image($request, $identifier, 'member_awards_transparent', MemberAwardImage::requestedOptions(), fn (Member $member) => $service->generateAwardsImagePng($member, withBackground: false));
    }

    public function cluster(Request $request, string $identifier, MemberAwardCluster $service): Response
    {
        return $this->image($request, $identifier, 'member_awards_cluster', [], fn (Member $member) => $service->generateClusterImage($member));
    }

    private function image(Request $request, string $identifier, string $cachePrefix, array $options, callable $generate): Response
    {
        $member = Member::where('clan_id', (int) explode('-', $identifier)[0])->first();

        if (! $member) {
            return response('Not found', 404)->header('Content-Type', 'text/plain');
        }

        $cacheKey = implode('_', [$cachePrefix, $member->id, $this->awardsVersion($member), md5(http_build_query($options))]);

        $png = app()->environment('local')
            ? $generate($member)
            : Cache::remember($cacheKey, now()->addMinutes(config('aod.awards.cache_minutes')), fn () => $generate($member));

        $response = response($png)
            ->header('Content-Type', 'image/png')
            ->setPublic()
            ->setMaxAge(self::BROWSER_CACHE_SECONDS)
            ->setEtag(md5($cacheKey));

        $response->isNotModified($request);

        return $response;
    }

    private function awardsVersion(Member $member): string
    {
        $stats = MemberAward::where('member_id', $member->id)
            ->where('approved', true)
            ->selectRaw('count(*) as total, max(updated_at) as latest')
            ->first();

        return md5("{$stats->total}|{$stats->latest}");
    }
}
