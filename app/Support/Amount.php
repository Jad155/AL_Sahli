<?php

namespace App\Support;

use App\Enums\Currency;

/** مبلغ بالعملتين سوا (دولار + ليرة). التنين محفوظين، ما منرجع نحوّل بيناتهم. */
final readonly class Amount
{
    public function __construct(public float $usd, public float $syp) {}

    public static function zero(): self
    {
        return new self(0.0, 0.0);
    }

    public function in(Currency $currency): float
    {
        return $currency === Currency::Syp ? $this->syp : $this->usd;
    }

    public function plus(self $other): self
    {
        return new self(MoneyRounding::plus($this->usd, $other->usd), MoneyRounding::plus($this->syp, $other->syp));
    }

    /** ما بينزل تحت الصفر */
    public function minus(self $other): self
    {
        return new self(
            max(0.0, MoneyRounding::minus($this->usd, $other->usd)),
            max(0.0, MoneyRounding::minus($this->syp, $other->syp)),
        );
    }

    /** ما ضل شي: أقل من سنت (فواتير قديمة محفوظة بـ 4 خانات) وولا ليرة */
    public function isSettled(): bool
    {
        return $this->usd <= 0.01 && $this->syp < 0.01;
    }

    /**
     * دفع $paid بعملة $currency من هالمبلغ (المتبقي): المبلغ المدفوع بيضل بالضبط، والعملة التانية بتنشتق.
     * الدفع الكامل بيسكّر العملتين سوا، والدفع الجزئي ما بيسكّر ولا وحدة.
     */
    public function take(float $paid, Currency $currency, float $rate): self
    {
        if ($paid >= MoneyRounding::minus($this->in($currency), $currency === Currency::Usd ? 0.0049 : 0)) {
            return $this;
        }

        if ($currency === Currency::Syp) {
            $usd = min(MoneyRounding::sypToUsd($paid, $rate), MoneyRounding::minus($this->usd, 0.01));

            return new self(max(0.0, $usd), $paid);
        }

        $syp = min(
            MoneyRounding::syp(MoneyRounding::dec($paid)->multipliedBy(MoneyRounding::dec($rate))),
            MoneyRounding::minus($this->syp, MoneyRounding::unit()),
        );

        return new self($paid, max(0.0, $syp));
    }
}
