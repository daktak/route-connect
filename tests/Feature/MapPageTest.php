<?php

namespace Tests\Feature;

use Tests\TestCase;

class MapPageTest extends TestCase
{
    public function test_map_page_can_be_disabled(): void
    {
        config(['maps.enabled' => false]);

        $this->get('/routes/map')->assertNotFound();
    }
}
