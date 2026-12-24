<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[Test]
    public function it_adds_and_multiplies_amounts(): void
    {
        $price = Money::of(12550, Currency::EGP);

        $this->assertSame(25100, $price->multiply(2)->minor);
        $this->assertSame(25100, $price->add($price)->minor);
        $this->assertTrue($price->equals(Money::of(12550, Currency::EGP)));
    }

    #[Test]
    public function it_formats_the_amount_with_its_currency(): void
    {
        $this->assertSame('125.50 EGP', Money::of(12550, Currency::EGP)->format());
        $this->assertSame('10.00 USD', Money::of(1000, Currency::USD)->format());
    }

    #[Test]
    public function it_refuses_to_mix_currencies(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of(100, Currency::EGP)->add(Money::of(100, Currency::USD));
    }

    #[Test]
    public function it_refuses_negative_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of(-1, Currency::EGP);
    }
}
