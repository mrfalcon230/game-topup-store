<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    /**
     * @return array<string, array{OrderStatus, OrderStatus, bool}>
     */
    public static function transitions(): array
    {
        return [
            'pending to paid' => [OrderStatus::Pending, OrderStatus::Paid, true],
            'pending to cancelled' => [OrderStatus::Pending, OrderStatus::Cancelled, true],
            'pending to fulfilled' => [OrderStatus::Pending, OrderStatus::Fulfilled, false],
            'paid to fulfilled' => [OrderStatus::Paid, OrderStatus::Fulfilled, true],
            'paid to refunded' => [OrderStatus::Paid, OrderStatus::Refunded, true],
            'paid to cancelled' => [OrderStatus::Paid, OrderStatus::Cancelled, false],
            'fulfilled to refunded' => [OrderStatus::Fulfilled, OrderStatus::Refunded, true],
            'cancelled is final' => [OrderStatus::Cancelled, OrderStatus::Paid, false],
            'refunded is final' => [OrderStatus::Refunded, OrderStatus::Fulfilled, false],
        ];
    }

    #[Test]
    #[DataProvider('transitions')]
    public function it_knows_which_transitions_are_allowed(OrderStatus $from, OrderStatus $to, bool $expected): void
    {
        $this->assertSame($expected, $from->canTransitionTo($to));
    }

    #[Test]
    public function it_marks_terminal_statuses_as_final(): void
    {
        $this->assertTrue(OrderStatus::Cancelled->isFinal());
        $this->assertTrue(OrderStatus::Refunded->isFinal());
        $this->assertFalse(OrderStatus::Pending->isFinal());
        $this->assertFalse(OrderStatus::Paid->isFinal());
    }
}
