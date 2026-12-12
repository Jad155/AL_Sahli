# عقد ردود الـ API (لتطبيق Flutter)

كل رد تحت `/api/*`، نجاح أو خطأ، فيه **4 مفاتيح بالضبط**:

```json
{ "success": true, "code": 200, "message": "تم جلب البيانات بنجاح.", "data": { } }
```

| المفتاح | النوع | المعنى |
|---|---|---|
| `success` | bool | `true` للنجاح، `false` للخطأ |
| `code` | int | نفس الـ HTTP status الحقيقي دائماً (ما في 200 مع خطأ أبداً) |
| `message` | string | نص عربي للمستخدم. خطأ 500 رسالتو عامة دائماً |
| `data` | mixed | حسب الحالة (تحت) |

## شكل `data`

| الحالة | `data` |
|---|---|
| نجاح، عنصر واحد | الكائن نفسه (`{ "id": 1, ... }`) |
| نجاح، قائمة بصفحات | `{ "items": [...], "pagination": { "current_page", "last_page", "per_page", "total" } }` |
| نجاح، قائمة بدون صفحات (الفئات، مرتجعات فاتورة، تقارير) | مصفوفة `[...]` متل ما كانت |
| نجاح بدون شي يرجع (logout، حذف) | `null` |
| خطأ إلو سبب التطبيق بيتصرف عليه | `{ "error_code": "...", "errors": { "field": ["msg"] } }` (`errors` بس لأخطاء الحقول) |
| أي خطأ تاني (405، 413...) | `null` |

## قيم `error_code`

| error_code | HTTP | إمتى | `errors`؟ |
|---|---|---|---|
| `validation_failed` | 422 | أي خطأ تحقق (FormRequest) أو قاعدة بسيطة (فاتورة ملغاة، مبلغ أكبر من الباقي...) | نعم |
| `invalid_credentials` | 401 | إيميل أو كلمة سر غلط بـ `POST /auth/login` | لا |
| `unauthenticated` | 401 | توكن ناقص أو منتهي أو ملغى. التطبيق يمسح التوكن ويرجع لشاشة الدخول | لا |
| `forbidden` | 403 | الدور ما إلو صلاحية، حساب موقوف، فاتورة وركر تاني | لا |
| `not_found` | 404 | عنصر أو رابط مو موجود (الرسالة بتسمّي العنصر) | لا |
| `product_not_found` | 404 | منتج برقم أو باركود مو موجود، أو الصورة ما طابقت أي منتج | لا |
| `draft_not_found` | 404 | رقم فاتورة مو موجود بروابط سلة البيع (بنود، مسح، إنهاء)، أو إنهاء فاتورة مو مسودة | لا |
| `insufficient_stock` | 422 | الكمية أكبر من المخزون. المفتاح `items.{index}.quantity` بالفاتورة الكاملة، أو `quantity` بإضافة بند | نعم |
| `below_cost` | 422 | سعر أقل من التكلفة لمستخدم مو سوبر أدمن. الرسالة بدون أرقام | نعم |
| `customer_required` | 422 | دين أو دفعة جزئية بدون زبون | أحياناً (`customer_id`) |
| `return_window_closed` | 422 | مرتجع بعد 30 يوم بدون صلاحية السوبر أدمن | لا |
| `too_many_requests` | 429 | طلبات كتير (تسجيل الدخول 5 بالدقيقة). الهيدر `Retry-After` = الثواني | لا |
| `service_busy` | 503 | خدمة التعرف بالصورة (Gemini) مو متاحة | لا |
| `server_error` | 500 | أي خطأ غير متوقع. ما بيطلع نص الخطأ أبداً | لا |

## أمثلة

```json
{ "success": true,  "code": 200, "message": "تم تسجيل الخروج.", "data": null }

{ "success": false, "code": 422, "message": "اسم الزبون مطلوب.",
  "data": { "error_code": "validation_failed", "errors": { "name": ["اسم الزبون مطلوب."] } } }

{ "success": false, "code": 422, "message": "المخزون غير كافٍ للمنتج «جهاز قياس ضغط» (المتاح: 47).",
  "data": { "error_code": "insufficient_stock", "errors": { "items.3.quantity": ["المتاح: 47"] } } }

{ "success": false, "code": 401, "message": "انتهت الجلسة، سجّل الدخول مجدداً.", "data": { "error_code": "unauthenticated" } }

{ "success": false, "code": 500, "message": "حدث خطأ في الخادم، حاول لاحقاً.", "data": { "error_code": "server_error" } }
```

## للمطوّر (Laravel)

- الكنترولرات بترجّع بس `ApiResponse::success($data, $message, $status)` أو `ApiResponse::paginated($paginator, Resource::class)`.
- أي مخالفة لقاعدة شغل: `throw new BusinessException($message, ErrorCode::..., $status, $errors)`.
- كل الأخطاء بتتحوّل بمكان واحد: `ApiResponse::fromException()` المسجّل بـ `bootstrap/app.php` (لـ `api/*` بس).
- التست `ControllersUseApiResponseTest` بيفشل إذا رجع حدا `response()->json(...)` بأي كنترولر API.
