# قائمة رفع نسخة جديدة على السيرفر

## قبل الرفع
- [ ] `php artisan test` كله ناجح.
- [ ] الكود الجديد مرفوع على `main`، و Railway مربوط بنفس الـ branch (Settings ثم Source).
- [ ] المتغيرات الجديدة محطوطة بـ Railway (Variables)، القائمة بـ `.env.example`:
  `CORS_ALLOWED_ORIGINS`، `DRAFT_TTL_MINUTES`، `IMAGES_DISK` + `AWS_*`، `BACKUP_*`، `BUSINESS_TIMEZONE` (الافتراضي دمشق).
- [ ] **صور المنتجات ما بتضيع مع الرفع**: يا إما Volume على خدمة الـ API بمسار `/var/www/html/storage/app/public` (و `IMAGES_DISK` فاضي أو `public`)، يا إما `IMAGES_DISK=s3` مع `AWS_*` (متل Cloudflare R2). بدون وحدة منهم كل رفع بيمسح الصور.
- [ ] `APP_ENV=production` بـ Railway. بغير هالقيمة كلمة السر `password` بترجع تمشي.
- [ ] `RUN_SEED` مو `true` (بتنحط مرة وحدة لقاعدة جديدة، مع `ADMIN_EMAIL` و `ADMIN_PASSWORD`).
- [ ] `php artisan accounts:secure --list` على قاعدة السيرفر بيقول: ولا حساب تجريبي مفتوح.
- [ ] خدمة الـ API ما بتنام (App Sleeping مطفي)، وعددها 1 (الـ scheduler بيشتغل جوّاها).
- [ ] نسخة احتياطية عن القاعدة الحالية (من صفحة MySQL بـ Railway بأول مرة، وبعدها `php artisan backup:database`).

## وقت الرفع
`docker/start.sh` بيعمل هالخطوات لحالو مع كل تشغيل، بهالترتيب:

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan schedule:work   # بالخلفية: المسودات المنتهية + النسخة اليومية
```

إذا عم ترفع على سيرفر تاني، شغّلها إنت بنفس الترتيب بعد `composer install --no-dev --optimize-autoloader`.

## بعد الرفع
- [ ] باللوغ: `migrate` خلصت بدون خطأ، وسطر `IMAGES:` بيقول إنو الصور على Volume أو على المخزن.
- [ ] الروابط الجديدة موجودة. هالأوامر لازم ترجع **401** (يعني الرابط موجود وبدو تسجيل دخول)، وإذا رجعت **404** فالنسخة القديمة لسا شغّالة:

```bash
BASE=https://YOUR-APP.up.railway.app/api/v1
curl -s -o /dev/null -w "%{http_code}\n" -H "Accept: application/json" $BASE/purchases
curl -s -o /dev/null -w "%{http_code}\n" -H "Accept: application/json" $BASE/reports/debt-aging
curl -s -o /dev/null -w "%{http_code}\n" -H "Accept: application/json" $BASE/reports/daily-sales
curl -s -o /dev/null -w "%{http_code}\n" -H "Accept: application/json" -X PATCH $BASE/invoices/1/payment-status
```

- [ ] الـ CORS: هالأمر لازم يرجّع `access-control-allow-origin` بنفس عنوان اللوحة:

```bash
curl -s -i -X OPTIONS $BASE/auth/login -H "Origin: https://DASHBOARD" \
  -H "Access-Control-Request-Method: POST" -H "Access-Control-Request-Headers: content-type,authorization" | grep -i access-control
```

- [ ] تسجيل دخول بالسوبر أدمن، وفتح منتج وفاتورة قديمة وتأكد من الأرقام.
- [ ] `php artisan schedule:list` بيبيّن `invoices:expire-drafts` و `backup:database`.
- [ ] `php artisan backup:database` نجحت.

## إذا صار مشكلة
1. من Railway: Deployments ثم آخر نسخة شغّالة ثم Rollback.
2. إذا لازم ترجع القاعدة كمان: `php artisan migrate:rollback` من النسخة الجديدة **قبل** ما ترجع للكود القديم. التراجع عن هالتحديث بيمسح الجداول والأعمدة الجديدة (السجل، الصور الإضافية، أسماء الأسعار) وما بيلمس الفواتير والدفعات القديمة.
3. آخر حل: [استرجاع نسخة](BACKUP_RESTORE_AR.md).
