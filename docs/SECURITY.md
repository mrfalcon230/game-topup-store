# تقرير الفريق الأزرق — متجر توب اب

النسخة المقاس عليها: **repo12c، كوميت `14bcd54`** (وقبلها repo12b وrepo12 وrepo11 وrepo10)، PHP 8.4.11، sqlite، `composer install` من الـlock، `migrate --seed`، والقياس على سيرفر شغال (`artisan serve`) مش على ورق.
تاريخ القياس: ٢٥ ديسمبر ٢٠٢٦.

**قاعدة التقرير:** مفيش «مؤمّن» من غير رقم. كل صف في الجدول تحته دليل: أمر اتشغّل، أو تست اتفشل قبل ونجح بعد.

---

## الجدول

| # | الضابط | الحالة | الدليل بالقياس | الملف |
|---|---|---|---|---|
| ١ | كشف الأسرار في الكود والأصول واللوج | **مطبق** | `secret-scan.sh` على **٤٦٣ ملف** → `clean` (exit 0). Self-test بمفاتيح مزروعة (AWS + `sk_live` + private key + `dd()`) → **exit 1** والطباعة مقنّعة. وقت التشغيل **١.٢ ثانية** | `scripts/secret-scan.sh`, `scripts/install-hooks.sh`, `.secretsignore` |
| ٢ | منع الأسرار من الدخول للريبو | **مطبق** | pre-commit + commit-msg hooks | `scripts/install-hooks.sh` |
| ٣ | `.env.example` بلا قيم حقيقية | **مطبق** | كل المفاتيح فاضية؛ `FAKEGATEWAY_WEBHOOK_SECRET` فاضي، و`EnvExampleTest` بيحرس الملف ده | `.env.example` |
| ٤ | `.gitignore` يغطي `.env` / اللوجات / sqlite | **مطبق** | `.env` ✓، `*.log` ✓، `database/*.sqlite` موجود ✓ | `.gitignore` |
| ٥ | مفيش `dd()/dump()/var_dump()` في كود التطبيق | **مطبق** | السكانر بيدوّر على `^\s*(dd|dump|var_dump|print_r|ray)\(` → صفر | `secret-scan.sh` |
| ٦ | `getMessage()` ما يوصلش للمستخدم | **مطبق** | الـ٣ مواضع اتصلحت؛ الباقي (`DomainException` في التشيك أوت) مقصود | `CheckoutController`, `SupplierController`, `CurrencyService` |
| ٧ | هيدرز الأمان على كل صفحة | **مطبق** | `measure-headers.sh`: **١٦/١٦ صفحة** فيها كل الهيدرز (الرئيسية، منتج، كارت، ٦ صفحات محتوى، track، login، register، sitemap، robots، /up، **٤٠٤**، API) | `app/Http/Middleware/SecurityHeaders.php`, `security/measure-headers.sh` |
| ٨ | CSP بلا `unsafe-eval` وبـnonce حقيقي | **مطبق** | التست بيقارن nonce الهيدر بـnonce اللي في الـHTML: **٨/٨ أخضر، ٣٢٢ assertion**؛ كل `<script>` inline بيطلع بالـnonce | `tests/Feature/SecurityHeadersTest.php` |
| ٩ | HSTS + `upgrade-insecure-requests` على https بس | **مطبق** | تست على `https://` → الهيدرين موجودين؛ على `http://` → مش موجودين (عشان التطوير المحلي ما يتكسرش) | نفس الملف |
| ١٠ | ٥٠٠ ما تسرّبش تفاصيل | **مطبق** | تست بيولّد ٥٠٠ عمدًا: مفيش رسالة الاستثناء، مفيش `RuntimeException`، مفيش مسار ملفات | نفس الملف |
| ١١ | هيدرز الملفات الساكنة (`/build`, `/vendor`, `/api/docs`) | **ناقص — مقاس** | `curl -sI` على التلاتة → **مفيش CSP ولا nosniff ولا CORP** (nginx بيقدمهم، مش بيعدّوا على لارافيل). البلوك جاهز بس **مش مقاس** (مفيش nginx في بيئتي) | `security/nginx-security-headers.conf` |
| ١٢ | Rate limit الدخول | **مطبق — مقاس** | المحاولة **٦ و٧ → 429** على سيرفر شغال | `AppServiceProvider`, `AuthController` |
| ١٣ | Rate limit تتبع الأوردر | **مطبق — مقاس** | المحاولة **٦ و٧ → 429** | `routes/web.php` |
| ١٤ | Rate limit التسجيل | **مطبق — مقاس** | `RateLimitTest` (٣ تستات / ٧٩ assertion) أخضر؛ ٥ تسجيلات/ساعة لكل IP | `tests/Feature/RateLimitTest.php` |
| ١٤-ب | Rate limit الكونتاكت | **مطبق — مقاس live** | على سيرفر شغال: ٥ رسايل بتعدي، **السادسة → 429** وفيه نص «بعتنلنا رسايل كتير»، و`contact_messages` فيها ٥ صفوف بس | `tests/Feature/ContactThrottleTest.php` |
| ١٥ | Rate limit الـAPI | **مطبق** | ٦٠/دقيقة لكل مستخدم + ٦٠٠/دقيقة لكل IP + سقف لكل مفتاح | `AppServiceProvider`, `ApiKeyServiceProvider` |
| ١٦ | سجل تدقيق: دخول/خروج/فشل دخول | **مطبق — مقاس live** | ٦ محاولات غلط → **٥ صفوف `login_failed`** بالـIP والوقت في `activity_logs` | `app/Providers/AuditServiceProvider.php` |
| ١٧ | سجل تدقيق: باسورد/صلاحية/أوردر/منتج/كوبون | **مطبق** | ١٠/١٠ تست أخضر: تغيير باسورد (والباسورد والهاش **مش** في اللوج)، تغيير صلاحية (قبل/بعد + مين عملها)، تعديل أوردر، تعديل منتج | `tests/Feature/AuditTrailTest.php` |
| ١٨ | سجل تدقيق: محفظة | **مطبق — مقاس** | العيب اللي كان بيمنعها اتصلح (`AuditContext` + `scoped(ApiKeyContext)`): الـtrait على `Wallet` شغال و`ResellerAccountTest` **أخضر**. السويت كله **٤٨٣ تست / ٢٧٩٤ assertion، صفر فشل** | `app/Support/AuditContext.php`, `LogsActivity.php`, `AUDIT-APPLY.md` |
| ١٩ | تنبيه: محاولات دخول فاشلة متكررة | **مطبق — مقاس live** | ٥ فشل → **تنبيه واحد** `login_burst` في `admin_alerts` (مش تنبيه لكل محاولة) | `AuditServiceProvider` |
| ٢٠ | تنبيه: أخطاء ٥٠٠ متكررة | **مطبق — مقاس بالتيست** | ٥ أخطاء في ٥ دقايق → **تنبيه واحد**، والرد نفسه ما بيتغيرش | `app/Http/Middleware/AlertOnServerErrors.php` |
| ٢١ | تنبيه: تعديل سعر | **مطبق — مقاس بالتيست** | تغيير `price_minor` → صف `price_changed` (قبل/بعد) + تنبيه | `AuditServiceProvider` |
| ٢٢ | نسخة احتياطية سليمة | **مطبق — مقاس** | `backup.sh` على داتابيز ١.٥ ميجا: **٠.٠٥ ثانية**؛ على ٢٦ ميجا: **٠.١٦ ثانية**. بيقرا النسخة بعد كتابتها (`integrity_check`) | `scripts/backup.sh` |
| ٢٣ | استعادة حقيقية على نسخة نضيفة | **مطبق — مقاس** | `DRILL PASSED`: checksums ok، كل الميجريشنز موجودة، ٧ جداول مطابقة للـmanifest. **١ ثانية** (١.٥ ميجا) / **٠.٣٩ ثانية** (٢٦ ميجا) | `scripts/restore-drill.sh` |
| ٢٤ | الدرل بيكشف النسخة التالفة | **مطبق — مقاس** | خرّبت بايتات → الدرل **رفض** بالـchecksum. مش بيقول «تم» وهو كذاب | نفس الملف |
| ٢٥ | دليل الحوادث | **مطبق** | ٣ سيناريوهات (مفاتيح / اختراق / ضياع داتابيز) + هجوم نشط + مسؤوليات + جدول قبل الحادثة | `security/incident-runbook.md` |
| ٢٦ | `security.txt` | **مطبق — مقاس live** | `/.well-known/security.txt` → **200 `text/plain`**، و`Expires: 2027-11-01T00:00:00Z` **تاريخ ثابت** من الكونفيج. وفي التطوير `Contact` بيطلع `security@localhost`، بس **الإنتاج بيرفض يقلع** كده (صف ٣٢) | `SecurityTxtController`, `config/app.php` |
| ٢٧ | صفحة سياسة أمنية | **مطبق — مقاس live** | `/security` → **200**، والإيميل بياخده من `config('app.security_contact')` | `PageController`, `resources/views/pages/security.blade.php` |
| ٢٨ | `composer audit` | **مطبق — مقاس** | `No security vulnerability advisories found` | — |
| ٢٩ | `npm audit --omit=dev` | **مطبق — مقاس** | ٠ critical / ٠ high / ٠ moderate / ٠ low | — |
| ٣٠ | عزل مفاتيح الـAPI بين الشركاء | **مطبق — مقاس** | مفتاح بمجال `stock:read` ثم مفتاح بدونه → **403**، ومفتاح شريك تاني مش بيرد ببيانات الأول (٢ تست / ٥ assertion، أخضر على repo12c) | `tests/Feature/ApiKeyScopeIsolationTest.php` |
| ٣١ | `X-Powered-By` بيتشال | **مطبق — مقاس** | تشغيل بـ`expose_php=0` (زي `docker/php.ini`): **مفيش هيدر**، وباقي هيدرز الأمان موجودة | `SecurityHeaders.php`, `docker/php.ini` |
| ٣٢ | الإنتاج يرفض يقلع بعنوان أمان غلط | **مطبق — مقاس** | ٣ حالات: `SECURITY_CONTACT` فاضي → **exit 1** بالرسالة الصح؛ `security@localhost` + `APP_URL=http://localhost` → **exit 1**؛ دومين حقيقي + بريد صحيح → **exit 0** | `AppServiceProvider` |
| ٣٣ | عزل مفاتيح الـAPI (`scoped`) | **مطبق — مقاس** | `scoped(ApiKeyContext::class)` في الكود + `ApiKeyScopeIsolationTest` مدموج وأخضر (٢ تست / ٥ assertion) | `ApiKeyServiceProvider`, `tests/Feature/ApiKeyScopeIsolationTest.php` |

---

## الانحدارات — من الفتح للإقفال

| الانحدار | اتلقط في | الحالة في repo12c |
|---|---|---|
| `ApiKeyContext` `singleton` → مفتاح ريكوست بيسرب للريكوست اللي بعده تحت عملية طويلة العمر | قياس على repo12 | **اتصلح**: `scoped()` + `ApiKeyScopeIsolationTest` مدموج وأخضر |
| `security.txt` بينشر `security@localhost` في الإنتاج | قياس على repo12b | **اتصلح**: حارس إقلاع بيرفض الإنتاج بالعنوان ده (٣ حالات مقاسة) |
| `Expires` بيتحسب كل ريكوست → الملف عمره ما يبقى «قديم» | قياس على repo12b | **اتصلح**: `2027-11-01T00:00:00Z` ثابت من الكونفيج |
| `AuditContext::actorId()` بيسرّب هوية بين tenants | الباني لقطها في التركيب | **اتصلح**: `Auth::hasResolvedGuards()` + تست انحدار |
| `AlertOnServerErrors` كان global وما بيشوفش ٥٠٠ | الباني لقطها في التركيب | **اتصلح**: اتنقل لـ`web` و`api` + `try/catch` |
| الملفات الساكنة بلا هيدرز | قياس على repo8/repo9 | **مفتوح**: شغل nginx، **مش مقاس بيدي** |

## اللي الباني لازم يعمله في الكود (بالترتيب)

1. **`scoped(ApiKeyContext::class)` + `AuditContext`** — يصلح تسجيل الفاعل في الـqueue، ويفتح الباب لتسجيل المحفظة (صف ١٨). ده أهم واحد.
2. **إضافة `LogsActivity` على `Wallet`** بعد رقم ١.
3. **بلوك nginx** للملفات الساكنة، وبعده `curl -sI` على `/api/docs/index.html` و`/build/assets/*.js` للتأكيد.
4. **التسجيل والكونتاكت**: لو عايزين رصد آلي، رجّعوا **429** بدل 302 مع الرسالة العربية (المونيتور بيدوّر على 429).
5. **صفحة `/security`** + تحديث `security.txt` بالدومين والبريد الحقيقيين.

## اللي محتاج قرار من محمود

1. الدومين النهائي + بريد أمني حقيقي.
2. مدة الاحتفاظ بسجلات التدقيق (مقترح ١٢ شهر).
3. هل نفعّل `HSTS preload` بعد ما كل الساب-دومينات تبقى https (دلوقتي لأ، صح).

## حاجات مقاسة برضه لازم تتقال

- **`AdminCategoryTest:148` بيفشل في بيئتي** (رفع ملف) على **نسخة نضيفة من repo10 من غير أي تعديل مني** — يعني مش من شغلي؛ الأغلب فرق في بيئة الاختبار عندي (صور/GD) مش في الكود.
- السويت على **repo12**: **٥٠٢ تست / ٢٩١٦ assertion، صفر فشل**، وerror واحد هو اللي فوق (بيئة).
- `/.well-known/security.txt` و`/security` بقوا **200** على repo12 (اتقاسوا بطلب حقيقي).
