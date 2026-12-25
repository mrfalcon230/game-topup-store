<?php

namespace App\Installer;

/**
 * Reads and rewrites the project's .env while keeping its comments.
 *
 * A key that is already there is replaced in place; a key that is not is added
 * at the end under a marker, so a person opening the file still sees the
 * explanation blocks that came with .env.example.
 */
final class EnvFile
{
    private const MARKER = '# --- كتبها الانستولر ---';

    public function __construct(private readonly string $path) {}

    public static function project(): self
    {
        return new self(base_path('.env'));
    }

    public function path(): string
    {
        return $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    public function writable(): bool
    {
        if (is_file($this->path)) {
            return is_writable($this->path);
        }

        return is_writable(dirname($this->path));
    }

    /**
     * Every uncommented KEY=VALUE in the file, as plain strings.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];

        foreach ($this->lines() as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=(.*)$/', $line, $m) !== 1) {
                continue;
            }

            $values[$m[1]] = self::decode($m[2]);
        }

        return $values;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->values()[$key] ?? $default;
    }

    /**
     * Write several keys in one pass.
     *
     * @param  array<string, string|null>  $values
     */
    public function put(array $values): void
    {
        // The .env being replaced may hold a working database password, mail
        // credentials and an app key. A copy is taken before anything is
        // written, and a copy that fails stops the write: losing settings is
        // not something the installer gets to do.
        $this->backup();

        $lines = $this->lines();
        $appended = [];

        foreach ($values as $key => $value) {
            $rendered = $key.'='.self::encode((string) $value);
            $replaced = false;

            foreach ($lines as $i => $line) {
                if (preg_match('/^\s*'.$key.'\s*=/', $line) === 1) {
                    $lines[$i] = $rendered;
                    $replaced = true;
                    break;
                }
            }

            // A key that only exists as a comment (the production block of
            // .env.example has several) is switched on where it sits.
            if (! $replaced) {
                foreach ($lines as $i => $line) {
                    if (preg_match('/^\s*#\s*'.$key.'\s*=/', $line) === 1) {
                        $lines[$i] = $rendered;
                        $replaced = true;
                        break;
                    }
                }
            }

            if (! $replaced) {
                $appended[$key] = $rendered;
            }
        }

        if ($appended !== []) {
            $lines[] = '';
            $lines[] = self::MARKER;

            foreach ($appended as $rendered) {
                $lines[] = $rendered;
            }
        }

        $body = rtrim(implode("\n", $lines), "\n")."\n";

        if (@file_put_contents($this->path, $body) === false) {
            throw new \RuntimeException('مش قادر أكتب ملف .env. الملف أو المجلد مش قابل للكتابة.');
        }

        @chmod($this->path, 0600);
    }

    /**
     * Copies the current file next to itself, stamped, so a half-finished
     * install can always be put back the way it was.
     */
    private function backup(): void
    {
        if (! $this->exists()) {
            return;
        }

        $target = $this->path.'.backup-'.now()->format('Ymd-His');

        if (! @copy($this->path, $target)) {
            throw new \RuntimeException('مش قادر آخد نسخة احتياطية من ملف .env قبل الكتابة. العملية اتوقفت.');
        }

        @chmod($target, 0600);
    }

    /**
     * @return list<string>
     */
    private function lines(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $raw = @file_get_contents($this->path);

        if ($raw === false) {
            throw new \RuntimeException('مش قادر أقرا ملف .env.');
        }

        return explode("\n", str_replace("\r\n", "\n", rtrim($raw, "\n")));
    }

    private static function decode(string $raw): string
    {
        $value = trim($raw);

        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, '"') && str_ends_with($value, '"') && strlen($value) >= 2) {
            return str_replace(['\\"', '\\\\'], ['"', '\\'], substr($value, 1, -1));
        }

        if (str_starts_with($value, "'") && str_ends_with($value, "'") && strlen($value) >= 2) {
            return substr($value, 1, -1);
        }

        // An unquoted value stops at an inline comment, the way dotenv reads it.
        $hash = strpos($value, ' #');

        return $hash === false ? $value : rtrim(substr($value, 0, $hash));
    }

    private static function encode(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9_.\/:@+=-]+$/', $value) === 1) {
            return $value;
        }

        // Single quotes are literal for the dotenv parser, which is the safest
        // place for a password full of # or spaces.
        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }
}
