<?php

namespace Tests\Unit;

use App\Support\MoneyRounding;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyRoundingTest extends TestCase
{
    #[DataProvider('syp')]
    public function test_syp_rounds_to_nearest_ten_and_half_goes_up(float|string $amount, float $expected): void
    {
        $this->assertSame($expected, MoneyRounding::syp($amount));
    }

    public static function syp(): array
    {
        return [
            [665, 670.0], [664, 660.0], [664.99, 660.0], [395, 400.0], [396, 400.0],
            [392, 390.0], [5, 10.0], [4, 0.0], [0, 0.0], ['123456789015', 123456789020.0],
        ];
    }

    public function test_price_typed_in_syp_survives_the_stored_usd_conversion(): void
    {
        foreach ([117.5, 150, 163.7] as $rate) {
            foreach ([5, 65, 335, 665, 995, 7195, 12345] as $typed) {
                $stored = round($typed / $rate, 4); // متل ما بتنحفظ بجدول المنتجات

                $this->assertSame(MoneyRounding::syp($typed), MoneyRounding::unitSyp($stored, $rate), "$typed @ $rate");
            }
        }

        $this->assertSame(660.0, MoneyRounding::unitSyp(round(664 / 150, 4), 150));
    }

    public function test_usd_keeps_two_decimals_half_up(): void
    {
        $this->assertSame(4.43, MoneyRounding::usd('4.4333'));
        $this->assertSame(1.01, MoneyRounding::usd('1.005'));
    }

    public function test_arithmetic_has_no_float_noise(): void
    {
        $this->assertSame(0.3, MoneyRounding::plus(0.1, 0.2));
        $this->assertSame(0.1, MoneyRounding::minus(0.3, 0.2));
    }
}
