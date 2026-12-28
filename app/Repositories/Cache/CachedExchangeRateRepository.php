<?php

namespace App\Repositories\Cache;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Models\ExchangeRate;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Decorator: يضيف الكاش فوق أي تنفيذ آخر للـ Repository.
 */
class CachedExchangeRateRepository implements ExchangeRateRepositoryInterface
{
    private const CACHE_KEY = 'exchange_rate.current';

    /** نسخة بالذاكرة خلال نفس الطلب (بدل ما نسأل الكاش مرة لكل منتج بالقائمة) */
    private ?float $memo = null;

    public function __construct(
        private readonly ExchangeRateRepositoryInterface $inner,
        private readonly Cache $cache,
        private readonly int $ttl,
    ) {}

    public function currentRate(): float
    {
        return $this->memo ??= (float) $this->cache->remember(
            self::CACHE_KEY,
            $this->ttl,
            fn () => $this->inner->currentRate()
        );
    }

    public function rateAt(CarbonInterface $at): ?float
    {
        return $this->inner->rateAt($at);
    }

    public function history(int $perPage = 10): LengthAwarePaginator
    {
        return $this->inner->history($perPage);
    }

    public function create(float $usdToSyp, int $setBy): ExchangeRate
    {
        $rate = $this->inner->create($usdToSyp, $setBy);

        $this->cache->forget(self::CACHE_KEY);
        $this->memo = null;

        return $rate;
    }
}