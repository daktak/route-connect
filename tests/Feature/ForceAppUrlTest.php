<?php

namespace Tests\Feature;

use Tests\TestCase;

class ForceAppUrlTest extends TestCase
{
    public function test_intended_url_is_normalized_to_the_configured_app_url(): void
    {
        config([
            'app.force_root_url' => true,
            'app.url' => 'https://domo.ddns.net:8444',
        ]);

        $this->withSession([
            'url.intended' => 'http://domo.ddns.net/rides?status=upcoming',
        ])->get('/login')->assertOk();

        $this->assertSame('https://domo.ddns.net:8444/rides?status=upcoming', session('url.intended'));
    }

    public function test_external_intended_url_is_not_rewritten(): void
    {
        config([
            'app.force_root_url' => true,
            'app.url' => 'https://domo.ddns.net:8444',
        ]);

        $this->withSession([
            'url.intended' => 'https://example.com/external',
        ])->get('/login')->assertOk();

        $this->assertSame('https://example.com/external', session('url.intended'));
    }
}
