<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Reviews are for people who bought the thing. The check runs here, not in the
 * controller, so no other entry point can hand out a review to a stranger or
 * let one customer review the same product twice.
 */
class ReviewService
{
    /**
     * The order that earns this customer the right to review this product.
     */
    public function qualifyingOrder(User $user, Product $product): ?Order
    {
        return Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
            ->latest('id')
            ->first();
    }

    public function canReview(User $user, Product $product): bool
    {
        if (Review::query()->where('product_id', $product->id)->where('user_id', $user->id)->exists()) {
            return false;
        }

        return $this->qualifyingOrder($user, $product) !== null;
    }

    /**
     * @throws ValidationException
     */
    public function submit(User $user, Product $product, int $rating, ?string $body): Review
    {
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages(['rating' => 'التقييم من ١ لـ٥ نجوم.']);
        }

        if (Review::query()->where('product_id', $product->id)->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['rating' => 'انت قيّمت المنتج ده قبل كده.']);
        }

        $order = $this->qualifyingOrder($user, $product);

        if ($order === null) {
            throw ValidationException::withMessages(['rating' => 'التقييم متاح بس للي اشترى المنتج ده.']);
        }

        return Review::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'rating' => $rating,
            'body' => $body !== null && trim($body) !== '' ? trim($body) : null,
            'status' => Review::STATUS_PENDING,
        ]);
    }

    public function approve(Review $review): void
    {
        $review->update(['status' => Review::STATUS_APPROVED, 'approved_at' => now()]);
    }

    public function reject(Review $review): void
    {
        $review->update(['status' => Review::STATUS_REJECTED, 'approved_at' => null]);
    }
}
