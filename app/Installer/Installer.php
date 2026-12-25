<?php

namespace App\Installer;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The work behind the seven screens: what the server must have, what goes into
 * .env, how the schema gets built without a shell, and the lock that stops the
 * whole thing from running twice.
 */
final class Installer
{
    public const SESSION = 'install';

    public const STEPS = [
        'requirements' => 'فحص المتطلبات',
        'database' => 'الداتابيز',
        'env' => 'كتابة .env',
        'migrate' => 'الميجريشن والكتالوج',
        'admin' => 'حساب الأدمن',
        'store' => 'إعدادات المتجر',
        'done' => 'خلص',
    ];

    public static function lockPath(): string
    {
        return storage_path('app/installed.lock');
    }

    public static function isLocked(): bool
    {
        return is_file(self::lockPath());
    }

    /**
     * Re-enabling is a deliberate act: INSTALLER_ENABLED=true in .env, or
     * deleting storage/app/installed.lock by hand. Nothing in the UI can do it.
     */
    public static function reenabled(): bool
    {
        return filter_var(config('app.installer_enabled', false), FILTER_VALIDATE_BOOL);
    }

    public static function available(): bool
    {
        return ! self::isLocked() || self::reenabled();
    }

    /**
     * The directories a fresh upload is often missing, because git and zip
     * both drop empty folders.
     */
    public static function ensureStorage(): void
    {
        foreach (['app', 'app/public', 'framework', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            $path = storage_path($dir);

            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }
        }

        if (! is_dir(base_path('bootstrap/cache'))) {
            @mkdir(base_path('bootstrap/cache'), 0775, true);
        }
    }

    /**
     * Sessions and cookies are encrypted, so the app cannot answer a single
     * page without a key. On a fresh copy there is none yet: the installer
     * makes one and writes it where every later request will find it.
     */
    public static function bootstrapKey(): void
    {
        if ((string) config('app.key') !== '') {
            return;
        }

        $env = EnvFile::project();

        if (! $env->exists() && is_file(base_path('.env.example'))) {
            @copy(base_path('.env.example'), $env->path());
            @chmod($env->path(), 0600);
        }

        $existing = $env->get('APP_KEY');

        if (is_string($existing) && $existing !== '') {
            config(['app.key' => $existing]);

            return;
        }

        $key = 'base64:'.base64_encode(random_bytes(32));

        // The key has to outlive this request, or the visitor loses the wizard
        // on the next click. If .env is not writable the requirements screen
        // says so; the key still works for the current request.
        try {
            if ($env->exists() && $env->writable()) {
                $env->put(['APP_KEY' => $key]);
            }
        } catch (\Throwable) {
            // Reported on the requirements screen, not fatal here.
        }

        config(['app.key' => $key]);
    }

    public static function keyWasPersisted(): bool
    {
        return (string) EnvFile::project()->get('APP_KEY', '') !== '';
    }

    /**
     * The address the store will answer on: the one the installer is being
     * used from, which is the only one known to be right.
     */
    public static function detectUrl(Request $request): string
    {
        return ($request->isSecure() ? 'https' : 'http').'://'.$request->getHttpHost();
    }

    /**
     * A shop may only boot as production when the three guards the app checks
     * at boot are satisfied: a real payment gateway, a fresh APP_KEY and a
     * trusted proxy. Otherwise the app refuses to start, so the installer keeps
     * the store in local mode and says why on the way out.
     *
     * @return array{ready: bool, reasons: list<string>}
     */
    public static function productionReady(?EnvFile $file = null): array
    {
        $env = ($file ?? EnvFile::project())->values();
        $reasons = [];

        $provider = (string) ($env['PAYMENT_PROVIDER'] ?? 'fakegateway');

        if ($provider === '' || $provider === 'fakegateway') {
            $reasons[] = 'بوابة الدفع لسه fakegateway (دفع تجريبي).';
        }

        if (trim((string) ($env['TRUSTED_PROXIES'] ?? '')) === '') {
            $reasons[] = 'TRUSTED_PROXIES فاضي.';
        }

        if ((string) ($env['APP_KEY'] ?? '') === '') {
            $reasons[] = 'APP_KEY لسه مش متولد.';
        }

        return ['ready' => $reasons === [], 'reasons' => $reasons];
    }

    /**
     * @param  array<string, string>  $db
     * @return array<string, string>
     */
    public static function envValues(array $db, Request $request, ?EnvFile $file = null): array
    {
        $driver = $db['driver'];
        $secure = $request->isSecure();
        $production = self::productionReady($file)['ready'];

        $values = [
            'APP_ENV' => $production ? 'production' : 'local',
            'APP_DEBUG' => 'false',
            'APP_URL' => self::detectUrl($request),
            'DB_CONNECTION' => $driver,
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'database',
            'FILESYSTEM_DISK' => 'public',
            'LOG_LEVEL' => 'warning',
            'SESSION_SECURE_COOKIE' => $secure ? 'true' : 'false',
        ];

        if ($driver === 'sqlite') {
            $values['DB_DATABASE'] = $db['database'];
        } else {
            $values['DB_HOST'] = $db['host'];
            $values['DB_PORT'] = $db['port'];
            $values['DB_DATABASE'] = $db['database'];
            $values['DB_USERNAME'] = $db['username'];
            $values['DB_PASSWORD'] = $db['password'];
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $db
     * @return array{written: array<string, string>, key: string}
     */
    public static function writeEnv(array $db, Request $request): array
    {
        $env = EnvFile::project();

        if (! $env->exists()) {
            if (! is_file(base_path('.env.example'))) {
                throw new \RuntimeException('.env مش موجود و .env.example كمان مش موجود. ارفع .env.example مع المشروع.');
            }

            if (! @copy(base_path('.env.example'), $env->path())) {
                throw new \RuntimeException('مش قادر أعمل ملف .env. المجلد الرئيسي للمشروع مش قابل للكتابة, اعمل chmod 775 على مجلد المشروع.');
            }
        }

        if (! $env->writable()) {
            throw new \RuntimeException('ملف .env مش قابل للكتابة, اعمل chmod 664 .env وخلّي المالك مستخدم الويب.');
        }

        $values = self::envValues($db, $request);

        // An existing key is the store's identity: rewriting it would log every
        // shopper out and break encrypted columns.
        $existingKey = (string) $env->get('APP_KEY', '');

        if ($existingKey === '') {
            $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
            $keyState = 'اتولد مفتاح جديد';
        } else {
            $keyState = 'المفتاح القديم فضل زي ما هو';
        }

        $env->put($values);

        return [
            'written' => $values,
            'key' => $keyState,
            'env' => $values['APP_ENV'],
            'production_reasons' => self::productionReady()['reasons'],
        ];
    }

    /**
     * Point this process at the database named in .env, whatever it booted
     * with. config:cache from an older deploy would otherwise win.
     */
    public static function applyEnvDatabase(?EnvFile $file = null): void
    {
        $values = ($file ?? EnvFile::project())->values();
        $driver = $values['DB_CONNECTION'] ?? 'sqlite';
        $connection = (array) config('database.connections.'.$driver, []);

        $connection['driver'] = $driver;

        if ($driver === 'sqlite') {
            $connection['database'] = $values['DB_DATABASE'] ?? database_path('database.sqlite');
        } else {
            $connection['host'] = $values['DB_HOST'] ?? '127.0.0.1';
            $connection['port'] = $values['DB_PORT'] ?? null;
            $connection['database'] = $values['DB_DATABASE'] ?? '';
            $connection['username'] = $values['DB_USERNAME'] ?? '';
            $connection['password'] = $values['DB_PASSWORD'] ?? '';
        }

        // Purging a connection that already points where it should drops the
        // open handle for nothing, and on SQLite that is a lock the next query
        // has to wait for.
        $current = (array) config('database.connections.'.$driver, []);
        $unchanged = config('database.default') === $driver
            && ($current['database'] ?? null) === ($connection['database'] ?? null)
            && ($current['host'] ?? null) === ($connection['host'] ?? null);

        if ($unchanged) {
            return;
        }

        config([
            'database.default' => $driver,
            'database.connections.'.$driver => $connection,
        ]);

        DB::purge($driver);
    }

    public static function ensureSqliteFile(): void
    {
        $values = EnvFile::project()->values();

        if (($values['DB_CONNECTION'] ?? '') !== 'sqlite') {
            return;
        }

        $path = $values['DB_DATABASE'] ?? '';

        if ($path === '' || is_file($path)) {
            return;
        }

        if (! is_dir(dirname($path)) || ! is_writable(dirname($path))) {
            throw new \RuntimeException('مش قادر أعمل ملف SQLite في '.dirname($path).'. المجلد مش قابل للكتابة, chmod 775 على database/.');
        }

        if (@touch($path) === false) {
            throw new \RuntimeException('مش قادر أعمل ملف SQLite في '.$path.', راجع صلاحيات المجلد.');
        }
    }

    /**
     * Migrate and seed, in process, behind a lock.
     *
     * Two tabs, or a refresh on a slow host, must not run the catalogue twice.
     *
     * @return array{ok: bool, output: string, message: string, seeded: bool}
     */
    public static function migrateAndSeed(): array
    {
        self::applyEnvDatabase();
        self::ensureSqliteFile();

        $lockFile = storage_path('framework/install-run.lock');
        $handle = @fopen($lockFile, 'c');

        if ($handle === false) {
            return ['ok' => false, 'output' => '', 'seeded' => false, 'message' => 'مش قادر أعمل ملف القفل في storage/framework, راجع صلاحيات storage.'];
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return ['ok' => false, 'output' => '', 'seeded' => false, 'message' => 'فيه عملية تثبيت شغالة في تاب تاني دلوقتي. استنى لحد ما تخلص وبعدين حدّث الصفحة.'];
        }

        $output = '';
        $seeded = false;

        try {
            Artisan::call('config:clear');
            $output .= Artisan::output();

            Artisan::call('migrate', ['--force' => true]);
            $output .= Artisan::output();

            if (Product::query()->exists()) {
                $output .= "الكتالوج موجود بالفعل (".Product::query()->count()." منتج), مش هيتكرر.\n";
            } else {
                Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\CurrencySeeder', '--force' => true]);
                $output .= Artisan::output();

                Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\CatalogSeeder', '--force' => true]);
                $output .= Artisan::output();

                $seeded = true;
            }

            try {
                Artisan::call('storage:link');
                $output .= Artisan::output();
            } catch (\Throwable $e) {
                $output .= "تعذر عمل storage:link (الصور هتشتغل من المسار المباشر): ".$e->getMessage()."\n";
            }

            $count = Product::query()->count();

            if ($count === 0) {
                return ['ok' => false, 'output' => $output, 'seeded' => $seeded, 'message' => 'الميجريشن مشي، بس الكتالوج طلع فاضي. راجع اللوج في storage/logs.'];
            }

            return [
                'ok' => true,
                'output' => $output,
                'seeded' => $seeded,
                'message' => 'الميجريشن خلص والكتالوج فيه '.$count.' منتج.',
            ];
        } catch (\Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'output' => $output,
                'seeded' => $seeded,
                'message' => self::explainDatabaseFailure($e),
            ];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function explainDatabaseFailure(\Throwable $e): string
    {
        $text = $e->getMessage();

        if (str_contains($text, 'could not find driver')) {
            return 'امتداد الداتابيز مش مثبت على السيرفر (could not find driver). ثبّت pdo_mysql أو pdo_sqlite وارجع للخطوة الأولى.';
        }

        if (str_contains($text, 'Access denied')) {
            return 'السيرفر رفض دخول مستخدم الداتابيز. راجع الباسورد في الخطوة الثانية.';
        }

        if (str_contains($text, 'Unknown database')) {
            return 'الداتابيز مش موجودة على السيرفر. اعملها من لوحة الاستضافة وارجع للخطوة الثانية.';
        }

        if (str_contains($text, 'Connection refused') || str_contains($text, 'No such host')) {
            return 'مش قادر أوصل لسيرفر الداتابيز. راجع الهوست والبورت في الخطوة الثانية.';
        }

        return 'الميجريشن وقف: '.mb_substr($text, 0, 300).', التفاصيل الكاملة في storage/logs/laravel.log.';
    }

    /**
     * @return list<string> what is wrong with the password, empty when it is fine
     */
    public static function passwordProblems(string $password, string $name, string $email): array
    {
        $problems = [];

        if (mb_strlen($password) < 10) {
            $problems[] = 'الباسورد لازم ١٠ حروف على الأقل.';
        }

        if (preg_match('/[a-z]/', $password) !== 1 || preg_match('/[A-Z]/', $password) !== 1) {
            $problems[] = 'لازم فيه حرف كبير وحرف صغير.';
        }

        if (preg_match('/\d/', $password) !== 1) {
            $problems[] = 'لازم فيه رقم.';
        }

        if (preg_match('/[^A-Za-z0-9]/', $password) !== 1) {
            $problems[] = 'لازم فيه رمز زي ! أو # أو @.';
        }

        $common = ['password', '123456', 'qwerty', 'admin', 'welcome', 'iloveyou', 'letmein', 'topup'];

        foreach ($common as $weak) {
            if (stripos($password, $weak) !== false) {
                $problems[] = 'الباسورد فيه كلمة شائعة («'.$weak.'»), دي أول حاجة أي حد بيجربها.';
                break;
            }
        }

        $local = strtolower(strtok($email, '@') ?: '');

        if ($local !== '' && mb_strlen($local) >= 4 && stripos($password, $local) !== false) {
            $problems[] = 'الباسورد فيه جزء من الإيميل, سهل يتخمّن.';
        }

        $first = strtolower(trim(explode(' ', $name)[0] ?? ''));

        if ($first !== '' && mb_strlen($first) >= 4 && stripos($password, $first) !== false) {
            $problems[] = 'الباسورد فيه اسمك, سهل يتخمّن.';
        }

        return $problems;
    }

    /**
     * @return array{ok: bool, message: string, user?: User}
     */
    public static function createAdmin(string $name, string $email, string $password, ?EnvFile $file = null): array
    {
        self::applyEnvDatabase($file);

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->isAdmin()) {
                return ['ok' => true, 'message' => 'الإيميل ده أدمن موجود بالفعل, استخدمه للدخول.', 'user' => $existing];
            }

            return ['ok' => false, 'message' => 'الإيميل ده مستخدم لحساب عميل. اختار إيميل تاني، أو ارفع صلاحية الحساب ده من لوحة الإدارة بعد التثبيت.'];
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
        ]);

        // `role` is not mass-assignable any more, on purpose: a registration
        // form must never be able to set it. The installer sets it on the model
        // itself, after the row exists.
        $user->forceFill([
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ])->save();

        return ['ok' => true, 'message' => 'حساب الأدمن اتعمل.', 'user' => $user];
    }

    /**
     * @param  array{store_name: string, currency: string, support_email?: string|null, logo?: string|null}  $data
     */
    public static function saveSettings(array $data): void
    {
        Setting::put('store_name', $data['store_name']);
        Setting::put('default_currency', $data['currency']);
        Setting::put('support_email', (string) ($data['support_email'] ?? ''));
        Setting::put('maintenance_mode', '0');

        if (! empty($data['logo'])) {
            Setting::put('store_logo', $data['logo']);
        }

        if (! Setting::get('low_stock_threshold')) {
            Setting::put('low_stock_threshold', '5');
        }

        $env = EnvFile::project();

        if ($env->writable()) {
            $env->put(['APP_NAME' => $data['store_name']]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        $env = EnvFile::project()->values();

        $products = 0;
        $admins = 0;

        try {
            self::applyEnvDatabase();
            $products = Product::query()->count();
            $admins = User::query()->where('role', UserRole::Admin->value)->count();
        } catch (\Throwable) {
            // The done screen still renders; the numbers just stay at zero.
        }

        return [
            'url' => (string) ($env['APP_URL'] ?? ''),
            'driver' => (string) ($env['DB_CONNECTION'] ?? ''),
            'products' => $products,
            'admins' => $admins,
            'admin_email' => (string) (session(self::SESSION.'.admin.email') ?? ''),
            'store_name' => (string) (Setting::get('store_name') ?? ''),
            'php' => PHP_VERSION,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    public static function lock(array $summary): void
    {
        $path = self::lockPath();

        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }

        $payload = [
            'installed_at' => now()->toIso8601String(),
            'app_url' => $summary['url'] ?? '',
            'db_connection' => $summary['driver'] ?? '',
            'admin_email' => $summary['admin_email'] ?? '',
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'products' => $summary['products'] ?? 0,
            'note' => 'عشان تفتح الانستولر تاني: امسح الملف ده يدوي، أو حط INSTALLER_ENABLED=true في .env وبعدها شيله.',
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (@file_put_contents($path, $json."\n") === false) {
            throw new \RuntimeException('مش قادر أقفل الانستولر: مش قادر أكتب storage/app/installed.lock. راجع صلاحيات storage.');
        }

        @chmod($path, 0600);
    }

    /**
     * Wipe the compiled views and config, so the freshly written .env is what
     * the next request reads.
     */
    public static function clearCaches(): void
    {
        foreach (['config:clear', 'view:clear', 'route:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (\Throwable) {
                // A cache that cannot be cleared is not a reason to fail the install.
            }
        }
    }
}
