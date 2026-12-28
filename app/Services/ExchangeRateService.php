<?php

namespace App\Services;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\DTOs\SetExchangeRateData;
use App\Models\ExchangeRate;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;

/**
 * سعر الصرف: ليرة سورية مقابل 1 دولار.
 * كل أسعار المنتجات مخزنة بالدولار وتُحسب بالليرة لحظياً بالسعر الحالي،
 * لذلك أي سعر جديد ينطبق فوراً على كل المنتجات والبحث والتقارير الحالية.
 * المسودات تتحدث للسعر الجديد، والفواتير النهائية تحتفظ بسعرها وقت الإصدار.
 */
class ExchangeRateService
{
    public function __construct(
        private readonly ExchangeRateRepositoryInterface $rates,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ConnectionInterface $db,
    ) {}

    public function currentRate(): float
    {
        return $this->rates->currentRate();
    }

    /** السعر يلي كان ماشي بهاللحظة، أو null إذا ما كان في سعر لسا */
    public function rateAt(CarbonInterface $at): ?float
    {
        return $this->rates->rateAt($at);
    }

    public function history(int $perPage = 10): LengthAwarePaginator
    {
        return $this->rates->history($perPage);
    }

    public function update(SetExchangeRateData $data): ExchangeRate
    {
        return $this->db->transaction(function () use ($data) {
            $rate = $this->rates->create($data->usdToSyp, $data->setBy);

            // عدد المسودات اللي تحدّث سعرها (للعرض فقط، لا يُحفظ)
            $rate->synced_drafts = $this->invoices->syncDraftExchangeRate($data->usdToSyp);

            return $rate;
        });
    }
}
