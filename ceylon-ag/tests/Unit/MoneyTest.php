<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_converts_decimal_strings_to_cents_without_float_errors(): void
    {
        $this->assertSame(189000, Money::toCents('1890.00'));
        $this->assertSame(10, Money::toCents('0.1'));
        $this->assertSame(30, Money::toCents('0.1') + Money::toCents('0.2'));
        $this->assertSame(-550, Money::toCents('-5.50'));
        $this->assertSame(0, Money::toCents(null));
    }

    public function test_formats_cents_back_to_decimal_strings(): void
    {
        $this->assertSame('2240.00', Money::fromCents(224000));
        $this->assertSame('0.05', Money::fromCents(5));
        $this->assertSame('-1.50', Money::fromCents(-150));
        $this->assertSame('Rs 1,890.00', Money::format('1890'));
    }
}
