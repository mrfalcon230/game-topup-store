<?php

namespace App\Support;

use App\Enums\Currency;
use InvalidArgumentException;

/**
 * An immutable amount of money in a single currency, held as an integer in the
 * currency's minor unit. This exists so no part of the codebase can add two
 * currencies together or introduce rounding drift.
 */
final readonly class Money
{
    public function __construct(
        public int $minor,
        public Currency $currency,
    ) {
        if ($minor < 0) {
            throw new InvalidArgumentException('Money cannot be negative.');
        }
    }

    public static function of(int $minor, Currency $currency): self
    {
        return new self($minor, $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function multiply(int $quantity): self
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }

        return new self($this->minor * $quantity, $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor && $this->currency === $other->currency;
    }

    public function format(): string
    {
        return number_format($this->minor / (10 ** $this->currency->exponent()), $this->currency->exponent(), '.', '').' '.$this->currency->value;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException('Cannot operate on two different currencies.');
        }
    }
}
