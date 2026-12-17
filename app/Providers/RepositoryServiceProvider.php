<?php

namespace App\Providers;

use App\Contracts\Repositories\AiScanRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Contracts\Repositories\InvoiceReturnRepositoryInterface;
use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PurchaseInvoiceRepositoryInterface;
use App\Contracts\Repositories\ReportRepositoryInterface;
use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Contracts\Services\ProductRecognizerInterface;
use App\Repositories\Cache\CachedExchangeRateRepository;
use App\Repositories\Eloquent\EloquentAiScanRepository;
use App\Repositories\Eloquent\EloquentCategoryRepository;
use App\Repositories\Eloquent\EloquentCustomerRepository;
use App\Repositories\Eloquent\EloquentExchangeRateRepository;
use App\Repositories\Eloquent\EloquentInvoiceRepository;
use App\Repositories\Eloquent\EloquentInvoiceReturnRepository;
use App\Repositories\Eloquent\EloquentPaymentRepository;
use App\Repositories\Eloquent\EloquentProductRepository;
use App\Repositories\Eloquent\EloquentPurchaseInvoiceRepository;
use App\Repositories\Eloquent\EloquentReportRepository;
use App\Repositories\Eloquent\EloquentStockMovementRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use App\Services\Ai\AnthropicProductRecognizer;
use App\Services\Ai\GeminiProductRecognizer;
use App\Services\Ai\OllamaProductRecognizer;
use App\Services\CurrencyConverter;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
        $this->app->bind(ProductRepositoryInterface::class, EloquentProductRepository::class);
        $this->app->bind(CategoryRepositoryInterface::class, EloquentCategoryRepository::class);
        $this->app->bind(StockMovementRepositoryInterface::class, EloquentStockMovementRepository::class);
        $this->app->bind(CustomerRepositoryInterface::class, EloquentCustomerRepository::class);
        $this->app->bind(InvoiceRepositoryInterface::class, EloquentInvoiceRepository::class);
        $this->app->bind(InvoiceReturnRepositoryInterface::class, EloquentInvoiceReturnRepository::class);
        $this->app->bind(PaymentRepositoryInterface::class, EloquentPaymentRepository::class);
        $this->app->bind(AiScanRepositoryInterface::class, EloquentAiScanRepository::class);
        $this->app->bind(ReportRepositoryInterface::class, EloquentReportRepository::class);
        $this->app->bind(PurchaseInvoiceRepositoryInterface::class, EloquentPurchaseInvoiceRepository::class);

        // محرك الذكاء الاصطناعي حسب AI_DRIVER في .env (gemini مجاني افتراضياً)
        $this->app->bind(ProductRecognizerInterface::class, fn ($app) => $app->make(
            match (config('ai.driver')) {
                'ollama' => OllamaProductRecognizer::class,
                'anthropic' => AnthropicProductRecognizer::class,
                default => GeminiProductRecognizer::class,
            }
        ));

        // scoped = نسخة وحدة لكل طلب (بتنمسح بين الطلبات والـ jobs)
        $this->app->scoped(
            ExchangeRateRepositoryInterface::class,
            fn ($app) => new CachedExchangeRateRepository(
                inner: $app->make(EloquentExchangeRateRepository::class),
                cache: $app->make(Cache::class),
                ttl: (int) config('pricing.cache_ttl'),
            )
        );

        $this->app->scoped(CurrencyConverter::class);
    }
}
