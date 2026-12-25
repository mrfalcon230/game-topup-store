# نشر المتجر على Render

الملفات الجاهزة في الريبو: `Dockerfile` و`docker/entrypoint.sh` و`render.yaml`.

## اللي بيعمله الـimage

- `php:8.3-cli-alpine` + امتداد `pdo_sqlite`، والـvendor بيتجهّز في stage لوحده بـ`--no-dev`.
- الـCSS والـJS بيتبنوا في stage تاني بـ`npm ci && npm run build`.
- المتجر بيشتغل على **SQLite** في `database/database.sqlite` — مفيش خدمة قاعدة بيانات منفصلة.
  **ده للتجربة على Render بس.** الإعداد الافتراضي في المشروع بقى **MySQL 8+**
  (`docker compose up -d` بيقوم بالداتابيز والتطبيق والـworker والـscheduler مع
  بعض). لو هتنشر على Render للإنتاج، اربط MySQL خارجي (PlanetScale أو RDS أو
  أي مزوّد) واضبط `DB_HOST`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`؛ الصورة
  فيها `pdo_mysql` جاهز.

## إزاي البوت بيتصرف مع ديسك بيتمسح

`docker/entrypoint.sh` بيعمل بالترتيب:

1. لو `.env` مش موجود، بياخده من `.env.example`.
2. لو `APP_KEY` مش متظبط، بيولّد واحد.
3. لو `APP_URL` مش متظبط و`RENDER_EXTERNAL_URL` موجود (Render بيبعته)، بيستخدمه — عشان اللينكات والـCSS ميلفّوش على 127.0.0.1.
4. `php artisan migrate --force`.
5. `php artisan store:seeded` — لو المتجر فاضي، `db:seed --force`. الاختبار على البيانات مش على وجود الملف، فالبوت التاني مش بيضاعف المنتجات.
6. `storage:link` ثم كاش للإعدادات والراوتس والـviews.
7. بيشغّل `php artisan serve` على `$PORT`.

## خطوات Render (يدوية، من حسابك)

1. اربط GitHub واختار الريبو، وRender هيقرا `render.yaml` لوحده.
2. الخدمة `topup-store`، الخطة Free، المنطقة Frankfurt.
3. في Environment:
   - `ADMIN_EMAIL` = الإيميل اللي هتدخل بيه لوحة التحكم.
   - `ADMIN_PASSWORD` = Render بيولّده عشوائي (`generateValue: true`) — تقراه من الداشبورد، ومش مكتوب في أي ملف هنا.
   - `APP_KEY` = Render بيولّده كذلك.
4. Health check على `/up`.
5. أول deploy بياخد كام دقيقة (بناء الـassets). بعدها اللينك الثابت `https://<service>.onrender.com`.

## حاجات لازم تعرفها

- **الخطة المجانية بتصحّي الخدمة بعد سكون** (~٥٠ ثانية أول طلب بعد فترة خمول).
- **كل deploy بيدي ديسك جديد**، فالبوت بيعيد الـseed. أي بيانات حقيقية (أوردرات، أكواد) هتضيع — ده متجر عرض، مش متجر شغّال.
- الإيميل مش متظبط، فمفيش رسايل بتتبعت؛ الطلبات بتظهر في لوحة التحكم بس.
