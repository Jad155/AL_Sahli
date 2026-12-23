<?php

namespace Database\Seeders;

use App\DTOs\StockChangeData;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * منتجات تجريبية مع صور (public/images/products) وأسعارها بالدولار:
 * [cost = سعر التكلفة (يلي جبناه فيه), first = السعر الأول, second = السعر الثاني].
 */
class ProductSeeder extends Seeder
{
    private const PRODUCTS = [
        // code, name, manufacturer, category, barcode, prices, stock, min, description
        ['MED-001', 'بانادول 500 ملغ (24 مضغوطة)', 'GSK', 'بشري', '6291000000103', [0.60, 0.95, 0.75], 240, 40, 'باراسيتامول لتسكين الألم وخفض الحرارة'],
        ['MED-002', 'بروفين 400 ملغ (30 حبة)', 'Abbott', 'بشري', '6291000000110', [0.90, 1.40, 1.10], 180, 30, 'إيبوبروفين مسكن ومضاد التهاب'],
        ['MED-003', 'سيتامول شراب أطفال 120 مل', 'Unipharma', 'بشري', '6291000000127', [0.70, 1.15, 0.90], 150, 25, 'باراسيتامول شراب للأطفال بطعم الفريز'],
        ['MED-004', 'أموكسيسيلين 500 ملغ (16 كبسولة)', 'Asia Pharma', 'بشري', '6291000000134', [1.10, 1.75, 1.40], 200, 30, 'مضاد حيوي واسع الطيف'],
        ['MED-005', 'أزيترومايسين 500 ملغ (3 حبات)', 'Hayat Pharma', 'بشري', '6291000000141', [1.80, 2.80, 2.30], 120, 20, 'مضاد حيوي ماكروليد'],
        ['MED-006', 'أوغمنتين 1 غ (14 حبة)', 'GSK', 'بشري', '6291000000158', [4.50, 6.60, 5.60], 60, 10, 'أموكسيسيلين + كلافولانيك أسيد'],
        ['MED-007', 'أملوديبين 5 ملغ (30 حبة)', 'Unipharma', 'بشري', '6291000000165', [1.00, 1.60, 1.30], 140, 20, 'لعلاج ارتفاع الضغط'],
        ['MED-008', 'أسبرين 81 ملغ (30 حبة)', 'Bayer', 'بشري', '6291000000172', [0.80, 1.25, 1.00], 160, 25, 'أسبرين حماية للقلب'],
        ['MED-009', 'فيتامين سي 1000 ملغ فوار (20 قرص)', 'Bayer', 'صيادلة', '6291000000189', [2.20, 3.40, 2.80], 90, 15, 'أقراص فوارة بطعم البرتقال'],
        ['MED-010', 'أوميغا 3 (60 كبسولة)', 'Seven Seas', 'صيادلة', '6291000000196', [5.00, 7.50, 6.30], 45, 10, 'زيت السمك 1000 ملغ'],
        ['MED-011', 'أوميبرازول 20 ملغ (14 كبسولة)', 'Hayat Pharma', 'بشري', '6291000000202', [0.95, 1.45, 1.20], 130, 20, 'لحموضة المعدة والقرحة'],
        ['MED-012', 'أملاح الإرواء الفموي ORS (ظرف)', 'Unipharma', 'بشري', '6291000000219', [0.25, 0.40, 0.32], 400, 50, 'لتعويض السوائل عند الإسهال'],
        ['SUP-001', 'قفازات طبية نتريل (علبة 100)', 'Medline', 'بشري', '6291000000011', [3.00, 5.50, 4.00], 80, 10, 'قفازات بدون بودرة مقاس M'],
        ['SUP-002', 'كمامات طبية 3 طبقات (علبة 50)', '3M', 'بشري', '6291000000035', [1.50, 3.00, 2.00], 100, 15, 'كمامات جراحية بثلاث طبقات'],
        ['SUP-003', 'سرنغات 5 مل (علبة 100)', 'BD', 'بشري', '6291000000226', [4.00, 6.20, 5.00], 50, 8, 'سرنغات معقمة استعمال مرة وحدة'],
        ['SUP-004', 'كانيولا وريدية G22', 'BD', 'بشري', '6291000000233', [0.30, 0.55, 0.40], 300, 50, 'قثطرة وريدية زهري G22'],
        ['SUP-005', 'شاش معقم 10×10 (علبة 100)', 'Hartmann', 'بشري', '6291000000240', [2.50, 3.90, 3.20], 70, 10, 'شاش قطني معقم'],
        ['SUP-006', 'لاصق طبي رول 5 سم', '3M', 'بشري', '6291000000257', [0.70, 1.15, 0.90], 110, 15, 'لاصق ورقي للجلد الحساس'],
        ['DEV-001', 'جهاز قياس ضغط ديجيتال', 'Omron', 'أجهزة طبية', '6291000000028', [15.00, 28.00, 20.00], 25, 5, 'جهاز ضغط للزند مع ذاكرة 60 قراءة'],
        ['DEV-002', 'جهاز قياس سكر + 10 شرائح', 'Accu-Chek', 'أجهزة طبية', '6291000000264', [12.00, 19.50, 15.50], 20, 5, 'جهاز سكر مع قلم وخز'],
        ['DEV-003', 'شرائح سكر (50 شريحة)', 'Accu-Chek', 'أجهزة طبية', '6291000000271', [9.00, 13.50, 11.40], 40, 8, 'شرائح متوافقة مع جهاز Accu-Chek'],
        ['DEV-004', 'ميزان حرارة ديجيتال', 'Microlife', 'أجهزة طبية', '6291000000288', [2.00, 3.50, 2.60], 60, 10, 'قراءة خلال 10 ثواني'],
        ['CARE-001', 'كريم مرطب للبشرة الجافة 100 مل', 'Eucerin', 'صيادلة', '6291000000295', [6.00, 9.00, 7.50], 35, 6, 'كريم يوريا 5%'],
        ['CARE-002', 'واقي شمس SPF50+ 50 مل', 'La Roche-Posay', 'صيادلة', '6291000000301', [9.00, 13.50, 11.00], 30, 6, 'واقي شمس للبشرة الحساسة'],
        ['CARE-003', 'معجون أسنان للأسنان الحساسة 75 مل', 'Sensodyne', 'أسنان', '6291000000318', [1.60, 2.50, 2.00], 120, 20, 'معجون للأسنان الحساسة'],
        ['CARE-004', 'غسول فم 250 مل', 'Listerine', 'أسنان', '6291000000325', [2.20, 3.40, 2.80], 70, 10, 'غسول فم بالنعناع'],
        ['LAB-001', 'أنابيب سحب دم EDTA (علبة 100)', 'BD', 'مخابر', '6291000000332', [6.00, 8.50, 7.80], 40, 8, 'أنابيب بنفسجية لتحليل الدم'],
        ['LAB-002', 'شرائح مجهر زجاجية (علبة 72)', 'Sail Brand', 'مخابر', '6291000000349', [1.80, 2.60, 2.30], 60, 10, 'شرائح زجاجية للفحص المجهري'],
        ['BRC-001', 'مشد ظهر طبي مقاس L', 'Futuro', 'مشدات', '6291000000356', [11.00, 15.50, 14.00], 15, 3, 'مشد لدعم أسفل الظهر'],
        ['BRC-002', 'دعامة ركبة مرنة', 'Futuro', 'مشدات', '6291000000363', [6.50, 9.20, 8.40], 20, 4, 'دعامة ركبة قابلة للتعديل'],
    ];

    // منتجات بدون صورة
    private const NO_IMAGE = ['LAB-001', 'LAB-002', 'BRC-001', 'BRC-002'];

    // منتجات قديمة كانت بدون باركود: منلاقيها باسمها القديم ومنحدّثها
    private const LEGACY_NAMES = [
        'SUP-002' => 'كمامات طبية (علبة 50)',
    ];

    public function run(StockService $stock): void
    {
        $ownerId = User::where('email', 'superadmin@example.com')->value('id');
        $categories = Category::query()->whereNull('parent_id')->pluck('id', 'name');

        foreach (self::PRODUCTS as [$code, $name, $manufacturer, $category, $barcode, $prices, $qty, $min, $description]) {
            $product = Product::withTrashed()->where('product_code', $code)->first()
                ?? Product::withTrashed()->where('barcode', $barcode)->first()
                ?? (isset(self::LEGACY_NAMES[$code]) ? Product::withTrashed()->where('name', self::LEGACY_NAMES[$code])->first() : null)
                ?? new Product(['stock_quantity' => 0]);

            $isNew = ! $product->exists;

            $product->fill([
                'name' => $name,
                'product_code' => $code,
                'manufacturer' => $manufacturer,
                'category_id' => $categories[$category] ?? null,
                'barcode' => $barcode,
                'description' => $description,
                'image_path' => in_array($code, self::NO_IMAGE, true) ? null : 'images/products/'.strtolower($code).'.jpg',
                'cost_price_usd' => $prices[0],
                'first_price_usd' => $prices[1],
                'second_price_usd' => $prices[2],
                'min_stock_alert' => $min,
                'is_active' => true,
            ]);
            $product->deleted_at = null;
            $product->save();

            if ($product->image_path !== null && $product->images()->doesntExist()) {
                $product->images()->create(['path' => $product->image_path]);
            }

            if ($isNew) {
                $stock->apply(new StockChangeData(
                    productId: $product->id,
                    quantity: $qty,
                    type: StockMovementType::Purchase,
                    source: StockSource::Manual,
                    userId: $ownerId,
                    note: 'رصيد افتتاحي',
                ));
            }
        }
    }
}
