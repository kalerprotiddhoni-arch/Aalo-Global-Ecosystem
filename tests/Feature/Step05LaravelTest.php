<?php

namespace Tests\Feature;

use Tests\TestCase;

class Step05LaravelTest extends TestCase
{
    public function test_laravel_health_and_pages_directory_boot(): void
    {
        $this->get('/up')->assertStatus(200);
        $this->get('/pages')->assertStatus(200)->assertSee('Business Pages');
    }

    public function test_laravel_step05_api_list_and_auth_guard(): void
    {
        $this->get('/api/v1/business-pages')
            ->assertStatus(200)
            ->assertHeader('X-Request-Id')
            ->assertJson(['ok' => true]);

        $this->post('/api/v1/business-pages', ['name' => 'Unauthorized'])
            ->assertStatus(401)
            ->assertJson(['ok' => false, 'code' => 'UNAUTHORIZED']);
    }
}
