<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_cors_preflight_allows_patch_for_storefront_origins(): void
    {
        $origins = [
            'https://vishuestore.com',
            'https://www.vishuestore.com',
            'https://vishuestore.in',
            'https://www.vishuestore.in',
            'http://localhost:3000',
        ];

        foreach ($origins as $origin) {
            foreach (['PATCH', 'DELETE', 'GET'] as $method) {
                $response = $this->withHeaders([
                    'Origin' => $origin,
                    'Access-Control-Request-Method' => $method,
                    'Access-Control-Request-Headers' => 'authorization,content-type,x-haru-session-key,x-xsrf-token',
                ])->options('/api/v1/admin/products/prod-test-123');

                $response->assertStatus(204);
                $response->assertHeader('Access-Control-Allow-Origin', $origin);
                $response->assertHeader('Access-Control-Allow-Credentials', 'true');
                $this->assertStringContainsString($method, (string) $response->headers->get('Access-Control-Allow-Methods'));
            }
        }
    }

    public function test_public_storage_serves_files_without_403_and_blocks_traversal(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/sample.png', 'fake-png-bytes');

        $response = $this->get('/storage/products/sample.png');
        $response->assertStatus(200);
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin');

        $this->get('/storage/products/does-not-exist.png')->assertStatus(404);
        $this->get('/storage/.gitignore')->assertStatus(404);
        $this->get('/storage/../.env')->assertStatus(404);
    }

    public function test_storefront_cross_origin_post_does_not_fail_with_419_csrf(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://vishuestore.com',
            'Referer' => 'https://vishuestore.com/dashboard',
            'Accept' => 'application/json',
        ])->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@vishuestore.in',
            'password' => 'wrong-pass',
        ]);

        // Must reach controller validation/auth (401/422), never 419 CSRF token mismatch
        $this->assertNotEquals(419, $response->getStatusCode());
        $response->assertHeader('Access-Control-Allow-Origin', 'https://vishuestore.com');
    }
}
