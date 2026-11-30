<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RouteCacheTest extends TestCase
{
    protected function tearDown(): void
    {
        Artisan::call('route:clear');

        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[Test]
    public function the_route_cache_keeps_the_image_routes(): void
    {
        Artisan::call('route:cache');

        $cached = file_get_contents($this->app->getCachedRoutesPath());

        $this->assertStringContainsString('members/{identifier}/my-awards-transparent.png', $cached);
        $this->assertStringContainsString('members/{identifier}/my-awards.png', $cached);
        $this->assertStringContainsString('members/{identifier}/my-awards-cluster.png', $cached);
        $this->assertStringContainsString('requests-count.png', $cached);
    }
}
