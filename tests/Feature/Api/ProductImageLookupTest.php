<?php

namespace Tests\Feature\Api;

use App\Contracts\Services\ProductRecognizerInterface;
use App\DTOs\LabelReading;
use App\DTOs\RecognitionResult;
use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Services\Ai\AbstractVisionRecognizer;
use App\Services\ProductLookupService;
use App\Support\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

class ProductImageLookupTest extends ApiTestCase
{
    public function test_big_catalog_is_narrowed_by_label_words_before_matching(): void
    {
        config(['ai.max_catalog' => 3]);
        $target = Product::create([
            'name' => 'Augmentin 1g tablets', 'manufacturer' => 'GSK', 'is_active' => true,
            'cost_price_usd' => 1, 'public_price_usd' => 2,
        ]);

        $fake = new class($target->id) implements ProductRecognizerInterface
        {
            public array $seenCatalog = [];

            public function __construct(private int $targetId) {}

            public function readLabel(UploadedFile $image): LabelReading
            {
                return new LabelReading(null, ['Augmentin', '1g']);
            }

            public function identify(UploadedFile $image, array $catalog): RecognitionResult
            {
                $this->seenCatalog = $catalog;

                return new RecognitionResult($this->targetId, 0.9, null, [], 'ok');
            }
        };
        $this->app->instance(ProductRecognizerInterface::class, $fake);

        $match = app(ProductLookupService::class)->byImage(UploadedFile::fake()->image('box.jpg'));

        $this->assertSame($target->id, $match->product?->id);
        $this->assertContains($target->id, array_column($fake->seenCatalog, 'id'));
        // ما انبعت كل المنتجات، بس يلي بيشبهو الكلمات
        $this->assertLessThan(Product::where('is_active', true)->count(), count($fake->seenCatalog));
    }

    public function test_busy_ai_slots_return_service_busy_instead_of_waiting(): void
    {
        config(['ai.max_concurrent' => 1]);
        $lock = Cache::lock('ai-recognizer-slot-0', 30);
        $lock->get();

        $recognizer = new class extends AbstractVisionRecognizer
        {
            protected function complete(string $mimeType, string $base64Image, string $prompt): string
            {
                return '{}';
            }
        };

        try {
            $recognizer->identify(UploadedFile::fake()->image('a.jpg'), [['id' => 1, 'name' => 'x', 'barcode' => null, 'description' => null]]);
            $this->fail('Expected service_busy');
        } catch (BusinessException $e) {
            $this->assertSame(503, $e->status);
            $this->assertSame(ErrorCode::SERVICE_BUSY, $e->errorCode);
        } finally {
            $lock->release();
        }
    }
}
