# تغييرات الـ API

- [v16 (2026-12-29)](#v16): نصوص التعرّف بالصورة `recognition_texts`، وتنزيل المنتجات إكسل.
- [v15 (2026-12-27)](#v15): توقيت دمشق، رسائل فصحى بأسماء الفئات، منتجات بحاجة لإكمال، أسماء الأسعار على السطور، **وحدات القياس (قطعة / علبة / كرتونة)**.
- [v14 (2026-12-24)](#v14): عملة سعر المنتج، السعر والتكلفة الناقصين، أقصى خصم، استيراد الكميات، مبيعات اليوم.
- [v13 (2026-12-23)](#v13)

<a id="v16"></a>
# نسخة v16 (2026-12-29)

كلها إضافات: ولا رابط أو حقل انحذف أو تغيّر اسمه أو نوعه. في migration وحدة بترجع لورا بأمان (`2026_12_29_100000_add_recognition_texts_to_products_table`). الأمثلة من أجوبة حقيقية من سيرفر تجربة (MySQL 8).

## 1. نصوص التعرّف بالصورة: `recognition_texts`

لحد 5 نصوص مكتوبة على المنتج نفسه (رمز، رقم REF، اسم موديل)، بأي لغة. **مو اسم مترجم**: `name` بيضل الاسم العربي. **لا تعرضوها على الفواتير والإيصالات**، وروابط الفواتير ما بترجّعها أصلاً.

### الكتابة (أدمن ومدير عام)

`POST /products` و `PATCH /products/{id}` (و `PUT` كمان):

```json
{ "recognition_texts": ["Filtek Z350 XT", "REF 7018-A2"] }
```

- كل نص من 2 إلى 100 حرف. أي حروف وأرقام وفراغات ورموز.
- السيرفر بيشيل الفراغات من الأطراف، والفراغات المتكررة جوّا النص بتصير فراغ واحد.
- المكرر بنفس المنتج بينشال (`Z350` و `z350` نفس الشي، وأول كتابة بتضل). حد الخمسة بينحسب بعد شيل المكرر.
- القائمة المبعوتة هي القائمة كاملة. ما انبعت الحقل = بلا تغيير (حتى بـ `PUT`). `[]` أو `null` = بلا نصوص. بـ multipart: `recognition_texts[]` لكل نص، و `recognition_texts` فاضي للمسح.
- الممنوع الوحيد بالرموز: `|` وحواليه فراغات، لأنه الفاصل بالإكسل. `A|B` مقبول.
- الغلط: 422 `validation_failed` بمفتاح `recognition_texts` (العدد) أو `recognition_texts.1` (نص معيّن، والرقم متل ما انبعت).

### القراءة (كل الأدوار)

قائمة نصوص دايماً، و `[]` إذا ما في: `GET /products`، `GET /products/{id}`، `GET /products/search`، `GET /products/barcode/{code}`، وجواب الإضافة والتعديل، والمنتجات يلي بترجع من `POST /products/identify` و `POST /invoices/{id}/scan`.

`q` بـ `/products/search` و `search` بـ `/products` بيلاقوا المنتج من هالنصوص، بنفس قواعد البحث (كل الكلمات لازم تكون موجودة، والرموز متل فراغ: `7018-A2` بيلاقي `REF 7018-A2`).

### التنبيه: `data.warnings` بجواب التعديل

إذا نص من المبعوتين موجود على منتج **فعّال** تاني، التعديل **بينحفظ عادي** وبيرجع تنبيه (درجات لون نفس المنتج إلها نفس النصوص). الحقل موجود دايماً بجواب `PATCH` و `PUT`، و `[]` إذا ما في تنبيه أو إذا `recognition_texts` ما انبعت. المقارنة على النص كامل، بلا فرق بين الحروف الكبيرة والصغيرة. `products` أول 5 منتجات بس، والعدد كامل بـ `products_count`.

```json
[
  {
    "code": "recognition_text_shared",
    "field": "recognition_texts",
    "text": "Filtek Z350 XT",
    "message": "النص «Filtek Z350 XT» موجود أيضاً على المنتج «بانادول 500 ملغ (24 مضغوطة)».",
    "products_count": 1,
    "products": [
      {
        "id": 1,
        "name": "بانادول 500 ملغ (24 مضغوطة)",
        "product_code": "MED-001"
      }
    ]
  }
]
```

`POST /products` ما بيرجّع `warnings`.

## 2. إكسل

بالملف عمود واحد اسمه `recognition_texts`، والنصوص مفصولة بـ ` | `:

| product_code | recognition_texts |
|---|---|
| MED-005 | `Azithro 500 \| REF 00123` |

### `GET /products/export` (أدمن ومدير عام) 🆕

بيرجّع **ملف** `.xlsx` مو JSON (الأخطاء بتضل بالشكل الموحّد). كل المنتجات غير المحذوفة، والأعمدة: `product_code`, `name`, `manufacturer`, `barcode`, `recognition_texts`. الكمية والتكلفة مو بالملف عن قصد، حتى ما يرجع ملف قديم ويخرّب المخزون. الرابط بدو توكن، فنزّلوه بـ `fetch` ثم `response.blob()`.

### `POST /products/import?type=stock` (المدير العام)

- عمود `recognition_texts` صار مقبول، لحاله مع `product_code` أو مع `quantity` و `cost`. الملف يلي فيه هالعمود ما بيلزمه `quantity` و `cost`. باقي الأعمدة متل `name` بينتركوا.
- الخانة الفاضية = بلا تغيير. لمسح نصوص منتج استعملوا `PATCH` بـ `[]`.
- نفس المعاينة و `dry_run=0`، ونفس القاعدة: أي سطر غلط بيوقف الكل، بمفتاح متل `rows.3.recognition_texts`.
- `summary.recognition_texts_changed` جديد. و `recognition_texts_before` و `recognition_texts_after` بيطلعوا بـ `changes` إذا العمود بالملف.
- رسالة النجاح صارت "تم استيراد الملف."

```json
{
  "summary": {
    "rows": 31,
    "quantity_changed": 0,
    "cost_changed": 0,
    "recognition_texts_changed": 1,
    "unchanged": 30,
    "errors_count": 0
  },
  "changes": [
    {
      "row": 2,
      "product_id": 5,
      "product_code": "MED-005",
      "name": "أزيترومايسين 500 ملغ (3 حبات)",
      "quantity_before": 120,
      "quantity_after": 120,
      "cost_before": 1.8,
      "cost_after": 1.8,
      "recognition_texts_before": [],
      "recognition_texts_after": [
        "Azithro 500",
        "REF 00123"
      ]
    }
  ]
}
```

أمر `products:import` (ملف الأمين) بيقبل نفس العمود اختياري كمان.

<a id="v15"></a>
# نسخة v15 (2026-12-27)

ولا رابط أو حقل انحذف أو تغيّر اسمه أو نوعه. في migration وحدة (`2026_12_27_100000_create_units_tables`) للوحدات (القسم 7). الأمثلة من أجوبة حقيقية من سيرفر تجربة (MySQL 8).

## 1. تغييرات بالسلوك

| # | شو تغيّر | قبل | هلق |
|---|---|---|---|
| 15.1 | "اليوم" وفلاتر التاريخ وكل التقارير | يوم UTC | يوم **دمشق** (`Asia/Damascus`). الأوقات بالقاعدة وبالـ JSON ضلت UTC |
| 15.2 | إنهاء المسودة (`finalize`) | ما بيفحص أقل سعر | 422 `below_min_price` إذا في سطر تحت الحد. الفحص بصلاحية **يلي عم ينهي**: إذا المدير العام نزّل سعر تحت الحد بمسودة، هو يلي بينهيها |
| 15.3 | الدخول بكلمة السر `password` على السيرفر | بيمشي | 403 `account_disabled`. وممنوع تنحط لأي مستخدم (422) |
| 15.4 | كل الرسائل | فيها عامية | فصحى بسيطة، وأسماء الأسعار من الفئة، والمبالغ منسّقة (القسم 4) |
| 15.5 | `role_label` | `أدمن (ريسبشن)`، `وركر (بائع)` | `أدمن`، `عامل`. (`سوبر أدمن` متل ما هو) |
| 15.6 | `price_tier_label` على الفاتورة والزبون | `السعر الأول` / `السعر الثاني` | `سعر 1` / `سعر 2` (الفاتورة ممكن فيها أكتر من فئة، فما إلها اسم واحد) |
| 15.7 | `tier_label` على المنتج والبحث | `السعر الأول` | اسم السعر حسب الفئة: `سعر الطبيب` |
| 15.8 | `payment_status` بفلتر الفواتير | قيمة وحدة | قيمة وحدة أو قائمة بفاصلة: `unpaid,partial` |

## 2. روابط جديدة

### `GET /products?needs_completion=1&reason=<r>` (أدمن وسوبر أدمن)

المنتجات يلي بحاجة لإكمال، بنفس شكل قائمة المنتجات. `reason` اختياري، وبدونه بيطلع كل منتج عندو سبب واحد عالأقل. بيشتغل مع كل فلاتر القائمة (`search`, `category_id`, `category_key`, `manufacturer`, `is_active`, `low_stock`).

| `reason` | يعني |
|---|---|
| `missing_prices` | واحد من السعرين ناقص (بعملة المنتج) |
| `cost_missing` | بلا تكلفة. للسوبر أدمن بس، والأدمن 403 |
| `no_images` | ولا صورة |
| `no_description` | الوصف فاضي |
| `out_of_stock` | الكمية صفر أو أقل |
| `general_subcategory` | بتصنيف فرعي آخر كلمة باسمه "عام" (بشري عام، أسنان عام) |

سبب مو معروف: 422 `validation_failed`. الوركر: 403.

```
GET /api/v1/products?needs_completion=1&reason=missing_prices&per_page=15
```
```json
{
  "success": true, "code": 200, "message": "تم جلب البيانات بنجاح.",
  "data": {
    "items": [
      { "id": 33, "name": "مطاط لاسكود", "missing_prices": ["second"], "cost_missing": true, "...": "باقي حقول المنتج" }
    ],
    "pagination": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 }
  }
}
```

### `GET /products/needs-completion/counts` (أدمن وسوبر أدمن)

```
GET /api/v1/products/needs-completion/counts?is_active=1
```
```json
{
  "success": true, "code": 200, "message": "تم جلب البيانات بنجاح.",
  "data": {
    "all": 7, "missing_prices": 1, "cost_missing": 1, "no_images": 6,
    "no_description": 3, "out_of_stock": 0, "general_subcategory": 0
  }
}
```
- العدد على نفس فلاتر القائمة المبعوتة.
- `all` = منتجات عندها سبب واحد عالأقل، مو مجموع الأرقام (المنتج ممكن ينعد بأكتر من سبب).
- للأدمن: `cost_missing` مو موجود، ومو محسوب بـ `all`.
- اللوحة كانت متوقعة `needs_completion_counts` جوّا جواب القائمة. الرقم صار برابط لحاله متل ما انطلب، حتى ما تنعد بكل فتحة صفحة.

## 3. حقول جديدة

### أسماء السعرين (BF-42)
`main_category_id`، `first_price_label`، `second_price_label` على: سطور الفاتورة (`items[]`)، البحث الفوري، المنتج، ونتائج البحث بالصورة (`matches[]`). الفئات الجديدة `category_key` تبعها `null`، فاعتمدوا على هالحقول. الاسم متل ما هو محفوظ بالفئة (`طبيب`)، و `null` إذا المنتج بلا فئة.

```
GET /api/v1/products/search?q=جهاز&category_key=medical_devices
```
```json
{
  "id": 20, "name": "جهاز قياس سكر + 10 شرائح",
  "category_key": "medical_devices",
  "main_category_id": 6, "first_price_label": "صيدلي", "second_price_label": "عموم",
  "price": { "tier": "first", "tier_label": "سعر الصيدلي", "usd": 19.50, "syp": 2590 }
}
```
سطر فاتورة:
```json
{
  "id": 33, "product_id": 4, "product_name": "أموكسيسيلين 500 ملغ (16 كبسولة)", "quantity": 3, "price_tier": "first",
  "category_key": "human", "main_category_id": 1, "first_price_label": "طبيب", "second_price_label": "عموم",
  "adjusted_unit_price": { "usd": 1.75, "syp": 230 }
}
```

### `GET /reports/debt-aging`: ‏`share_percent`
حصة كل فترة من مجموع الديون (بالدولار)، خانتين. إذا ما في ديون: `0`.
```json
{ "bucket": "0_30", "label": "حتى 30 يوماً", "invoices_count": 6, "debt": { "usd": 187.05, "syp": 27960 }, "share_percent": 100 }
```

### `GET /reports/dashboard`: ‏`exchange_rate.change_30d`
السعر الحالي ناقص السعر يلي كان ماشي قبل 30 يوم، بإشارته (موجب = الدولار غلي). `null` إذا ما كان في سعر مسجّل وقتها.
```json
"exchange_rate": { "usd_to_syp": 133, "change_30d": -17, "set_at": "2026-12-27T10:04:43+00:00", "set_by": "ريم (الريسبشن)" }
```

### كل الديون بطلب واحد (BF-46)
```
GET /api/v1/invoices?status=final&payment_status=unpaid,partial     كل فاتورة لسا عليها دين
GET /api/v1/invoices?status=final&payment_status=partial            المدفوعة جزئياً بس
```
ابعتوا `status=final` معها: المسودات كمان `unpaid`.
قيمة غلط: 422 `validation_failed`.

## 4. الرسائل

- الأسعار باسم الفئة: `سعر الطبيب`، `سعر الطالب`، `سعر العموم`، `سعر الصيدلي`. اسم من أكتر من كلمة: `سعر «نقابة الأطباء»`. منتج بلا فئة أو فئة بلا أسماء: `سعر 1` / `سعر 2`.
- المبالغ: `$40.50` و `526,500 ل.س`.
- لا تعتمدوا على نص الرسالة بالكود، `error_code` ما تغيّر.

| `error_code` / المكان | قبل | هلق |
|---|---|---|
| `below_min_price` | أقل سعر مسموح للمنتج «...» هو 9.85$ (1310 ل.س). | أقل سعر مسموح لبيع «حليب نان 1 (400 غ)» بسعر الصيدلي هو $9.85 (1,310 ل.س). |
| `price_missing` | المنتج «...» ما إلو السعر الثاني، فما فيك تبيعو فيه... | المنتج «مثقب» ليس له سعر الطالب. اختر السعر الآخر إن وُجد، أو اطلب من المدير العام تحديد هذا السعر. |
| `amount_exceeds_due` | ... (2,000.00 $ = 300,000 ل.س). | المبلغ أكبر من المتبقي على الفاتورة: $2,000.00 (300,000 ل.س). |
| `summary` بالفاتورة والديون | دفع 500 من 2000 $ (75000 من 300000 ل.س) | المدفوع $500.00 من أصل $2,000.00 (75,000 ل.س من أصل 300,000 ل.س) |
| `forbidden` (فاتورة غيرك) | هي الفاتورة مو إلك... | هذه الفاتورة ليست لك، يمكنك عرض الفواتير التي بعتها فقط. |
| `invoice_edit_forbidden` | تعديل الفاتورة بعد إنهائها للسوبر أدمن بس. | تعديل الفاتورة بعد إنهائها متاح للمدير العام فقط. |
| `below_cost` | ... وما عندك صلاحية تبيع بأقل من التكلفة. | السعر أقل من سعر التكلفة، وليس لديك صلاحية البيع بأقل من التكلفة. |
| `invoice_replaced` | هي الفاتورة انلغت وطلعت بدالها فاتورة جديدة... | أُلغيت هذه الفاتورة وصدرت بدلاً منها فاتورة جديدة، استخدم الفاتورة الجديدة. |
| معاينة الاستيراد | معاينة بس، ما انحفظ شي. | هذه معاينة فقط، ولم يُحفظ أي تغيير. |
| `debt-aging` `label` | لحد 30 يوم / من 31 لـ 60 يوم / أكتر من 90 يوم | حتى 30 يوماً / من 31 إلى 60 يوماً / أكثر من 90 يوماً |

```
POST /api/v1/invoices      {"items": [{"product_id": 31, "quantity": 1, "adjusted_unit_price": 9}], "payment_mode": "full"}
```
```json
{
  "success": false, "code": 422,
  "message": "أقل سعر مسموح لبيع «حليب نان 1 (400 غ)» بسعر الصيدلي هو $9.85 (1,310 ل.س).",
  "data": {
    "error_code": "below_min_price",
    "errors": { "items.0.adjusted_unit_price": ["أقل سعر مسموح لبيع «حليب نان 1 (400 غ)» بسعر الصيدلي هو $9.85 (1,310 ل.س)."] }
  }
}
```

## 5. أقل سعر بيع: وين بينفحص

للعامل والأدمن، والمدير العام مستثنى. **أقل سعر بالضبط مقبول.**

| الطريق | |
|---|---|
| إضافة منتج للمسودة (رقم، باركود، صورة) | مفحوص |
| `PATCH` سعر سطر بالمسودة | مفحوص |
| تبديل `price_tier` لسطر مع سعر مكتوب | مفحوص على حد السعر الجديد. بلا سعر مكتوب: السطر بياخد سعر القائمة الجديد |
| تبديل `price_tier` لكل الفاتورة، و `PUT /invoices/{id}/prices`، و `POST /invoices` | مفحوص |
| `POST /invoices/{id}/finalize` | **انضاف بـ v15** (الخطأ على المفتاح `items`) |
| تعديل فاتورة نهائية | للمدير العام بس، غيره 403 `invoice_edit_forbidden` |
| المرتجع والفاتورة البديلة | ما بيقبلوا سعر: بياخدوا سعر البيع المحفوظ |

أقصى خصم (`first/second_max_discount_percent`): بيحدده المدير العام بس، والأدمن 403.

## 6. توضيحات بلا تغيير

- `GET /products?category_key=...` بيرجّع المنتج **كامل** من v14. مثال الشكل المختصر بكولكشن v14 كان محطوط غلط تحت هالطلب، وانشال. الشكل المختصر هو `/products/search` بس.
- استيراد الكميات: `cost_before` و `cost_after` دايماً **بالدولار** (BF-45).
- الـ CORS بيقبل `https://dental-admin-du0.pages.dev` و `http://localhost:5173`. اسم تاني: `CORS_ALLOWED_ORIGINS` بـ Railway.

## 7. وحدات القياس والتعبئة

اختيارية لكل منتج. **منتج بلا وحدات بيضل متل قبل بالضبط**: `units` = `[]`، وعلى السطور `product_unit_id` و `unit_name` = `null` و `unit_factor` = 1.

القاعدة: **المخزون وتكلفة المنتج وعدد المبيع بالتقارير دايماً بالوحدة الأساسية.** السطر بيحفظ وحدته، والمخزون بينقص أو بيزيد `quantity × unit_factor`.

### شو لازم يعمل التطبيق واللوحة

1. الوحدات بتوصل مع المنتج بحقل `units` (قائمة المنتجات، المنتج، البحث، الباركود، الصورة). إذا فيها أكتر من وحدة، اعرضوها للاختيار. الافتراضي يلي `is_base` فيها `true`.
2. ابعتوا `product_unit_id` = `units[].id` (**مو** `unit_id`). بلاه بينباع بالوحدة الأساسية.
3. إذا انقرأ باركود: `matched_unit` هي وحدة الباركود، فاختاروها لحالها.
4. على السطر اعرضوا `quantity` مع `unit_name`، والسعر للوحدة نفسها.
5. المنتج نفسه ممكن يطلع بسطرين (علبة وقطعة). بالمرتجع ابعتوا `invoice_item_id` دايماً.

### الروابط

| الرابط | مين | شو |
|---|---|---|
| `GET /units` | الكل | القائمة: `id, name, is_active`. اعرضوا الفعّالة بس عند تعريف منتج |
| `POST /units` | المدير العام | `{"name": "مشط"}` |
| `PATCH /units/{id}` | المدير العام | الاسم أو `is_active`. ما في حذف. المعطّلة بتضل على المنتجات يلي مستعملتها |

### تعريف وحدات منتج (أدمن ومدير عام)

بنفس `POST /products` و `PUT/PATCH /products/{id}`:

```json
{
  "first_price": 1, "second_price": 1.2, "barcode": "P396065",
  "units": [
    { "unit_id": 1, "factor": 1, "is_base": true },
    { "unit_id": 2, "factor": 10, "first_price": 9, "second_price": 11, "barcode": "B396065" },
    { "unit_id": 8, "factor": 40, "first_price": 34, "second_price": 42, "barcode": "C396065" }
  ]
}
```

- لحد 3 وحدات: أساسية وحدة (معاملها 1) ووحدتين (2 أو أكتر، وما بيتكرر المعامل).
- سعر وباركود وأقصى خصم الوحدة الأساسية **هنن تبع المنتج نفسه**. فيكم تبعتوهم بأي مكان من التنين، وإذا انبعتوا بقيمتين مختلفتين: 422.
- `units` هي القائمة كاملة: الوحدة يلي مو فيها بتنشال وباركودها بيتحرر. ما انبعتت `units` = ما بيتغير شي. `[]` = بلا وحدات.
- حقل ما انبعت لوحدة موجودة بيضل متل ما هو (السعر، الباركود، الخصم).
- أسعار الوحدات بعملة المنتج `price_currency`، وبتتحول معه إذا تغيّرت.
- الباركود فريد بين كل المنتجات وكل الوحدات.
- أقصى خصم الوحدة: المدير العام بس (الأدمن 403). `null` = نفس نسبة المنتج، `100` = بلا حد.
- `initial_stock` وتعديل المخزون واستيراد الكميات من الإكسل: بالوحدة الأساسية.

الجواب (المدير العام، و `cost` ما بيطلع لغيره):

```
GET /api/v1/products/31
```
```json
{
  "id": 31, "barcode": "P396065", "stock_quantity": 43,
  "stock_breakdown": [{ "name": "كرتونة", "qty": 1 }, { "name": "قطعة", "qty": 3 }],
  "units": [
    {
      "id": 1, "unit_id": 1, "name": "قطعة", "factor": 1, "is_base": true, "barcode": "P396065",
      "prices": { "cost": { "usd": 0.50, "syp": 80 }, "first": { "usd": 1.00, "syp": 150 }, "second": { "usd": 1.20, "syp": 180 } },
      "min_prices": { "first": null, "second": null }, "missing_prices": [],
      "first_max_discount_percent": null, "second_max_discount_percent": null, "sort_order": 0
    },
    {
      "id": 2, "unit_id": 2, "name": "علبة", "factor": 10, "is_base": false, "barcode": "B396065",
      "prices": { "cost": { "usd": 5.00, "syp": 750 }, "first": { "usd": 9.00, "syp": 1350 }, "second": { "usd": 11.00, "syp": 1650 } },
      "min_prices": { "first": null, "second": null }, "missing_prices": [],
      "first_max_discount_percent": null, "second_max_discount_percent": null, "sort_order": 1
    }
  ]
}
```
(المثال مقصوص: الكرتونة وباقي حقول المنتج.)

`GET /products/barcode/{code}` و `POST /products/identify` فيهم كمان `matched_unit`: الوحدة يلي انقرأ باركودها، بنفس الشكل، أو `null`. والبحث السريع بيلاقي باركود العلبة. و `needs_completion&reason=missing_prices` بيشمل وحدة ناقصها سعر.

### البيع

`product_unit_id` اختياري بـ: إضافة سطر، تعديل سطر المسودة، `POST /invoices` (لكل `items`)، المسح والتأكيد. بالصورة بينباع بالوحدة الأساسية إلا إذا انقرأ باركود العلبة أو انبعت `product_unit_id`.

```
POST /api/v1/invoices/13/items      {"product_id": 31, "product_unit_id": 2, "quantity": 1}
```
السطر بالجواب (الحقول الجديدة: `product_unit_id, unit_name, unit_factor, base_quantity`):
```json
{
  "id": 34, "product_id": 31, "product_name": "كمامات طبية",
  "product_unit_id": 2, "quantity": 1, "unit_name": "علبة", "unit_factor": 10, "base_quantity": 10,
  "price_tier": "first", "returned_quantity": 0, "returnable_quantity": 1,
  "adjusted_unit_price": { "usd": 9.00, "syp": 1350 }, "adjusted_line_total": { "usd": 9.00, "syp": 1350 }
}
```

- إضافة نفس المنتج بنفس الوحدة بتزيد الكمية. بوحدة تانية بيصير سطر لحالو.
- تبديل وحدة سطر: `PATCH /invoices/draft/{id}/items/{item}` مع `{"product_unit_id": 3}`. بالمسودة بس، والسعر بيصير سعر قائمة الوحدة الجديدة إلا إذا انبعت `adjusted_unit_price`.
- الاسم والمعامل والسعر محفوظين على السطر: إذا تغيّر المعامل بعدين، الفاتورة القديمة ومرتجعها ما بيتأثروا.
- أقل سعر، والسعر الناقص، والبيع تحت التكلفة: كلهم لوحدة السطر.
- نقص المخزون بينحسب بالوحدة الأساسية: `المخزون غير كافٍ للمنتج «كمامات طبية» (المتاح: 100 قطعة).`

### المرتجع

`quantity` بوحدة السطر، والمخزون بيرجع `quantity × unit_factor`. ما في إرجاع جزء من علبة. الباركود بيختار سطر وحدته، والصورة إذا في أكتر من سطر بترجع `needs_confirmation` مع السطور (فيهم `unit_name` و `unit_factor`).

### الشراء

`product_unit_id` اختياري لكل سطر، أو باركود العلبة. `unit_cost` **سعر الوحدة نفسها**، والمخزون بيزيد `quantity × unit_factor`، وتكلفة المنتج = `unit_cost ÷ unit_factor`. `first_price` و `second_price` على السطر بيحدّثوا سعر الوحدة نفسها. `total_quantity` بالوحدة الأساسية.

```
POST /api/v1/purchases   {"items": [{"product_id": 31, "product_unit_id": 2, "quantity": 2, "unit_cost": 5}, {"barcode": "C396065", "quantity": 1, "unit_cost": 20}]}
```
علبتين وكرتونة: `total_quantity` = 60، والمخزون من 43 صار 103، وتكلفة القطعة $0.50.

### التقارير

`units_sold` بالوحدة الأساسية (علبة من 10 = 10). المبيعات والتكلفة والربح من سعر وتكلفة وحدة السطر.

### أكواد خطأ جديدة (كلها 422)

| `error_code` | إيمتى | شو يعمل التطبيق |
|---|---|---|
| `base_unit_locked` | تبديل الوحدة الأساسية والمخزون مو صفر | يعرض الرسالة. لازم يتصفّر المخزون أول |
| `unit_draft_only` | تبديل وحدة سطر بفاتورة نهائية | يعرض الرسالة |
| `unit_already_in_invoice` | في سطر تاني لنفس المنتج بهالوحدة | يعدّل كمية هداك السطر |
| `unit_changed` | تبديل `price_tier` لسطر تغيّر معامل وحدته بعد ما انضاف | يبعت `product_unit_id` من جديد مع `price_tier` |
| `return_line_ambiguous` | مرتجع بـ `product_id` والمنتج بأكتر من سطر | يبعت `invoice_item_id` |

<a id="v14"></a>
# نسخة v14 (2026-12-24)

ولا رابط أو حقل قديم انحذف أو تغيّر اسمه أو نوعه. كل الحقول الجديدة إضافة.

## 1. تغييرات بالسلوك

| # | شو تغيّر | قبل | هلق |
|---|---|---|---|
| 14.1 | `price_currency: syp` بإضافة أو تعديل منتج | السعر بيتحوّل لدولار ويتقرّب (665 بتصير 670) وبيتحرك مع الصرف | المنتج بيصير مسعّر بالليرة: السعر بيضل **متل ما انكتب** (665)، والدولار بينحسب من الصرف الحالي |
| 14.2 | `price_currency` ما انبعت بالتعديل | دولار | **عملة المنتج الحالية** (المنتج الجديد: دولار) |
| 14.3 | الليرة بالـ JSON | دايماً من مضاعفات 10 | للمنتج المسعّر بالليرة ممكن تكون `127` أو `8.4` |
| 14.4 | سعر أو تكلفة = 0 | سعر صفر | **ناقص**. بيضل يطلع `{usd: 0, syp: 0}` بس اسمه بـ `missing_prices`، والبيع فيه 422 `price_missing` |
| 14.5 | منتج بلا تكلفة | التكلفة صفر | ما بينطبق عليه `below_cost`، وما بيدخل بتقرير الهامش |
| 14.6 | `GET /reports/margin` | كل المبيعات | بس يلي تكلفتهم معروفة، والباقي بـ `excluded_without_cost` |
| 14.7 | سعر أقل من أقصى خصم (أدمن أو وركر) | مقبول | 422 `below_min_price`. السوبر أدمن مستثنى |
| 14.8 | المرتجع كاش بالليرة | مقرّب لأقرب 10 | نفس المبلغ المدفوع بالضبط (127 بترجع 127) |

## 2. روابط جديدة

| الطريقة | الرابط | الدور | شو بيعمل |
|---|---|---|---|
| POST | `/products/import?type=stock` | سوبر | كميات وتكلفة من إكسل: معاينة، ومع `dry_run=0` حفظ |
| PATCH | `/products/bulk` | سوبر | `{product_ids, category_id}`: نقل منتجات كتير لفئة |
| GET | `/reports/daily-sales?date=` | **الكل** | مبيعات اليوم: سوبر وأدمن كل البياعين، والوركر مبيعاته بس |
| GET | `/reports/categories?from=&to=` | سوبر | المبيعات حسب الفئة الرئيسية |

## 3. حقول جديدة

**المنتج** (`GET/POST/PUT/PATCH /products`، الباركود، البحث بالصورة):

| الحقل | القيمة |
|---|---|
| `price_currency` | `usd` أو `syp`: العملة يلي المنتج مسعّر فيها |
| `missing_prices` | `[]` أو `["first"]` أو `["second"]` أو التنين |
| `cost_missing` | `true/false`، للسوبر أدمن بس |
| `first_max_discount_percent` / `second_max_discount_percent` | رقم من 0 لـ 100، أو `null` = بلا حد |
| `min_prices` | `{first, second}`: كل واحد `{usd, syp}` أو `null` = بلا حد |

بالإرسال: `price_currency`، `cost_currency` (اختياري، الافتراضي نفس `price_currency`)، والحدّين (سوبر أدمن بس، غيره 403). بالتعديل السعر بيقبل `null`.

**البحث الفوري** (`/products/search`): `price_currency`، `price_missing`، `min_price`.

**التقارير**: `units_without_cost` بكل سطر أرباح (قطع تكلفتها مو معروفة ومحسوبة صفر بالربح)، `products_without_cost` بـ `/reports/inventory`، `cost_missing` بالجامد، `excluded_without_cost {products_count, units_sold, revenue}` بالهامش.

**حركات المخزون**: `type` صار فيها `import`.

### لوحة بتبعت الدولار دايماً
منتج مسعّر بالليرة وانبعت `price_currency: usd` مع **نفس** أسعار الدولار يلي رجعت من السيرفر: بيضل مسعّر بالليرة (ما حدا غيّر السعر). إذا تغيّر سعر واحد عالأقل بيصير مسعّر بالدولار. لتبديل العملة لحالها: `PATCH {"price_currency": "usd"}`.

### استيراد الكميات
`multipart/form-data`: `file` (‎.xlsx لحد 5 ميغا) و `dry_run` (الافتراضي معاينة). أول ورقة، وأول سطر: `product_code`, `quantity`, `cost`، و `cost_currency` اختياري (USD أو SYP).

- `quantity` = الكمية المعدودة هلق، مو زيادة. البضاعة يلي بمسودات مفتوحة طالعة من المخزون أصلاً.
- خانة فاضية = بلا تغيير، وتكلفة 0 متل الفاضية.

```json
{
  "success": true,
  "code": 200,
  "message": "معاينة بس، ما انحفظ شي.",
  "data": {
    "dry_run": true,
    "summary": { "rows": 3, "quantity_changed": 1, "cost_changed": 1, "unchanged": 0, "errors_count": 2 },
    "changes": [
      { "row": 2, "product_id": 31, "product_code": "BABY-001", "name": "حليب نان 1 (400 غ)",
        "quantity_before": 50, "quantity_after": 60, "cost_before": 7.2, "cost_after": 7.5 }
    ],
    "errors": [
      { "row": 3, "product_code": "99999", "message": "ما في منتج بهالرمز." }
    ]
  }
}
```

وقت الحفظ أي سطر غلط بيوقف الكل: 422 `import_has_errors` ومفاتيح `errors` متل `rows.3.product_code`.

### مبيعات اليوم
```json
{
  "date": "2026-12-24",
  "scope": "all",
  "total": { "invoices_count": 5, "units_sold": 16, "revenue": { "usd": 52.00, "syp": 6910 } },
  "sellers": [
    { "seller_id": 4, "seller_name": "لين (وركر)", "invoices_count": 1, "units_sold": 2, "revenue": { "usd": 30.80, "syp": 4090 } }
  ]
}
```
`scope`: `all` أو `own`. ما فيها تكلفة ولا ربح. مرتجعات نفس اليوم مطروحة. اليوم كان بتوقيت UTC، ومن v15 بتوقيت دمشق.

## 4. أكواد خطأ جديدة

| `error_code` | HTTP | إيمتى |
|---|---|---|
| `price_missing` | 422 | بيع بسعر (أول/ثاني) المنتج ما إلو ياه |
| `below_min_price` | 422 | السعر أقل من أقصى خصم مسموح |
| `import_file_invalid` | 422 | ملف مو مقروء أو ناقصه أعمدة |
| `import_has_errors` | 422 | في أسطر غلط وما انحفظ شي |

## 5. CORS

الافتراضي صار `http://localhost:5173` و `https://dental-admin-du0.pages.dev`. إذا `CORS_ALLOWED_ORIGINS` محطوط بـ Railway فهو يلي بيمشي.

<a id="v13"></a>
# نسخة v13 (2026-12-23)

المقارنة مع كولكشن v12. الشكل العام ما تغيّر: `{ success, code, message, data }`، والخطأ فيه `data.error_code` و `data.errors`.
ولا حقل أو رابط قديم انحذف أو تغيّر اسمه، ما عدا الحقول المخفية عن الأدمن (بند 1.4).
الأمثلة مأخوذة من أجوبة حقيقية من سيرفر تجربة، والباقي كله بالكولكشن.

## 1. تغييرات لازم التطبيق واللوحة ينتبهولها (بتغيّر سلوك قديم)

| # | شو تغيّر | قبل | هلق | مين بيتأثر |
|---|---|---|---|---|
| 1.1 | تقريب الليرة لأقرب 10 | 395 بتضل 395 | 395 بتصير **400** (5 وأكثر لفوق، أقل من 5 لتحت). الفواتير القديمة ما تغيّرت | الكل |
| 1.2 | الدولار خانتين دايماً | `1.8` أو `7` | `1.80` و `7.00` (لسا رقم JSON مو نص) | الكل |
| 1.3 | سعر السطر الجديد | حسب `price_tier` الزبون | بيبدأ **أول** دايماً، والبياع بيبدّل كل سطر لحالو | التطبيق |
| 1.4 | فواتير الشراء للأدمن | `total` و `unit_cost` و `line_total` بتبين | هالمفاتيح **مو موجودة** للأدمن، للسوبر أدمن بس | التطبيق |
| 1.5 | `payment_mode: partial` بالبيع | مقبول | **422 `validation_failed`**. البيع `full` أو `debt` بس، والدفعات بعدين | الكل |
| 1.6 | `unpaid`/`debt` بدون زبون | كان بيمشي ببعض الحالات | 422 `customer_required` | التطبيق |
| 1.7 | المسودة إلها مدة | بتضل مفتوحة | بتنتهي عند `expires_at` (120 دقيقة) وبيرجع مخزونها، وبعدها 404 `draft_not_found` | التطبيق |
| 1.8 | إلغاء فاتورة نهائية | أدمن | سوبر أدمن بس، و `reason` إجباري | اللوحة |
| 1.9 | حساب موقوف | 401 أو 403 عام | 403 `account_disabled` على الـ login وعلى أي طلب | الكل |
| 1.10 | فئة رئيسية جديدة / أسماء الأسعار | أدمن | سوبر أدمن بس | اللوحة |
| 1.11 | فلتر بقيمة غلط | كان بينتجاهل أو 500 | 422 `validation_failed` | الكل |
| 1.12 | أكواد خطأ أدق | `validation_failed` لكل شي | كود خاص (القائمة بالقسم 5). أخطاء الحقول ضلّت `validation_failed` | الكل |
| 1.13 | 405 | `data: null` | `data.error_code = method_not_allowed` | الكل |
| 1.14 | `price_tier` على فاتورة نهائية | كان بينتجاهل | 422 `price_tier_draft_only` إذا القيمة مختلفة | اللوحة |

## 2. روابط جديدة

| الطريقة | الرابط | الدور | شو بيعمل |
|---|---|---|---|
| PATCH | `/invoices/draft/{id}/items/{item}` | صاحب المسودة، أدمن، سوبر | `price_tier` أو `quantity` أو `adjusted_unit_price` لسطر |
| DELETE | `/invoices/draft/{id}/items/{item}` | نفسهم | حذف سطر وبيرجع مخزونه |
| PATCH | `/products/{id}` | أدمن، سوبر | بس الحقول المبعوتة (مثلاً `is_active`) |
| PATCH | `/products/{id}/images` | أدمن، سوبر | `order` و/أو `primary_id` |
| DELETE | `/products/{id}/images/{image}` | أدمن، سوبر | حذف صورة |
| PATCH | `/users/{id}` | سوبر | بس الحقول المبعوتة |
| PUT | `/users/{id}/password` | سوبر | كلمة سر جديدة، وبيطلع من كل الأجهزة |
| GET | `/reports/stagnant-products` | سوبر | الجامد |
| GET | `/reports/debt-aging` | سوبر | أعمار الديون |
| GET | `/reports/price-edits` | سوبر | تعديلات الأسعار لكل بياع |
| GET | `/reports/margin` | سوبر | هامش الربح الكلي وحسب الفئة |

الروابط القديمة `/invoices/{id}/items/{item}` (PATCH و DELETE) لسا شغّالة للمسودة وللفاتورة النهائية.

### سعر سطر بالمسودة
`PATCH /invoices/draft/{id}/items/{item}`
الطلب:

```json
{
  "price_tier": "second"
}
```

الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم التعديل بنجاح.",
  "data": {
    "id": 13,
    "invoice_number": "INV-202612-00013",
    "status": "draft",
    "status_label": "مسودة",
    "price_tier": "first",
    "price_tier_label": "السعر الأول",
    "exchange_rate": 133,
    "customer": {
      "id": 11,
      "name": "د. ياسر عبد الله",
      "shop_name": "صيدلية الحياة",
      "price_tier": "second",
      "price_tier_label": "السعر الثاني",
      "phone": "0944999777"
    },
    "seller": {
      "id": 3,
      "name": "سامر (وركر)"
    },
    "totals": {
      "adjusted": { "usd": 58.40, "syp": 7840 }
    },
    "payment_status": "unpaid",
    "payment_status_label": "دين",
    "payment": {
      "status": "unpaid",
      "status_label": "دين",
      "paid": { "usd": 0.00, "syp": 0 },
      "due": { "usd": 58.40, "syp": 7840 },
      "summary": "دفع 0 من 58.4 $ (0 من 7840 ل.س)",
      "due_date": null,
      "is_overdue": false
    },
    "returns": {
      "window_days": 30,
      "deadline": null,
      "is_window_open": false,
      "returned": { "usd": 0.00, "syp": 0 }
    },
    "reissue": {
      "reason": null,
      "reason_label": null,
      "replaces": null,
      "replaced_by": null
    },
    "notes": null,
    "items": [
      {
        "id": 33,
        "product_id": 4,
        "product_name": "أموكسيسيلين 500 ملغ (16 كبسولة)",
        "quantity": 4,
        "price_tier": "second",
        "category_key": "human",
        "returned_quantity": 0,
        "returnable_quantity": 4,
        "adjusted_unit_price": { "usd": 1.40, "syp": 190 },
        "adjusted_line_total": { "usd": 5.60, "syp": 760 }
      },
      {
        "id": 34,
        "product_id": 2,
        "product_name": "بروفين 400 ملغ (30 حبة)",
        "quantity": 2,
        "price_tier": "first",
        "category_key": "human",
        "returned_quantity": 0,
        "returnable_quantity": 2,
        "adjusted_unit_price": { "usd": 1.40, "syp": 190 },
        "adjusted_line_total": { "usd": 2.80, "syp": 380 }
      }
    ],
    "payments": [],
    "history": [],
    "expires_at": "2026-12-23T11:05:35+00:00",
    "finalized_at": null,
    "created_at": "2026-12-23T09:05:35+00:00"
  }
}
```


### صور المنتج
الإضافة: `images[]` (multipart) مع `POST /products`، أو `POST /products/{id}` ومعها `_method=PATCH`. لحد 6 صور، 4 ميغا للصورة. الحقل القديم `image` لسا شغّال وبيبدّل الصورة الأساسية.

`PATCH /products/{id}/images`
الطلب:

```json
{
  "primary_id": {{image2_id}}
}
```

الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم التعديل بنجاح.",
  "data": {
    "id": 31,
    "name": "حليب نان 1 (400 غ)",
    "product_code": "BABY-001",
    "manufacturer": "Nestle",
    "barcode": "6291000009990",
    "description": null,
    "image_url": "http://127.0.0.1:8000/storage/products/CIEJnhIjZcc56o7yk6d68CEWsjYOKzabDmEYLL8C.jpg",
    "images": [
      {
        "id": 27,
        "url": "http://127.0.0.1:8000/storage/products/bxs2rcNyaklWmZbmTnQVsRtXwqmnOUc3DEPzGDbP.jpg",
        "sort_order": 0,
        "is_primary": false
      },
      {
        "id": 28,
        "url": "http://127.0.0.1:8000/storage/products/CIEJnhIjZcc56o7yk6d68CEWsjYOKzabDmEYLL8C.jpg",
        "sort_order": 1,
        "is_primary": true
      }
    ],
    "category_key": null,
    "category": {
      "id": 8,
      "key": null,
      "name": "حليب أطفال وأغذية",
      "parent": {
        "id": 7,
        "key": null,
        "name": "مستحضرات أطفال"
      }
    },
    "prices": {
      "first": { "usd": 10.50, "syp": 1400 },
      "second": { "usd": 8.70, "syp": 1160 }
    },
    "stock_quantity": 40,
    "min_stock_alert": 5,
    "is_low_stock": false,
    "is_active": true,
    "created_at": "2026-12-23T09:05:34+00:00"
  }
}
```

الجواب (422):

```json
{
  "success": false,
  "code": 422,
  "message": "المنتج بيقبل 6 صور كحد أقصى.",
  "data": {
    "error_code": "too_many_images",
    "errors": {
      "images": [
        "المنتج بيقبل 6 صور كحد أقصى."
      ]
    }
  }
}
```


### كلمة السر
`PUT /users/{id}/password`
الطلب:

```json
{
  "password": "new-password-1"
}
```

الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم تغيير كلمة المرور، ولازم يسجّل دخول من جديد.",
  "data": {
    "id": 5,
    "name": "باسل (وركر)",
    "email": "worker3@example.com",
    "phone": "0933000010",
    "role": "worker",
    "role_label": "وركر (بائع)",
    "is_active": true
  }
}
```


### إلغاء فاتورة نهائية
`POST /invoices/{id}/cancel`
الطلب:

```json
{
  "reason": "انعملت بالغلط"
}
```

الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تمت العملية بنجاح.",
  "data": {
    "id": 17,
    "invoice_number": "INV-202612-00017",
    "status": "cancelled",
    "status_label": "ملغاة",
    "price_tier": "first",
    "price_tier_label": "السعر الأول",
    "exchange_rate": 133,
    "customer": {
      "id": 2,
      "name": "د. منى حداد",
      "shop_name": "مستوصف الأمل",
      "price_tier": "first",
      "price_tier_label": "السعر الأول",
      "phone": "0500000001"
    },
    "seller": {
      "id": 2,
      "name": "ريم (الريسبشن)"
    },
    "totals": {
      "real": { "usd": 1.15, "syp": 150 },
      "adjusted": { "usd": 1.15, "syp": 150 }
    },
    "payment_status": "unpaid",
    "payment_status_label": "دين",
    "payment": {
      "status": "unpaid",
      "status_label": "دين",
      "paid": { "usd": 0.00, "syp": 0 },
      "due": { "usd": 1.15, "syp": 150 },
      "summary": "دفع 0 من 1.15 $ (0 من 150 ل.س)",
      "due_date": null,
      "is_overdue": false
    },
    "returns": {
      "window_days": 30,
      "deadline": "2027-01-22T23:59:59+00:00",
      "is_window_open": false,
      "returned": { "usd": 0.00, "syp": 0 }
    },
    "reissue": {
      "reason": null,
      "reason_label": null,
      "replaces": null,
      "replaced_by": null
    },
    "notes": null,
    "items": [
      {
        "id": 39,
        "product_id": 3,
        "product_name": "سيتامول شراب أطفال 120 مل",
        "quantity": 1,
        "price_tier": "first",
        "category_key": "human",
        "returned_quantity": 0,
        "returnable_quantity": 1,
        "real_unit_price": { "usd": 1.15, "syp": 150 },
        "adjusted_unit_price": { "usd": 1.15, "syp": 150 },
        "real_line_total": { "usd": 1.15, "syp": 150 },
        "adjusted_line_total": { "usd": 1.15, "syp": 150 }
      }
    ],
    "payments": [],
    "history": [
      {
        "action": "cancel",
        "action_label": "إلغاء الفاتورة",
        "reason": "انعملت بالغلط",
        "user": {
          "id": 1,
          "name": "Super Admin"
        },
        "payment_id": null,
        "at": "2026-12-23T09:05:36+00:00"
      }
    ],
    "expires_at": null,
    "finalized_at": "2026-12-23T09:05:36+00:00",
    "created_at": "2026-12-23T09:05:36+00:00"
  }
}
```


### التقارير الجديدة
`GET /reports/stagnant-products?days=60&category_key=`
الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم جلب البيانات بنجاح.",
  "data": {
    "items": [
      {
        "product_id": 13,
        "name": "قفازات طبية نتريل (علبة 100)",
        "product_code": "SUP-001",
        "category_key": "human",
        "stock_quantity": 76,
        "stock_value": { "usd": 228.00, "syp": 30320 },
        "last_sold_at": "2026-12-14T11:15:00+00:00",
        "days_without_sale": 8
      },
      {
        "product_id": 17,
        "name": "شاش معقم 10×10 (علبة 100)",
        "product_code": "SUP-005",
        "category_key": "human",
        "stock_quantity": 65,
        "stock_value": { "usd": 162.50, "syp": 21610 },
        "last_sold_at": "2026-11-28T11:15:00+00:00",
        "days_without_sale": 24
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 1,
      "per_page": 15,
      "total": 6
    }
  }
}
```

`GET /reports/debt-aging?customer_id=&seller_id=`
الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم جلب البيانات بنجاح.",
  "data": {
    "as_of": "2026-12-23",
    "invoices_count": 6,
    "total": { "usd": 186.28, "syp": 27860 },
    "buckets": [
      {
        "bucket": "0_30",
        "label": "لحد 30 يوم",
        "invoices_count": 6,
        "debt": { "usd": 186.28, "syp": 27860 }
      },
      {
        "bucket": "31_60",
        "label": "من 31 لـ 60 يوم",
        "invoices_count": 0,
        "debt": { "usd": 0.00, "syp": 0 }
      }
    ],
    "customers": {
      "items": [
        {
          "customer": {
            "id": 5,
            "name": "د. عمر الحلبي",
            "shop_name": "صيدلية الشام",
            "phone": "0944333444"
          },
          "invoices_count": 1,
          "total": { "usd": 90.50, "syp": 13650 },
          "oldest_invoice_at": "2026-11-28T11:15:00+00:00",
          "0_30": { "usd": 90.50, "syp": 13650 },
          "31_60": { "usd": 0.00, "syp": 0 },
          "61_90": { "usd": 0.00, "syp": 0 },
          "over_90": { "usd": 0.00, "syp": 0 }
        },
        {
          "customer": {
            "id": 4,
            "name": "د. رنا الخطيب",
            "shop_name": "صيدلية الياسمين",
            "phone": "0944111222"
          },
          "invoices_count": 1,
          "total": { "usd": 55.90, "syp": 8290 },
          "oldest_invoice_at": "2026-12-20T13:15:00+00:00",
          "0_30": { "usd": 55.90, "syp": 8290 },
          "31_60": { "usd": 0.00, "syp": 0 },
          "61_90": { "usd": 0.00, "syp": 0 },
          "over_90": { "usd": 0.00, "syp": 0 }
        }
      ],
      "pagination": {
        "current_page": 1,
        "last_page": 1,
        "per_page": 15,
        "total": 5
      }
    }
  }
}
```

`GET /reports/price-edits?from=&to=`
الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم جلب البيانات بنجاح.",
  "data": [
    {
      "seller_id": 3,
      "seller_name": "سامر (وركر)",
      "invoices_count": 1,
      "edited_lines": 1,
      "increased_lines": 1,
      "decreased_lines": 0,
      "increase": { "usd": 2.10, "syp": 300 },
      "decrease": { "usd": 0.00, "syp": 0 },
      "net": { "usd": 2.10, "syp": 300 }
    }
  ]
}
```

`GET /reports/margin?from=&to=`
الجواب (200):

```json
{
  "success": true,
  "code": 200,
  "message": "تم جلب البيانات بنجاح.",
  "data": {
    "from": "2026-12-01",
    "to": "2026-12-31",
    "total": {
      "invoices_count": 13,
      "units_sold": 170,
      "revenue": { "usd": 332.25, "syp": 48810 },
      "list_revenue": { "usd": 330.15, "syp": 48510 },
      "cost": { "usd": 194.75, "syp": 28720 },
      "profit": {
        "from_list_prices": { "usd": 135.40, "syp": 19790 },
        "from_price_adjustments": { "usd": 2.10, "syp": 300 },
        "total": { "usd": 137.50, "syp": 20090 }
      },
      "margin_percent": 41.38
    },
    "by_category": [
      {
        "category_id": 1,
        "category_key": "human",
        "category_name": "بشري",
        "invoices_count": 10,
        "units_sold": 152,
        "revenue": { "usd": 198.35, "syp": 29200 },
        "list_revenue": { "usd": 196.25, "syp": 28900 },
        "cost": { "usd": 114.55, "syp": 16980 },
        "profit": {
          "from_list_prices": { "usd": 81.70, "syp": 11920 },
          "from_price_adjustments": { "usd": 2.10, "syp": 300 },
          "total": { "usd": 83.80, "syp": 12220 }
        },
        "margin_percent": 42.25
      },
      {
        "category_id": 6,
        "category_key": "medical_devices",
        "category_name": "أجهزة طبية",
        "invoices_count": 4,
        "units_sold": 5,
        "revenue": { "usd": 92.50, "syp": 13410 },
        "list_revenue": { "usd": 92.50, "syp": 13410 },
        "cost": { "usd": 53.00, "syp": 7700 },
        "profit": {
          "from_list_prices": { "usd": 39.50, "syp": 5710 },
          "from_price_adjustments": { "usd": 0.00, "syp": 0 },
          "total": { "usd": 39.50, "syp": 5710 }
        },
        "margin_percent": 42.7
      }
    ]
  }
}
```


`GET /reports/sales-series` صار يقبل `group=week` (الأسبوع بيبدأ السبت و `period` هو تاريخ السبت). و `GET /reports/sellers` صار فيه `sales_share_percent`.

## 3. حقول جديدة

| وين | الحقل | ملاحظة |
|---|---|---|
| سطر الفاتورة | `price_tier` | `first` أو `second`. السطور القديمة أخدت السعر المكتوب على فاتورتها |
| سطر الفاتورة، المنتج، البحث، الباركود | `category_key` | مفتاح الفئة **الرئيسية** حتى لو المنتج بتصنيف فرعي |
| الفاتورة | `expires_at` | للمسودة بس، غير هيك `null` |
| الفاتورة | `payment_status`, `payment_status_label` | كمان برّا `payment`. الجزئي اسمه "مدفوعة جزئياً" |
| الفاتورة (التفاصيل) | `history[]` | `{ action, action_label, reason, user, payment_id, at }` لكل إلغاء أو تعديل بعد الإنهاء أو إبطال دفعة. `user: null` = النظام (مسودة انتهت مدتها) |
| فاتورة الشراء | `cancel_reason` | |
| الفئة | `first_price_label`, `second_price_label` | الفرعي بيرجّع أسماء أبوه |
| المنتج | `images[]` | `{ id, url, sort_order, is_primary }`، و `image_url` هي الأساسية |

حقول مقبولة بالطلب:

| وين | الحقل |
|---|---|
| إضافة سطر، بيع بطلب واحد، المسح وتأكيده | `price_tier` (اختياري) |
| تعديل فاتورة أو سطر أو أسعار بعد الإنهاء، حذف سطر، إلغاء فاتورة شراء | `reason` (اختياري، بينحفظ بالسجل) |
| `POST /invoices/{id}/cancel` | `reason` إجباري للنهائية، اختياري للمسودة |
| `PUT /products/{id}` | `cost_price` صار اختياري (بدونه التكلفة بتضل متل ما هي) |
| `POST/PUT /categories` | `first_price_label` + `second_price_label` (الاتنين سوا، للرئيسية بس) |

## 4. الفلاتر

كل التواريخ `YYYY-MM-DD` وشاملة. `category_key` (human, labs, dental, pharmacists, braces, medical_devices) أو `category_id`، والاتنين بيشملوا التصنيفات الفرعية.

| القائمة | الفلاتر |
|---|---|
| `/invoices` | `date_from`, `date_to`, `seller_id` (العامل), `customer_id`, `customer_name`, `status`, `payment_status`, `overdue`, `search`, `invoice_number`, **`category_key`**, **`category_id`** |
| `/payments` | `date_from`, `date_to`, `customer_id`, **`received_by`**, `method`, `voided` |
| `/returns` | `date_from`, `date_to`, `customer_id`, `invoice_id`, **`processed_by`**, **`category_key`**, **`category_id`** |
| `/purchases` | `date_from`, `date_to`, `user_id`, `supplier`, `status`, `product_id`, `search`, **`category_key`**, **`category_id`** |
| `/stock-movements` | `product_id`, **`date_from`**, **`date_to`**, **`user_id`**, **`type`**, **`category_key`**, **`category_id`** |
| `/customers` | `search`, `price_tier`, **`has_debt`**, **`date_from`**, **`date_to`** (تاريخ الإضافة) |
| `/debts` | `sort`, **`date_from`**, **`date_to`**, **`customer_id`**, **`seller_id`** |
| `/reports/debts`, `/reports/debtors` | `status`, `customer_id`, `customer_name`, `seller_id`, `overdue`, `sort`, **`date_from`**, **`date_to`** |
| `/products` | `search`, `category_key`, `category_id`, `manufacturer`, `low_stock`, **`is_active`** |

(الغامق = جديد)

الأيام بالفلاتر والتقارير محسوبة بتوقيت UTC (من v15: دمشق)، والتواريخ بترجع ISO-8601 مع `+00:00`.

## 5. أكواد الخطأ الجديدة

الأكواد القديمة لسا متل ما هي: `validation_failed`, `invalid_credentials`, `unauthenticated`, `forbidden`, `not_found`, `product_not_found`, `draft_not_found`, `insufficient_stock`, `below_cost`, `customer_required`, `return_window_closed`, `invoice_edit_forbidden`, `too_many_requests`, `service_busy`, `server_error`.

| `error_code` | HTTP | إيمتى |
|---|---|---|
| `account_disabled` | 403 | الحساب موقوف |
| `invoice_empty` | 422 | إنهاء مسودة فاضية |
| `invoice_not_final` | 422 | العملية بدها فاتورة نهائية |
| `invoice_cancelled` / `invoice_replaced` | 422 | الفاتورة ملغاة / طلعت بدالها فاتورة جديدة |
| `invoice_has_payments` / `invoice_has_returns` | 422 | الإلغاء ممنوع لأن عليها دفعات / مرتجعات |
| `item_not_in_invoice` | 422 | السطر مو من هالفاتورة |
| `product_inactive` | 422 | المنتج موقوف |
| `total_below_paid` | 422 | التعديل بينزّل المجموع تحت المدفوع |
| `customer_change_forbidden` | 422 | تبديل زبون فاتورة نهائية |
| `price_tier_draft_only` | 422 | تبديل أول/ثاني بعد الإنهاء |
| `scan_already_handled` | 422 | المسح متأكد من قبل |
| `amount_exceeds_due` | 422 | الدفعة أكبر من الباقي |
| `already_paid` / `no_payments` | 422 | مدفوعة أصلاً / ما في دفعات |
| `payment_shared` | 422 | الدفعة موزعة على أكتر من فاتورة |
| `payment_not_voidable` / `payment_already_voided` | 422 | الدفعة ما بتنلغى / ملغاة أصلاً |
| `return_quantity_exceeded` | 422 | المرتجع أكتر من المباع |
| `deferred_return_pending` | 422 | في مرتجع ناطر فاتورة جديدة |
| `nothing_to_reissue` | 422 | ما في شي يطلعله فاتورة جديدة |
| `category_protected` / `category_not_empty` / `invalid_parent_category` | 422 | قواعد الفئات |
| `customer_has_debt` | 422 | حذف زبون عليه دين |
| `cannot_change_own_account` | 422 | السوبر أدمن عم يوقّف حاله أو يبدّل دوره |
| `purchase_already_cancelled` | 422 | |
| `too_many_images` | 422 | أكتر من 6 صور |
| `image_storage_failed` | 503 | مخزن الصور مو عم يرد |
| `bad_request`, `method_not_allowed`, `conflict`, `payload_too_large`, `unsupported_media_type` | 400, 405, 409, 413, 415 | أخطاء HTTP العامة |

مثال:
الجواب (422):

```json
{
  "success": false,
  "code": 422,
  "message": "على الفاتورة دفعات مسجّلة. أبطِل الدفعات أولاً (سوبر أدمن) ثم ألغِ الفاتورة.",
  "data": {
    "error_code": "invoice_has_payments",
    "errors": {
      "invoice": [
        "على الفاتورة دفعات مسجّلة. أبطِل الدفعات أولاً (سوبر أدمن) ثم ألغِ الفاتورة."
      ]
    }
  }
}
```


## 6. CORS

الـ API بيقبل المتصفح من العناوين الموجودة بـ `CORS_ALLOWED_ORIGINS` بس (الافتراضي `http://localhost:5173`). الدخول بـ Bearer token وبدون cookies (`credentials: false`).
