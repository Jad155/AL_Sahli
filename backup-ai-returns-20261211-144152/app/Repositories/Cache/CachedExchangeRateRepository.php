<?php

namespace App\Repositories\Cache;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Models\ExchangeRate;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Decorator: يضيف الكاش فوق أي تنفيذ آخر للـ Repository.
 */
class CachedExchangeRateRepository implements ExchangeRateRepositoryInterface
{
    private const CACHE_KEY = 'exchange_rate.current';

    public function __construct(
        private readonly ExchangeRateRepositoryInterface $inner,
        private readonly Cache $cache,
        private readonly int $ttl,
    ) {}

    public function currentRate(): float
    {
        return (float) $this->cache->remember(
            self::CACHE_KEY,
            $this->ttl,
            fn () => $this->inner->currentRate()
        );
    }

    public function history(int $perPage = 10): LengthAwarePaginator
    {
        return $this->inner->history($perPage);
    }

    public function create(float $usdToAed, int $setBy): ExchangeRate
    {
        $rate = $this->inner->create($usdToAed, $setBy);

        $this->cache->forget(self::CACHE_KEY);

        return $rate;
    }
}