<?php

namespace App\Services;

use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\ProductCode;
use Illuminate\Support\Collection;

/**
 * Hands a line's quantity of codes to one order, and to nobody else.
 *
 * Two steps, on purpose: pick the rows under a lock, then move only the ones
 * that are still available. The second step is a single conditional UPDATE, so
 * the database decides who wins — a request that lost the race matches zero
 * rows and is refused. Reading the stock and trusting the read is how a store
 * sells the same code twice.
 */
class StockClaimer
{
    /**
     * @return Collection<int, int> the ids of the codes this request may claim
     */
    public function candidates(Product $product, int $quantity): Collection
    {
        return ProductCode::query()
            ->where('product_id', $product->id)
            ->where('status', ProductCodeStatus::Available)
            ->orderBy('id')
            ->lockForUpdate()
            ->limit($quantity)
            ->pluck('id');
    }

    /**
     * @param  array<int, int>  $ids
     *
     * @throws InsufficientStockException when fewer rows than asked were still free
     */
    public function claim(Product $product, array $ids, int $quantity): void
    {
        $claimed = ProductCode::query()
            ->whereIn('id', $ids)
            ->where('status', ProductCodeStatus::Available)
            ->update([
                'status' => ProductCodeStatus::Reserved,
                'reserved_at' => now(),
            ]);

        if ($claimed !== $quantity) {
            throw InsufficientStockException::forProduct($product->name, $quantity, $claimed);
        }
    }
}
