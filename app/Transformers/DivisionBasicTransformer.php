<?php

namespace App\Transformers;

use App\Services\AwardCatalogService;
use Illuminate\Support\Arr;

class DivisionBasicTransformer extends Transformer
{
    public function __construct(private readonly MemberBasicTransformer $memberTransformer) {}

    public function transform($item): array
    {
        $data = [
            'guid'             => $item->guid,
            'name'             => $item->name,
            'slug'             => $item->slug,
            'abbreviation'     => $item->abbreviation,
            'forum_app_id'     => $item->forum_app_id,
            'members_count'    => $item->members_count,
            'show_on_site'     => $item->show_on_site,
            'officer_channel'  => $item->settings()->get('officer_channel', null),
            'member_channel'   => $item->settings()->get('member_channel', null),
            'division_channel' => $item->division_channel,
            'icon'             => $item->getLogoPath(),
            // leadership is exposed at the base division:read ability, but Discord IDs
            // are meant to require division:read-advanced, so they're stripped here
            // unless the current token holds that ability.
            'leadership' => $this->withLeadershipDiscordIds(
                $this->memberTransformer->transformCollection($item->leaders()->get()->all())
            ),
        ];

        if (request()->has('include-settings')) {
            $data['settings'] = $item->settings()->only($item->exposedSettings);
        }

        if (request()->has('include-site')) {
            $data['site_content']        = $item->site_content;
            $data['hero_image']          = $item->hero_image ? asset('storage/' . $item->hero_image) : null;
            $data['hero_image_position'] = $item->hero_image ? $item->hero_image_position : null;
        }

        if (request()->has('include-screenshots')) {
            $screenshots         = $item->screenshots ?? [];
            $data['screenshots'] = array_map(function ($screenshot) {
                if (is_string($screenshot)) {
                    return ['url' => asset('storage/' . $screenshot), 'caption' => null];
                }

                return [
                    'url'     => isset($screenshot['image']) ? asset('storage/' . $screenshot['image']) : ($screenshot['url'] ?? null),
                    'caption' => $screenshot['caption'] ?? null,
                ];
            }, $screenshots);
        }

        if (request()->has('include-awards')) {
            $data['awards'] = app(AwardCatalogService::class)->forSite($item);
        }

        return $data;
    }

    private function withLeadershipDiscordIds(array $leadership): array
    {
        if (request()->user()?->tokenCan('division:read-advanced')) {
            return $leadership;
        }

        return array_map(
            fn (array $member) => Arr::except($member, ['discord_id']),
            $leadership
        );
    }
}
