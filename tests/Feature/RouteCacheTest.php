<?php

namespace Tests\Feature;

use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RouteCacheTest extends TestCase
{
    private string $cachePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cachePath = sys_get_temp_dir() . '/routes-' . uniqid('', true) . '.php';

        Env::getRepository()->set('APP_ROUTES_CACHE', $this->cachePath);
    }

    protected function tearDown(): void
    {
        Env::getRepository()->clear('APP_ROUTES_CACHE');

        if (is_file($this->cachePath)) {
            unlink($this->cachePath);
        }

        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[Test]
    public function the_route_cache_keeps_the_image_routes(): void
    {
        Artisan::call('route:cache');

        $this->assertFileExists($this->cachePath);
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/routes-v7.php'));

        $cached = file_get_contents($this->cachePath);

        $this->assertStringContainsString('members/{identifier}/my-awards-transparent.png', $cached);
        $this->assertStringContainsString('members/{identifier}/my-awards.png', $cached);
        $this->assertStringContainsString('members/{identifier}/my-awards-cluster.png', $cached);
    }
}
