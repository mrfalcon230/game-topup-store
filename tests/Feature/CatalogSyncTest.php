<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Jobs\DeliverResellerWebhook;
use App\Models\ApiKey;
use App\Models\CatalogChange;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\ResellerWebhook;
use App\Models\User;
use App\Models\WebhookDelivery;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    /**
     * @param  array<int, string>  $scopes
     * @return array{0: ApiKey, 1: string}
     */
    private function key(array $scopes = ['catalog:read', 'webhooks:manage']): array
    {
        return ApiKey::issue(User::factory()->create(), 'شريك', $scopes);
    }

    #[Test]
    public function a_product_change_lands_in_the_feed(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => Currency::EGP]);

        $product->update(['price_minor' => 12000]);

        $types = CatalogChange::query()->pluck('type')->all();

        $this->assertContains('product', $types);
        $this->assertContains('price', $types);

        $price = CatalogChange::query()->where('type', 'price')->latest('id')->firstOrFail();
        $this->assertSame(12000, $price->payload['price_minor']);
    }

    #[Test]
    public function selling_a_code_records_a_stock_change(): void
    {
        $product = Product::factory()->create();
        $code = ProductCode::factory()->create(['product_id' => $product->id, 'status' => 'available']);

        $code->update(['status' => 'sold']);

        $change = CatalogChange::query()->where('type', 'stock')->latest('id')->firstOrFail();

        $this->assertSame($code->status->value === 'sold' ? $product->sku : $product->sku, $change->payload['sku']);
        $this->assertArrayHasKey('available', $change->payload);
    }

    #[Test]
    public function a_reseller_pulls_only_what_changed_since_a_moment(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000]);
        $product->update(['price_minor' => 11000]);

        $cutoff = now()->addSecond();
        $this->travel(5)->seconds();

        $product->update(['price_minor' => 12000]);

        [, $plain] = $this->key();

        $all = $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/changes')->assertOk();
        $this->assertGreaterThan(0, $all->json('meta.count'));

        $recent = $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/changes?since='.urlencode($cutoff->toIso8601String()))
            ->assertOk();

        $this->assertGreaterThan(0, $recent->json('meta.count'));
        $this->assertLessThan($all->json('meta.count'), $recent->json('meta.count'));
    }

    #[Test]
    public function the_feed_can_be_narrowed_to_one_kind_of_change(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000]);
        $product->update(['price_minor' => 12000]);

        [, $plain] = $this->key();

        $response = $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/changes?types=price')
            ->assertOk();

        foreach ($response->json('data') as $change) {
            $this->assertSame('price', $change['type']);
        }
    }

    #[Test]
    public function a_reseller_registers_a_webhook_and_gets_the_secret_once(): void
    {
        [, $plain] = $this->key();

        $response = $this->withHeader('X-Api-Key', $plain)->postJson('/api/v1/reseller/webhooks', [
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated', 'stock.updated'],
        ])->assertCreated();

        $this->assertNotEmpty($response->json('secret'));

        $hook = ResellerWebhook::query()->sole();
        $this->assertSame(['price.updated', 'stock.updated'], $hook->events);
        $this->assertTrue($hook->active);
    }

    #[Test]
    public function a_matching_change_queues_a_signed_delivery(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        [, $plain] = ApiKey::issue($owner, 'شريك', ['catalog:read', 'webhooks:manage']);

        $this->withHeader('X-Api-Key', $plain)->postJson('/api/v1/reseller/webhooks', [
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated'],
        ])->assertCreated();

        $product = Product::factory()->create(['price_minor' => 10000]);
        $product->update(['price_minor' => 15000]);

        Queue::assertPushed(DeliverResellerWebhook::class);

        $delivery = WebhookDelivery::query()->where('event', 'price.updated')->latest('id')->firstOrFail();
        $this->assertSame(15000, $delivery->payload['data']['price_minor']);
    }

    #[Test]
    public function an_event_nobody_subscribed_to_sends_nothing(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        [, $plain] = ApiKey::issue($owner, 'شريك', ['catalog:read', 'webhooks:manage']);

        $this->withHeader('X-Api-Key', $plain)->postJson('/api/v1/reseller/webhooks', [
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['stock.updated'],
        ])->assertCreated();

        Product::factory()->create(['price_minor' => 10000])->update(['price_minor' => 12000]);

        Queue::assertNotPushed(DeliverResellerWebhook::class);
        $this->assertSame(0, WebhookDelivery::query()->count());
    }

    #[Test]
    public function the_delivery_is_signed_with_the_webhook_secret(): void
    {
        Http::fake(['partner.example/*' => Http::response(['ok' => true], 200)]);

        $owner = User::factory()->create();
        $hook = ResellerWebhook::query()->create([
            'user_id' => $owner->id,
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated'],
            'secret' => 'super-secret-value',
            'active' => true,
        ]);

        $delivery = $hook->deliveries()->create([
            'event' => 'price.updated',
            'payload' => ['event' => 'price.updated', 'change_id' => 1],
        ]);

        (new DeliverResellerWebhook($delivery))->handle();

        Http::assertSent(function ($request) {
            $expected = hash_hmac('sha256', $request->body(), 'super-secret-value');

            return $request->hasHeader('X-Signature', $expected)
                && $request->hasHeader('X-Event', 'price.updated');
        });

        $delivery->refresh();
        $this->assertSame(200, $delivery->status_code);
        $this->assertNotNull($delivery->delivered_at);
        $this->assertSame(1, $delivery->attempts);
    }

    #[Test]
    public function a_failed_delivery_is_recorded_with_its_error(): void
    {
        Http::fake(['partner.example/*' => Http::response('nope', 500)]);

        $owner = User::factory()->create();
        $hook = ResellerWebhook::query()->create([
            'user_id' => $owner->id,
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated'],
            'secret' => 's',
            'active' => true,
        ]);

        $delivery = $hook->deliveries()->create(['event' => 'price.updated', 'payload' => ['a' => 1]]);

        try {
            (new DeliverResellerWebhook($delivery))->handle();
        } catch (\Throwable) {
            // the queue retries
        }

        $delivery->refresh();
        $this->assertSame(500, $delivery->status_code);
        $this->assertNotNull($delivery->last_error);
    }

    #[Test]
    public function a_reseller_cannot_touch_someone_elses_webhook(): void
    {
        $owner = User::factory()->create();
        $hook = ResellerWebhook::query()->create([
            'user_id' => $owner->id,
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated'],
            'secret' => 's',
            'active' => true,
        ]);

        [, $plain] = $this->key();

        $this->withHeader('X-Api-Key', $plain)
            ->deleteJson('/api/v1/reseller/webhooks/'.$hook->id)
            ->assertForbidden();
    }
}
