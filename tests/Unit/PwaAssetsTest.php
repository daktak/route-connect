<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PwaAssetsTest extends TestCase
{
    private function publicPath(string $path = ''): string
    {
        $base = dirname(__DIR__, 2).'/public';

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    public function test_manifest_exists_and_is_valid(): void
    {
        $path = $this->publicPath('manifest.webmanifest');
        $this->assertFileExists($path);

        $manifest = json_decode(file_get_contents($path), true);
        $this->assertIsArray($manifest);
        $this->assertSame('Route Connect', $manifest['name'] ?? null);
        $this->assertSame('Route Connect', $manifest['short_name'] ?? null);
        $this->assertSame('./', $manifest['start_url'] ?? null);
        $this->assertSame('./', $manifest['scope'] ?? null);
        $this->assertSame('standalone', $manifest['display'] ?? null);
        $this->assertNotEmpty($manifest['icons'] ?? null);
    }

    public function test_manifest_icons_exist(): void
    {
        $manifest = json_decode(file_get_contents($this->publicPath('manifest.webmanifest')), true);

        foreach ($manifest['icons'] as $icon) {
            $this->assertArrayHasKey('src', $icon);
            $this->assertArrayHasKey('sizes', $icon);
            $this->assertArrayHasKey('type', $icon);
            $this->assertFileExists($this->publicPath($icon['src']));
        }

        $purposes = array_column($manifest['icons'], 'purpose');
        $this->assertContains('any', $purposes);
        $this->assertContains('maskable', $purposes);
    }

    public function test_pwa_support_files_exist(): void
    {
        $this->assertFileExists($this->publicPath('sw.js'));
        $this->assertFileExists($this->publicPath('offline.html'));
        $this->assertFileExists($this->publicPath('favicon.ico'));
        $this->assertFileExists($this->publicPath('icons/apple-touch-icon.png'));
    }

    public function test_service_worker_contains_expected_strategy(): void
    {
        $sw = file_get_contents($this->publicPath('sw.js'));

        $this->assertMatchesRegularExpression("/const CACHE_VERSION = 'route-connect-v\\d+';/", $sw);
        $this->assertStringContainsString("self.addEventListener('install'", $sw);
        $this->assertStringContainsString("self.addEventListener('activate'", $sw);
        $this->assertStringContainsString("self.addEventListener('fetch'", $sw);
        $this->assertStringContainsString("request.mode === 'navigate'", $sw);
        $this->assertStringContainsString('offline.html', $sw);
    }
}
