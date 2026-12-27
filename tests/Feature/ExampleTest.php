<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertViewIs('backend-redirect');
        $response->assertSee('https://vishuestore.com');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/shop')
            ->assertStatus(200)
            ->assertViewIs('backend-redirect')
            ->assertSee('https://vishuestore.com');
    }
}
