<?php

namespace App\Installer;

/**
 * What the server has to provide before the installer will touch anything.
 *
 * Every failing row carries the command or the panel screen that fixes it: a
 * person on shared hosting has no SSH, so a bare "something went wrong" would
 * leave them stuck.
 */
final class Requirements
{
    /** The store calls these itself; without one of them it breaks at runtime. */
    public const REQUIRED_EXTENSIONS = [
        'pdo' => 'الاتصال بقواعد البيانات',
        'mbstring' => 'النصوص العربية',
        'openssl' => 'التشفير وجلسات الدخول',
        'fileinfo' => 'التعرف على نوع الملفات المرفوعة',
        'gd' => 'قص وتصغير صور المنتجات',
        'bcmath' => 'حساب المبالغ بدون كسور عشرية غلط',
        'zip' => 'تصدير الأكواد',
        'curl' => 'بوابات الدفع والتحديث',
        'tokenizer' => 'تشغيل الكود نفسه',
        'ctype' => 'التحقق من المدخلات',
        'json' => 'واجهة الـAPI',
        'session' => 'تسجيل الدخول',
        'dom' => 'قراءة صفحات HTML',
        'xml' => 'ملفات الإعدادات',
        'xmlwriter' => 'ملفات الإعدادات',
    ];

    /**
     * Checked and shown, but not a wall: the code in this project never calls
     * them today. A host without intl can still run the store.
     */
    public const OPTIONAL_EXTENSIONS = [
        'intl' => 'تحسّن تنسيق الأسعار والتواريخ بالعربي',
        'exif' => 'بتقرا بيانات الصور',
    ];

    /**
     * An extension can be loaded and still miss the encoder the shop calls:
     * gd without WebP installs cleanly and fails on the first product image.
     */
    public const REQUIRED_FUNCTIONS = [
        'imagewebp' => 'صور المنتجات بصيغة WebP',
        'imagecreatefromwebp' => 'قراءة صور WebP المرفوعة',
    ];

    private const MIN_PHP = '8.2.0';

    /**
     * @return array{
     *     blockers: int,
     *     warnings: int,
     *     groups: list<array{title: string, rows: list<array<string, mixed>>}>
     * }
     */
    public static function run(): array
    {
        $groups = [
            [
                'title' => 'إصدار PHP',
                'rows' => [self::phpVersion()],
            ],
            [
                'title' => 'الإضافات المطلوبة',
                'rows' => self::extensionRows(self::REQUIRED_EXTENSIONS, true),
            ],
            [
                'title' => 'قدرات الصور',
                'rows' => self::functionRows(self::REQUIRED_FUNCTIONS),
            ],
            [
                'title' => 'إضافات مستحسنة (بتساعد، مش شرط)',
                'rows' => self::extensionRows(self::OPTIONAL_EXTENSIONS, false),
            ],
            [
                'title' => 'صلاحيات الكتابة',
                'rows' => self::writableRows(),
            ],
            [
                'title' => 'ملفات الواجهة',
                'rows' => [self::buildAssets()],
            ],
        ];

        $blockers = 0;
        $warnings = 0;

        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                if ($row['ok']) {
                    continue;
                }

                $row['required'] ? $blockers++ : $warnings++;
            }
        }

        return ['blockers' => $blockers, 'warnings' => $warnings, 'groups' => $groups];
    }

    /**
     * A function, not an extension name: gd can be loaded without WebP.
     *
     * @param  array<string, string>  $functions
     * @return list<array<string, mixed>>
     */
    private static function functionRows(array $functions): array
    {
        $rows = [];

        foreach ($functions as $function => $label) {
            $ok = function_exists($function);

            $rows[] = [
                'key' => $function,
                'label' => $label,
                'value' => $ok ? $function.'() متاحة' : $function.'() غير متاحة',
                'ok' => $ok,
                'required' => true,
                'fix' => 'ثبّت gd بدعم WebP (على Debian: apt install php8.4-gd) وأعد تشغيل PHP.',
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function phpVersion(): array
    {
        $current = PHP_VERSION;
        $ok = version_compare($current, self::MIN_PHP, '>=');

        return [
            'key' => 'php',
            'label' => 'PHP '.self::MIN_PHP.' أو أحدث',
            'value' => 'الموجود: '.$current,
            'ok' => $ok,
            'required' => true,
            'fix' => $ok ? null : 'اختار إصدار PHP 8.2 أو أحدث من لوحة الاستضافة (cPanel: Select PHP Version)، أو ثبّته على السيرفر: sudo apt install php8.3-fpm php8.3-cli',
        ];
    }

    /**
     * @param  array<string, string>  $list
     * @return list<array<string, mixed>>
     */
    private static function extensionRows(array $list, bool $required): array
    {
        $rows = [];

        foreach ($list as $extension => $purpose) {
            $ok = extension_loaded($extension);

            $rows[] = [
                'key' => 'ext-'.$extension,
                'label' => $extension,
                'value' => $ok ? $purpose : 'مش مثبتة, '.$purpose,
                'ok' => $ok,
                'required' => $required,
                'fix' => $ok ? null : self::extensionFix($extension),
            ];
        }

        return $rows;
    }

    private static function extensionFix(string $extension): string
    {
        $package = 'php-'.$extension;

        return 'ثبّتها: sudo apt install '.$package.' (أو php8.3-'.$extension.'). '
            .'على cPanel: Select PHP Version ← Extensions ← علّم على '.$extension.'. '
            .'على استضافة مشتركة من غير تحكم: كلّم الدعم واطلب تفعيل '.$extension.'.';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function writableRows(): array
    {
        $rows = [];

        $targets = [
            'storage' => storage_path(),
            'storage/framework' => storage_path('framework'),
            'storage/framework/sessions' => storage_path('framework/sessions'),
            'storage/framework/views' => storage_path('framework/views'),
            'storage/framework/cache' => storage_path('framework/cache'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
            '.env' => base_path('.env'),
            'database' => database_path(),
        ];

        foreach ($targets as $label => $path) {
            $rows[] = self::writableRow($label, $path);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function writableRow(string $label, string $path): array
    {
        $isFile = str_ends_with($path, '.env') && is_file($path);
        $exists = file_exists($path);
        $writable = $exists ? is_writable($path) : is_writable(dirname($path));

        // is_writable answers for the PHP user; an actual write answers for the
        // filesystem. Both have to agree before the installer trusts it.
        $probeOk = false;
        $probeError = null;

        if ($writable) {
            $probe = $isFile ? $path : rtrim($path, '/').'/.install-probe';

            $handle = @fopen($probe, $isFile ? 'a' : 'w');

            if ($handle === false) {
                $probeError = error_get_last()['message'] ?? 'الكتابة فشلت';
            } else {
                fclose($handle);

                if (! $isFile) {
                    @unlink($probe);
                }

                $probeOk = true;
            }
        }

        $ok = $writable && $probeOk;

        return [
            'key' => 'write-'.$label,
            'label' => $label,
            'value' => $ok
                ? 'قابل للكتابة'
                : ($exists
                    ? ($writable ? 'الكتابة فشلت: '.$probeError : 'مش قابل للكتابة')
                    : 'المجلد مش موجود'),
            'ok' => $ok,
            'required' => true,
            'fix' => $ok ? null : self::chmodFix($label, $path),
        ];
    }

    private static function chmodFix(string $label, string $path): string
    {
        if ($label === '.env') {
            return 'الانستولر محتاج يكتب في .env: chmod 664 '.$path.' (والمالك هو مستخدم PHP). لو الملف مش موجود، ارفع .env.example باسم .env.';
        }

        return 'المجلد '.$label.' مش قابل للكتابة, اعمل chmod 775 '.$path.' وخلّي المالك مستخدم الويب (www-data على VPS، أو مستخدم الحساب على cPanel).';
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildAssets(): array
    {
        $manifest = public_path('build/manifest.json');
        $ok = is_file($manifest);

        return [
            'key' => 'build',
            'label' => 'public/build',
            'value' => $ok ? 'ملفات الواجهة موجودة' : 'manifest.json مش موجود',
            'ok' => $ok,
            'required' => true,
            'fix' => $ok ? null : 'مجلد public/build ناقص. ارفع المجلد كامل من نسخة المشروع، أو لو عندك Node شغّل: npm ci && npm run build',
        ];
    }
}
