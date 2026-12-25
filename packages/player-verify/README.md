# التحقق من اسم اللاعب من الـID — Free Fire و PUBG Mobile

حزمة PHP جاهزة للتركيب في مشروع Laravel، مع سلسلة مصادر بديلة وكاش ومعالجة أخطاء.

**الخلاصة قبل أي حاجة:** مفيش مصدر مجاني بيشتغل من سيرفر عادي بشكل مضمون. المصدرين الرسميين
(Garena shop2game و Midasbuy) بيشتغلوا في متصفح حقيقي بس، والـ APIs المجانية اللي بتلم
منهم بترجع أسماء فاضية أو بتقع. التفاصيل بالقياسات تحت، والكود بيغطي الحالتين: بيشتغل
لما المصدر يسمح، وبيقول "مش متأكد" بدل ما يقول "الحساب مش موجود" لما المصدر يرفض.

---

## 1. الملفات

```
player-verify/
├── bootstrap.php                 تحميل بدون Composer
├── composer.json                 PSR-4 + Laravel auto-discovery
├── config/player-verify.php      إعدادات Laravel
├── src/
│   ├── Contracts/PlayerIdVerifier.php   الواجهة المطلوبة: verify(string $game, string $playerId): array
│   ├── Contracts/GameProvider.php
│   ├── Contracts/CacheStore.php
│   ├── PlayerVerifyManager.php   السلسلة + الكاش + try/catch
│   ├── Factory.php               يبني المدير من مصفوفة إعدادات
│   ├── Providers/
│   │   ├── Shop2GameProvider.php     Garena الرسمي (Free Fire)
│   │   ├── CodashopProvider.php      Codashop (Free Fire، حسب الدولة)
│   │   ├── MidasbuyProvider.php      Midasbuy (PUBG Mobile)
│   │   ├── EvogamestoreProvider.php  GameCheck بمفتاح
│   │   └── GameIdCheckerProvider.php GameIDChecker بمفتاح
│   ├── Support/Http.php          cURL + كوكيز + timeout
│   ├── Support/ArrayCache.php
│   └── Laravel/                  ServiceProvider + كاش لارافيل
├── examples/PlayerVerifyController.php
└── tests/
    ├── unit.php                  اختبارات بدون شبكة
    └── run.php                   اختبار حقيقي على السيرفر
```

## 2. التركيب في لارافيل

```bash
# انسخ مجلد player-verify إلى المشروع، أو اضبطه كـ path repository
composer dump-autoload
php artisan vendor:publish --tag=player-verify-config
```

`.env`:

```dotenv
PLAYER_VERIFY_DRIVER=shop2game,codashop
PLAYER_VERIFY_TIMEOUT=6
PLAYER_VERIFY_CACHE_TTL=600

# لو هتستخدم مصدر بمفتاح
PLAYER_VERIFY_KEY=
PLAYER_VERIFY_URL=

# اختياري: كوكي + client id لمصدر shop2game (لازم يتاخدوا من نفس IP السيرفر)
PLAYER_VERIFY_SHOP2GAME_COOKIE=
PLAYER_VERIFY_SHOP2GAME_CLIENTID=

# اختياري: بيانات جلسة Midasbuy لو عايز تجرب مسار PUBG المباشر
PLAYER_VERIFY_MIDASBUY_KEY=
PLAYER_VERIFY_MIDASBUY_IV=
PLAYER_VERIFY_MIDASBUY_CTOKEN=
```

في الكنترولر:

```php
use PlayerVerify\Contracts\PlayerIdVerifier;

public function check(Request $request, PlayerIdVerifier $verifier)
{
    $result = $verifier->verify('freefire', $request->input('player_id'));

    // $result = [
    //   'found' => true, 'nickname' => '...', 'region' => 'EG', 'provider' => 'shop2game',
    //   'code' => 'SUCCESS', 'message' => '...', 'cached' => false, 'attempts' => [...]
    // ]
}
```

بدون لارافيل (استضافة عادية):

```php
require 'player-verify/bootstrap.php';

$verifier = PlayerVerify\Factory::make([
    'driver' => 'shop2game,codashop',
    'timeout' => 6,
]);

$result = $verifier->verify('freefire', '608823917');
```

## 3. قواعد لازم تتطبق في الواجهة

| code | معناه | اللي يتقال للعميل |
|---|---|---|
| `SUCCESS` | لقينا الاسم | اعرض الاسم واطلب تأكيده قبل الدفع |
| `NOT_FOUND` | مصدر موثوق قال الحساب مش موجود | "اتأكد من الـID" |
| `UNVERIFIED` | مصادرنا مش قادرة تجيب إجابة دلوقتي | "مش قادرين نتأكد دلوقتي، هنراجع قبل التنفيذ" |
| `RATE_LIMITED` | وصلنا حد المصدر | زي UNVERIFIED |
| `INVALID_INPUT` | الـID غلط في الشكل | "الـID أرقام بس من 6 لـ15 رقم" |

`UNVERIFIED` مش فشل ومش "الحساب مش موجود". لو حولته لـ"مش موجود" هتخسر عميل حقيقي
بسبب عطل عند طرف تالت. الكود بيعمل كده تلقائي.

## 4. القياسات (25 ديسمبر 2025)

| المصدر | مفتاح؟ | النتيجة الفعلية | صالح للسيرفر؟ |
|---|---|---|---|
| shop2game.com (Garena الرسمي) | لا | شغال في المتصفح، رجّع اسم حقيقي | لا: DataDome 403 |
| Midasbuy getCharac (PUBG) | لا | التشفير مقبول، بس ret 1101 "risk verify" | لا |
| Codashop initPayment | لا | بيرد 200، بس "Topup region blocked" لمصر | حسب الدولة |
| GoPay Games | لا | "Unknown User" لأرقام فري فاير معروفة | لا (إندونيسيا بس) |
| GameCheck (evogamestore) | مفتاح مجاني | مفتاح مطلوب، 10 فحوصات/يوم، والمصدر كان واقع 503 | حدوده ضيقة |
| GameIDChecker (ويب) | لا | رجّع valid:false لأرقام حقيقية، و502 لببجي | لا |
| GameIDChecker (RapidAPI) | مفتاح | 300 مجانًا/شهر، Pro 4.99$ = 300 ألف/شهر | آه |
| Volsever | مفتاح | بيبيع "Shop2Game MENA Automation" مدفوعة | آه |

### أدلة الأسماء اللي رجعت

- **Free Fire** `608823917` → `متجرM8N` — من shop2game.com (مركز الشحن الرسمي، مصر)، صورة في المرفقات.
- **PUBG Mobile** `5920831844` → `Khalid1100` — من midasbuy.com (صفحة مصر)، صورة في المرفقات.

الاتنين اشتغلوا في متصفح حقيقي. نفس الطلبات من سيرفر (PHP/cURL) اترفضت.

## 5. القيود بصراحة

**shop2game**: محمي بـ DataDome. كوكي `datadome` مربوط بالـIP، فلو أخدته من جهاز تاني
مش هينفع. الحل الوحيد المستقر: تشغيل متصفح (headless Chrome) على نفس السيرفر، أو كوكي
يتاخد من نفس IP السيرفر. الشروط: الاستخدام العادي للشحن، مش استعلام جماعي.

**Midasbuy**: الصفحة بتشغل SDK مخاطر من Tencent (Aegis) وبتبعت بصمة جهاز. أي طلب من
بره المتصفح بيرجع `ret 1101`. القيم اللي في الكود (مفتاح/IV/ctoken) بتتقبل، بس البوابة
بترفض. لو جربت من IP سيرفر مصري نضيف ممكن تنجح، وممكن تفضل مرفوضة.

**Codashop**: مفيش فرع لمصر أو الشرق الأوسط لفري فاير، فبيرجع "region blocked" للحسابات
المصرية. مفيد لو عملاءك من إندونيسيا/ماليزيا/الفلبين.

**GameCheck**: 10 فحوصات لكل مفتاح في اليوم، و5 في الدقيقة. مش مناسب لمتجر فيه زوار.

**GameIDChecker (بدون مفتاح)**: 5 طلبات في الدقيقة لكل IP، ورجّع `valid:false` لأرقام
موجودة فعلاً. يعني نتيجته السلبية مش دليل.

**مصادر مجانية عامة**: أي endpoint مبني على استعلام متجر تالت ممكن يتقفل أو يتغير من غير
إشعار. ده اللي بيخلي الناس تبيع "automation" مدفوعة.

## 6. أرخص خيار مدفوع

| العرض | السعر | الحد |
|---|---|---|
| GameIDChecker عبر RapidAPI | 0$ | 300 طلب/شهر |
| GameIDChecker Pro | 4.99$/شهر | 300,000 طلب/شهر |
| PUBG Global CheckID Pro | 4.99$/شهر | 1,500 طلب/يوم |
| PUBG Global CheckID Ultra | 9.99$/شهر | 5,000 طلب/يوم |
| GameCheck | 0$ | 10 طلبات/يوم |

لو المتجر بيبيع ل مصر، الأنسب: مصدر مدفوع للـPUBG (4.99$) + متصفح مُدار للـFree Fire
على سيرفرك، أو مصدر مدفوع للاتنين وتريح دماغك.

## 7. الاختبار

```bash
php tests/unit.php                                   # منطق السلسلة والكاش بدون شبكة
php tests/run.php freefire 608823917                 # حقيقي
php tests/run.php pubgmobile 5920831844 midasbuy     # حقيقي
```

`run.php` بيطبع كل مصدر جرّبه وليه فشل، وده اللي بيوريك على سيرفرك بالظبط إيه اللي شغال.
