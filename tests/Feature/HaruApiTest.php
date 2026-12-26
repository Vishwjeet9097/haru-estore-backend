<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HaruApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedSampleProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'external_id' => 'prod-test-cal',
            'slug' => 'test-2027-calendar',
            'title' => '2027 Test Calendar',
            'subtitle' => 'Printable 14-page calendar',
            'category' => 'calendars-2027',
            'price' => 300,
            'format' => 'PDF (A4 + US Letter)',
            'file_size' => '2.5 MB',
            'pages' => 14,
            'language' => 'English',
            'licence' => 'Personal Use',
            'image_url' => '/assets/brand/haru-logo-horizontal.png',
            'pdf_filename' => 'test-2027-calendar.pdf',
            'has_real_pdf' => true,
            'publish_status' => 'published',
            'art' => 'calendar-desk',
            'accent_bg' => 'bg-[#F3DFD6]',
            'description' => 'Full test description',
            'active' => true,
        ], $overrides));
    }

    public function test_public_catalog_and_seo_routes_work(): void
    {
        $this->seedSampleProduct();

        $this->getJson('/api/v1/catalog')
            ->assertOk()
            ->assertJsonStructure(['products', 'categories', 'posts', 'faqs', 'coupons', 'settings']);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('/product/test-2027-calendar');

        $this->get('/robots.txt')
            ->assertOk();

        $this->get('/product/test-2027-calendar')
            ->assertOk()
            ->assertSee('2027 Test Calendar')
            ->assertSee('application/ld+json');
    }

    public function test_admin_endpoints_reject_unauthenticated_and_non_admin_users(): void
    {
        $this->getJson('/api/v1/admin/overview')->assertStatus(401);
        $this->postJson('/api/v1/admin/products', ['title' => 'X'])->assertStatus(401);

        $customer = User::create([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => bcrypt('secret123'),
            'role' => 'customer',
            'age_confirmed_18_plus' => true,
        ]);

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/overview')
            ->assertStatus(403);
    }

    public function test_admin_setup_locks_after_first_admin_and_enforces_publish_gate(): void
    {
        $this->postJson('/api/v1/auth/admin/setup', [
            'email' => 'owner@harupaper.in',
            'password' => 'StrongPass123!',
        ])->assertOk();

        $this->postJson('/api/v1/auth/admin/setup', [
            'email' => 'hacker@example.com',
            'password' => 'HackPass123!',
        ])->assertStatus(409);

        // Publish gate: missing PDF/cover/price=0 must fail with 422
        $this->postJson('/api/v1/admin/products', [
            'title' => 'Incomplete Product',
            'category' => 'planners',
            'price' => 0,
            'publishStatus' => 'published',
        ])->assertStatus(422);

        // Magic-byte check: fake PDF upload must fail with 422
        Storage::fake('local');
        $fakePdf = UploadedFile::fake()->createWithContent('evil.pdf', 'not-a-real-pdf-header');
        $this->postJson('/api/v1/admin/uploads', [
            'kind' => 'pdf',
            'slot' => 'pdf',
            'file' => $fakePdf,
        ])->assertStatus(422);
    }

    public function test_checkout_calculates_server_prices_and_protects_signed_downloads(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('pdfs/test-2027-calendar.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");

        $product = $this->seedSampleProduct();
        Coupon::create([
            'code' => 'HARU10',
            'discount_percent' => 10,
            'min_order' => 200,
            'description' => '10% off',
            'active' => true,
        ]);

        $buyer = User::create([
            'name' => 'Ananya',
            'email' => 'ananya@example.com',
            'password' => bcrypt('password123'),
            'role' => 'customer',
            'age_confirmed_18_plus' => true,
        ]);

        $otherUser = User::create([
            'name' => 'Other',
            'email' => 'other@example.com',
            'password' => bcrypt('password123'),
            'role' => 'customer',
            'age_confirmed_18_plus' => true,
        ]);

        $checkout = $this->actingAs($buyer)->postJson('/api/v1/orders/checkout', [
            'items' => [['productId' => $product->external_id]],
            'couponCode' => 'HARU10',
            'wantGst' => true,
            'gstin' => '29AABCH1234F1Z5',
            'companyName' => 'Studio',
            'billingState' => 'Karnataka',
            'customerName' => 'Ananya',
            'ageConfirmed18Plus' => true,
            'paymentMethod' => 'upi',
        ])->assertStatus(201);

        $orderId = $checkout->json('order.id');
        // 300 - 10% (30) = 270; + 18% GST (49) = 319
        $this->assertEquals(300, $checkout->json('order.subtotal'));
        $this->assertEquals(30, $checkout->json('order.discount'));
        $this->assertEquals(49, $checkout->json('order.gstAmount'));
        $this->assertEquals(319, $checkout->json('order.total'));

        $paid = $this->actingAs($buyer)->postJson("/api/v1/orders/{$orderId}/verify-payment", [
            'outcome' => 'success',
        ])->assertOk();

        $token = $paid->json('order.downloads.0.token');
        $this->assertNotEmpty($token);

        // Other user cannot download
        $this->actingAs($otherUser)->get("/api/v1/downloads/{$token}")->assertStatus(403);

        // Owner can download
        $this->actingAs($buyer)->get("/api/v1/downloads/{$token}")->assertOk();
    }

    public function test_encrypted_login_and_sanctum_bearer_token_work(): void
    {
        $pubRes = $this->getJson('/api/v1/auth/public-key')->assertOk();
        $publicPem = $pubRes->json('publicKey');
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $publicPem);

        User::create([
            'name' => 'Encrypted User',
            'email' => 'crypto@example.com',
            'password' => bcrypt('SecretPass99!'),
            'role' => 'customer',
            'age_confirmed_18_plus' => true,
        ]);

        $aesKey = random_bytes(32);
        $iv = random_bytes(12);
        $tag = '';
        $plaintext = json_encode([
            'email' => 'crypto@example.com',
            'password' => 'SecretPass99!',
        ]);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $aesKey, OPENSSL_RAW_DATA, $iv, $tag);
        $encryptedKey = '';
        openssl_public_encrypt($aesKey, $encryptedKey, $publicPem, OPENSSL_PKCS1_OAEP_PADDING);

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'encryptedPayload' => [
                'encryptedKey' => base64_encode($encryptedKey),
                'iv' => base64_encode($iv),
                'ciphertext' => base64_encode($ciphertext . $tag),
            ],
        ])->assertOk();

        // Response itself must be encrypted (no plaintext token/user in wire JSON)
        $this->assertArrayHasKey('encryptedResponse', $loginRes->json());
        $this->assertArrayNotHasKey('token', $loginRes->json());

        $crypto = app(\App\Services\PayloadCryptoService::class);
        $decryptedLogin = json_decode(
            $crypto->decryptWithAesKey(
                $aesKey,
                $loginRes->json('encryptedResponse.iv'),
                $loginRes->json('encryptedResponse.ciphertext')
            ),
            true
        );

        $token = $decryptedLogin['token'] ?? '';
        $this->assertNotEmpty($token);

        $meRes = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'X-Haru-Session-Key' => base64_encode($encryptedKey),
        ])->getJson('/api/v1/auth/me')->assertOk();

        $this->assertArrayHasKey('encryptedResponse', $meRes->json());
        $decryptedMe = json_decode(
            $crypto->decryptWithAesKey(
                $aesKey,
                $meRes->json('encryptedResponse.iv'),
                $meRes->json('encryptedResponse.ciphertext')
            ),
            true
        );
        $this->assertEquals('crypto@example.com', $decryptedMe['user']['email']);

        // Also verify all checkout-related endpoints return encryptedResponse when X-Haru-Session-Key is sent
        $product = $this->seedSampleProduct();
        Coupon::create([
            'code' => 'HARU10',
            'discount_percent' => 10,
            'min_order' => 200,
            'description' => '10% off',
            'active' => true,
        ]);

        $payCfgRes = $this->withHeaders(['X-Haru-Session-Key' => base64_encode($encryptedKey)])
            ->getJson('/api/v1/payments/config')
            ->assertOk();
        $this->assertArrayHasKey('encryptedResponse', $payCfgRes->json());
        $this->assertArrayNotHasKey('mode', $payCfgRes->json());

        $couponPlain = json_encode(['code' => 'HARU10', 'subtotal' => 300]);
        $cTag = '';
        $cIv = random_bytes(12);
        $cCipher = openssl_encrypt($couponPlain, 'aes-256-gcm', $aesKey, OPENSSL_RAW_DATA, $cIv, $cTag);
        $couponRes = $this->withHeaders(['X-Haru-Session-Key' => base64_encode($encryptedKey)])
            ->postJson('/api/v1/coupons/validate', [
                'encryptedPayload' => [
                    'encryptedKey' => base64_encode($encryptedKey),
                    'iv' => base64_encode($cIv),
                    'ciphertext' => base64_encode($cCipher . $cTag),
                ],
            ])->assertOk();
        $this->assertArrayHasKey('encryptedResponse', $couponRes->json());
        $this->assertArrayNotHasKey('coupon', $couponRes->json());

        $chkPlain = json_encode([
            'items' => [['productId' => $product->external_id]],
            'couponCode' => 'HARU10',
            'wantGst' => false,
            'customerName' => 'Encrypted User',
            'ageConfirmed18Plus' => true,
            'paymentMethod' => 'upi',
        ]);
        $kTag = '';
        $kIv = random_bytes(12);
        $kCipher = openssl_encrypt($chkPlain, 'aes-256-gcm', $aesKey, OPENSSL_RAW_DATA, $kIv, $kTag);
        $chkRes = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'X-Haru-Session-Key' => base64_encode($encryptedKey),
        ])->postJson('/api/v1/orders/checkout', [
            'encryptedPayload' => [
                'encryptedKey' => base64_encode($encryptedKey),
                'iv' => base64_encode($kIv),
                'ciphertext' => base64_encode($kCipher . $kTag),
            ],
        ])->assertStatus(201);
        $this->assertArrayHasKey('encryptedResponse', $chkRes->json());
        $this->assertArrayNotHasKey('order', $chkRes->json());
    }
}
