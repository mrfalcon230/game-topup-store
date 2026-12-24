<?php

namespace Tests\Feature;

use App\Models\IdempotencyKey;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count(5)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function it_replays_the_first_response_for_a_repeated_key_and_body(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();
        $payload = ['items' => [['product_id' => $product->id, 'quantity' => 1]]];

        $first = $this->postJson('/api/v1/orders', $payload, ['Idempotency-Key' => 'abc-123']);
        $second = $this->postJson('/api/v1/orders', $payload, ['Idempotency-Key' => 'abc-123']);

        $first->assertCreated();
        $second->assertCreated()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('orders', 1);
    }

    #[Test]
    public function it_rejects_the_same_key_with_a_different_body(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], ['Idempotency-Key' => 'same-key'])->assertCreated();

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ], ['Idempotency-Key' => 'same-key'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotency_conflict');

        $this->assertDatabaseCount('orders', 1);
    }

    #[Test]
    public function keys_are_scoped_to_the_user_that_sent_them(): void
    {
        $product = $this->product();
        $payload = ['items' => [['product_id' => $product->id, 'quantity' => 1]]];

        Sanctum::actingAs(User::factory()->create());
        $first = $this->postJson('/api/v1/orders', $payload, ['Idempotency-Key' => 'shared-key']);

        Sanctum::actingAs(User::factory()->create());
        $second = $this->postJson('/api/v1/orders', $payload, ['Idempotency-Key' => 'shared-key']);

        $first->assertCreated();
        $second->assertCreated();
        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('orders', 2);
    }

    #[Test]
    public function losing_the_race_for_the_same_key_answers_409_instead_of_500(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();

        // Ten identical requests can reach the insert at the same moment. The
        // unique index picks one winner; every other request must read as
        // "still running", not as a server error. Postgres reports 23505 and
        // names the constraint, which is what the middleware recognises.
        IdempotencyKey::creating(function (): void {
            throw new QueryException(
                'pgsql',
                'insert into "idempotency_keys" ("user_id", "key") values (?, ?)',
                [],
                new \RuntimeException('SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "idempotency_keys_user_id_key_unique"'),
            );
        });

        try {
            $this->postJson('/api/v1/orders', [
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ], ['Idempotency-Key' => 'race-key'])
                ->assertStatus(409)
                ->assertJsonPath('code', 'request_in_progress');

            $this->assertDatabaseCount('orders', 0);
        } finally {
            IdempotencyKey::clearBootedModels();
        }
    }
}
