<?php

namespace Tests\Feature;

use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\ProductCode;
use App\Services\StockClaimer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The lost update, on purpose: a request reads the stock, another buyer wins
 * those rows before the first one writes. The claim is a conditional UPDATE,
 * so the loser matches zero rows and is refused.
 */
class StockClaimTest extends TestCase
{
    use RefreshDatabase;

    private function productWithCodes(int $codes): Product
    {
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count($codes)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function claiming_moves_exactly_the_rows_that_were_still_free(): void
    {
        $product = $this->productWithCodes(3);
        $claimer = app(StockClaimer::class);

        $ids = $claimer->candidates($product, 2);
        $claimer->claim($product, $ids->all(), 2);

        $this->assertSame(2, ProductCode::query()->where('status', ProductCodeStatus::Reserved)->count());
        $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
    }

    #[Test]
    public function a_row_taken_between_the_read_and_the_write_is_never_sold_twice(): void
    {
        $product = $this->productWithCodes(2);
        $claimer = app(StockClaimer::class);

        // Our request reads one code as available…
        $ids = $claimer->candidates($product, 1);

        // …and another buyer claims that exact row before we write.
        ProductCode::query()->whereKey($ids->first())->update([
            'status' => ProductCodeStatus::Reserved,
        ]);

        $this->expectException(InsufficientStockException::class);

        $claimer->claim($product, $ids->all(), 1);
    }

    #[Test]
    public function a_partial_win_is_refused_instead_of_handing_over_half_a_line(): void
    {
        $product = $this->productWithCodes(2);
        $claimer = app(StockClaimer::class);

        $ids = $claimer->candidates($product, 2);
        ProductCode::query()->whereKey($ids->last())->update(['status' => ProductCodeStatus::Reserved]);

        try {
            $claimer->claim($product, $ids->all(), 2);
            $this->fail('A half-claimed line must not be accepted.');
        } catch (InsufficientStockException) {
            // The caller rolls its transaction back, so the row we did move is
            // returned to the shelf by the database, not by hand.
            $this->assertSame(0, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
        }
    }
}
