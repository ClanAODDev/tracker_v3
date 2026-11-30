<?php

namespace App\Http\Controllers;

use App\AOD\MemberAwardCluster;
use App\AOD\MemberAwardImage;
use App\Models\Member;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class AwardImageController extends Controller
{
    public function awards(string $identifier, MemberAwardImage $service): Response
    {
        return $this->image($identifier, 'member_awards', fn (Member $member) => $service->generateAwardsImagePng($member, withBackground: true));
    }

    public function transparent(string $identifier, MemberAwardImage $service): Response
    {
        return $this->image($identifier, 'member_awards_transparent', fn (Member $member) => $service->generateAwardsImagePng($member, withBackground: false));
    }

    public function cluster(string $identifier, MemberAwardCluster $service): Response
    {
        return $this->image($identifier, 'member_awards_cluster', fn (Member $member) => $service->generateClusterImage($member));
    }

    private function image(string $identifier, string $cachePrefix, callable $generate): Response
    {
        $member = Member::where('clan_id', (int) explode('-', $identifier)[0])->firstOrFail();

        $response = fn () => response($generate($member))->header('Content-Type', 'image/png');

        if (app()->environment('local')) {
            return $response();
        }

        $cacheKey = sprintf('%s_%s_%s', $cachePrefix, $member->id, md5(json_encode(request()->except(['debug']))));

        return Cache::remember($cacheKey, now()->addMinutes(config('aod.awards.cache_minutes', 15)), $response);
    }
}
