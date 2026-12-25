# النشر

## اللي بيحصل في كل deploy

1. **بناء الصورة** (`Dockerfile`, stage `runtime`): PHP-FPM + nginx، `composer install --no-dev --optimize-autoloader`، وأصول Vite مبنية في stage منفصل.
2. **الإقلاع** (`docker/entrypoint.sh`):
   - `cache:clear` — **قبل أي حاجة**. المتجر بيكاش صفحات كاملة (`CacheStorefrontPage`)، وdeploy من غير مسح كاش معناها إن الزوار هيشوفوا HTML النسخة القديمة: favicon قديم، عنوان قديم، سعر قديم. ده حصل فعلًا وأنا بشغّل أدوات النقد.
   - `config:cache` + `route:cache` + `view:cache` + `event:cache`.
   - `storage:link`.
   - `migrate --force` (مرة واحدة، من حاوية التطبيق، قبل ما الترافيك يوصل).
3. **الحاويات**: `app` (nginx + php-fpm)، `queue` (٢ نسخة)، `scheduler` (نسخة واحدة، `schedule:run` كل دقيقة)، `db` (MySQL 8.4، مع healthcheck و`depends_on: service_healthy`)، `redis`.

## قبل أي بناء

```bash
composer install --no-dev --optimize-autoloader   # لازم قبل أي تشغيل أو بناء
```

الأصول اللي بتتولّد مش بتتكومت نصها:

| الأصل | بيتولّد فين |
|---|---|
| `public/build` (CSS/JS) | stage `assets` في `Dockerfile` (`npm ci && npm run build`) — ومتكومت كمان عشان اللي بيشغّل من غير Docker |
| `public/vendor/swagger-ui/*` | متكومتة في الريبو (٢ ميجا): صفحة `/docs` لازم تشتغل من غير إنترنت، فمش بتتحمّل من CDN |
| `public/api/openapi.yaml` | متكومت، و`ApiDocsTest` بيتأكد إنه موجود وإن الصفحة مش بتحمّل من هوست تاني |

## أوامر التشغيل

```bash
cp .env.example .env      # واملا القيم
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

## APP_KEY

يتولّد **مرة واحدة** وقت الإعداد: `php artisan key:generate`، وبيتحط في `.env`/الأسرار لكل الـreplicas.
الـentrypoint **بيرفض يقلع** في الإنتاج لو `APP_KEY` فاضي أو `.env` مش موجود — لأن توليد مفتاح جوّه الكونتاينر بيدي كل replica مفتاح مختلف، والجلسات والبيانات المشفّرة بتضيع مع كل إعادة تشغيل.

## النسخ الاحتياطي

> **الحالة الحقيقية: مفيش سكربت مجدول ولا نسخ احتياطي متجرّب.** اللي تحت أوامر يدوية موثّقة — النسخة اللي متعملتش ومتجرّبتش مش نسخة.

- **قاعدة البيانات**: `pg_dump` يومي من حاوية `db`، محفوظ **برّه السيرفر** (S3 أو bucket تاني). أمر جاهز:
  `docker compose -f docker-compose.prod.yml exec -T db pg_dump -U "$DB_USERNAME" "$DB_DATABASE" | gzip > backup-$(date +%F).sql.gz`
- **الملفات**: على S3 (`FILESYSTEM_DISK=s3`)، فمش محتاجة نسخ من الحاوية.
- **تمرين الاسترجاع**: مرة كل شهر على قاعدة فاضية — النسخة اللي متجربتش مش نسخة.

## اللوج

`LOG_CHANNEL=stderr` في الإنتاج: أي منصة تجميع (Loki/CloudWatch/Datadog) بتقرا stdout. nginx بيكتب JSON سطر لكل طلب فيه `status` و`duration`. لو الملفات مطلوبة: `LOG_CHANNEL=daily` و`LOG_DAILY_DAYS=14`.

## المراقبة

- `GET /healthz` → 200 و`{"ok":true,"checks":{"database":true,"cache":true}}`، و503 لو أي واحدة وقعت.
- `php artisan health:check` نفس الفحص للـ`HEALTHCHECK` بتاع Docker.
- تنبيهات الأدمن في الجدول `admin_alerts`: دفعة فشلت، دفعة نجحت على أوردر ملغي، تنفيذ فشل نهائيًا.

## حدود الموارد

`docker/php.ini`: `memory_limit=256M`, `max_execution_time=30`, `post_max_size=4M`. الحاويات: 512M للـapp وللـworker. `QUEUE_TIMEOUT=60` و`REDIS_QUEUE_RETRY_AFTER=120` — الشرط إن `retry_after` أكبر من `timeout`، وإلا الـjob اللي لسه شغال بيتسلم لعامل تاني.

## حدّ اللوج

كل خدمة في `docker-compose.prod.yml` عندها `max-size: 10m` و`max-file: 5` — سقف ٥٠ ميجا للخدمة. من غير السقف ده الـjson-file بيكبر لحد ما القرص يتملى والموقع بيقع.

## المنصّات المُدارة (Render وغيره)

`TRUSTED_PROXIES=172.16.0.0/12` هو نطاق شبكة الـcontainers في docker-compose. على Render بروكسي المنصة مش في النطاق ده، فلازم تحدد قيمة المنصة (أو CIDR الـingress بتاعها) وإلا `X-Forwarded-Proto` بيتجاهل و`$request->isSecure()` تفضل false، ومفيش HSTS.

## البروكسي الموثوق على Render (وأي منصة مُدارة)

`TRUSTED_PROXIES=127.0.0.1` صح لـ`docker-compose.prod.yml` فقط: nginx وphp-fpm في نفس الكونتاينر، وnginx بيكتب `X-Forwarded-For` بـ`$proxy_add_x_forwarded_for` فيوصل IP الزائر.

على Render المنصة بتوقف TLS عندها، فـ`REMOTE_ADDR` هو IP بروكسي Render مش 127.0.0.1. لو سبت القيمة زي ما هي:
- `ip()` بترجّع نفس العنوان لكل الزوار.
- حدود المعدل بتبقى على المتجر كله مش على الزائر: `auth` ٥ محاولات/دقيقة، `register` ٥/ساعة، `contact` ٥/ساعة، `checkout` ٤٠/دقيقة، `webhooks` ١٢٠/دقيقة.
- HSTS عمره ما بيتبعت لأن `$request->isSecure()` بتفضل false.

**الحل:** حدد نطاق بروكسي المنصة الفعلي في `TRUSTED_PROXIES` (CIDR). لما تعمل كده، القيمتين بيتصلحوا مع بعض: `ip()` بترجّع عنوان الزائر، و`X-Forwarded-Proto` بتاعة الحافة بقت موثوقة فالـ`map $http_x_forwarded_proto $fwd_proto` في `docker/nginx.conf` بتمرّرها، و`$request->isSecure()` بتبقى true وHSTS بيتبعت. لو المنصة مش بتنشر نطاق ثابت، ده قيد لازم يتكتب هنا صريح — الحل المؤقت الوحيد هو `*` مع `$proxy_add_x_forwarded_for`، وده معناه إن أول قيمة في السلسلة (اللي العميل بيكتبها) هي اللي تتاخد، يعني تزوير. **مش مستحسن.**
