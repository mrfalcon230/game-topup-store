<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    // A transfer the shopper says they made: the money is not ours yet, a
    // person still has to look at the receipt.
    case AwaitingReview = 'awaiting_review';
    case Rejected = 'rejected';
    case Paid = 'paid';
    // A top-up that a person still has to apply to the player's account. Paid
    // is not delivered, and calling it delivered before the balance moved is
    // the one lie this shop cannot afford.
    case Processing = 'processing';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::AwaitingReview, self::Paid, self::Cancelled],
            self::AwaitingReview => [self::Paid, self::Rejected, self::Cancelled],
            self::Rejected => [self::AwaitingReview, self::Cancelled],
            self::Paid => [self::Processing, self::Fulfilled, self::Refunded],
            self::Processing => [self::Fulfilled, self::Refunded],
            self::Fulfilled => [self::Refunded],
            self::Cancelled, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
