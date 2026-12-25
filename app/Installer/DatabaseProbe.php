<?php

namespace App\Installer;

use PDO;
use PDOException;

/**
 * Talks to the database server the visitor typed in, before the app is
 * configured to use it.
 *
 * The reply is the engine's own answer, a version string on success, and on
 * failure a sentence that names the cause and what to do about it. The
 * password never appears in anything this class returns.
 */
final class DatabaseProbe
{
    /**
     * @param  array{driver: string, host?: string, port?: string, database: string, username?: string, password?: string}  $c
     * @return array{ok: bool, message: string, version?: string, detail?: string}
     */
    public static function test(array $c): array
    {
        $driver = $c['driver'] ?? 'mysql';

        try {
            if ($driver === 'sqlite') {
                return self::testSqlite($c['database'] ?? '');
            }

            if ($driver === 'pgsql') {
                return self::testServer('pgsql', $c);
            }

            if ($driver === 'mysql') {
                return self::testServer('mysql', $c);
            }

            return ['ok' => false, 'message' => 'نوع الداتابيز «'.$driver.'» مش مدعوم. اختار MySQL أو MariaDB أو Postgres أو SQLite.'];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => self::redact('مش قادر أوصل للداتابيز: '.$e->getMessage(), $c['password'] ?? ''),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array{ok: bool, message: string, version?: string, detail?: string}
     */
    private static function testServer(string $driver, array $c): array
    {
        $host = trim((string) ($c['host'] ?? 'localhost')) ?: 'localhost';
        $port = trim((string) ($c['port'] ?? '')) ?: ($driver === 'mysql' ? '3306' : '5432');
        $name = trim((string) ($c['database'] ?? ''));
        $user = (string) ($c['username'] ?? '');
        $password = (string) ($c['password'] ?? '');

        if ($name === '') {
            return ['ok' => false, 'message' => 'اسم الداتابيز فاضي. اكتب اسم الداتابيز اللي عملتها على السيرفر.'];
        }

        if ($driver === 'mysql' && ! extension_loaded('pdo_mysql')) {
            return ['ok' => false, 'message' => 'إضافة pdo_mysql مش مثبتة على السيرفر. ثبّتها: sudo apt install php8.3-mysql، أو فعّلها من Select PHP Version على cPanel.'];
        }

        if ($driver === 'pgsql' && ! extension_loaded('pdo_pgsql')) {
            return ['ok' => false, 'message' => 'إضافة pdo_pgsql مش مثبتة على السيرفر. ثبّتها: sudo apt install php8.3-pgsql.'];
        }

        $dsn = $driver === 'mysql'
            ? 'mysql:host='.$host.';port='.$port.';dbname='.$name.';charset=utf8mb4'
            : 'pgsql:host='.$host.';port='.$port.';dbname='.$name;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 6,
        ];

        try {
            $pdo = new PDO($dsn, $user, $password, $options);
        } catch (PDOException $e) {
            return self::explain($e, $driver, $host, $port, $name, $password);
        }

        $version = self::version($pdo, $driver);

        return [
            'ok' => true,
            'message' => 'الاتصال شغال. السيرفر رد بـ'.$version.'.',
            'version' => $version,
        ];
    }

    /**
     * @return array{ok: bool, message: string, version?: string, detail?: string}
     */
    private static function testSqlite(string $path): array
    {
        $path = trim($path);

        if ($path === '') {
            return ['ok' => false, 'message' => 'مسار ملف SQLite فاضي. اكتب مسار كامل زي /home/user/store/database/database.sqlite'];
        }

        if (! extension_loaded('pdo_sqlite') && ! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return ['ok' => false, 'message' => 'إضافة pdo_sqlite مش مثبتة على السيرفر. ثبّتها: sudo apt install php8.3-sqlite3.'];
        }

        $dir = dirname($path);

        if (! is_dir($dir)) {
            return ['ok' => false, 'message' => 'المجلد '.$dir.' مش موجود. اعمل المجلد الأول أو صحّح المسار.'];
        }

        if (! is_writable($dir)) {
            return ['ok' => false, 'message' => 'المجلد '.$dir.' مش قابل للكتابة, اعمل chmod 775 '.$dir.' وخلّي المالك مستخدم الويب.'];
        }

        // A probe file next to the real one: a failed test must not leave a
        // half-created database behind.
        $probe = $dir.'/.install-probe.sqlite';

        try {
            $pdo = new PDO('sqlite:'.$probe, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $version = 'SQLite '.$pdo->query('select sqlite_version()')->fetchColumn();
            $pdo = null;
        } catch (PDOException $e) {
            @unlink($probe);

            return ['ok' => false, 'message' => 'مش قادر أفتح ملف SQLite في '.$dir.': '.$e->getMessage()];
        }

        @unlink($probe);

        return ['ok' => true, 'message' => 'المجلد قابل للكتابة و SQLite شغال. '.$version.'.', 'version' => $version];
    }

    private static function version(PDO $pdo, string $driver): string
    {
        try {
            $raw = (string) $pdo->query($driver === 'mysql' ? 'select version()' : 'select version()')->fetchColumn();
        } catch (\Throwable) {
            return $driver === 'mysql' ? 'MySQL/MariaDB' : 'Postgres';
        }

        if ($driver === 'pgsql') {
            // "PostgreSQL 16.2 (Ubuntu ...) on x86_64...", the first two words
            // are the part a person recognises.
            $parts = explode(' ', $raw);

            return trim(($parts[0] ?? 'PostgreSQL').' '.($parts[1] ?? ''));
        }

        return 'MySQL/MariaDB '.$raw;
    }

    /**
     * @return array{ok: bool, message: string, detail?: string}
     */
    private static function explain(PDOException $e, string $driver, string $host, string $port, string $name, string $password): array
    {
        $code = (string) ($e->errorInfo[1] ?? '');
        $state = (string) ($e->errorInfo[0] ?? $e->getCode());
        $raw = self::redact($e->getMessage(), $password);

        $message = match (true) {
            $driver === 'mysql' && $code === '1045' => 'اسم المستخدم أو الباسورد غلط. راجع بيانات مستخدم الداتابيز في لوحة الاستضافة (غالبًا اسم المستخدم بيبدأ ببادئة الحساب).',
            $driver === 'mysql' && $code === '1049' => 'السيرفر شغال، بس الداتابيز «'.$name.'» مش موجودة. اعملها من لوحة الاستضافة (MySQL Databases ← Create) وجرب تاني.',
            $driver === 'mysql' && $code === '2005' => 'اسم السيرفر «'.$host.'» مش معروف. اكتب localhost أو عنوان IP صح.',
            $driver === 'mysql' && in_array($code, ['2002', '2003'], true) => 'مفيش MySQL بيرد على '.$host.':'.$port.'. اتأكد إن البورت صح وإن خدمة الداتابيز شغالة (sudo systemctl status mysql).',
            $driver === 'mysql' && in_array($code, ['1130', '1698'], true) => 'السيرفر رافض دخول المستخدم «'.($name ?: '؟').'» من العنوان ده. على cPanel ضيف المستخدم للداتابيز ومنحه كل الصلاحيات (Add User To Database ← All Privileges).',
            $driver === 'pgsql' && $state === '28P01' => 'الباسورد غلط لمستخدم Postgres ده.',
            $driver === 'pgsql' && $state === '3D000' => 'الداتابيز «'.$name.'» مش موجودة على Postgres. اعملها: sudo -u postgres createdb '.$name,
            $driver === 'pgsql' && in_array($state, ['08006', '08001', '7'], true) => 'مفيش Postgres بيرد على '.$host.':'.$port.'. اتأكد إن الخدمة شغالة وإن pg_hba.conf بيسمح بالاتصال.',
            $driver === 'pgsql' && $state === '28000' => 'Postgres رافض المستخدم «'.$name.'». راجع pg_hba.conf وصلاحيات المستخدم.',
            str_contains($raw, 'timed out') || str_contains($raw, 'timeout') => 'السيرفر مش بيرد على '.$host.':'.$port.' خلال ٦ ثواني. يا إما العنوان غلط، يا إما جدار الحماية قافل البورت.',
            default => 'السيرفر رفض الاتصال. الرسالة اللي رجعت: '.self::firstLine($raw),
        };

        return ['ok' => false, 'message' => $message, 'detail' => self::firstLine($raw)];
    }

    private static function firstLine(string $text): string
    {
        $line = trim(explode("\n", $text)[0] ?? $text);

        return mb_strlen($line) > 240 ? mb_substr($line, 0, 240).'…' : $line;
    }

    private static function redact(string $text, string $password): string
    {
        if ($password !== '' && mb_strlen($password) >= 3) {
            $text = str_replace($password, '***', $text);
        }

        return $text;
    }
}
