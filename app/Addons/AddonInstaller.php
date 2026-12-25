<?php

namespace App\Addons;

use App\Addons\Exceptions\AddonAlreadyInstalledException;
use App\Addons\Exceptions\AddonException;
use App\Addons\Exceptions\AddonNotFoundException;
use App\Addons\Exceptions\InvalidManifestException;
use App\Addons\Exceptions\UnsafeArchiveException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Puts an addon on disk and turns it on or off.
 *
 * The order of work is the security: the archive is read entry by entry, every
 * path and every file type is checked, it is unpacked into a folder of our own
 * naming, the manifest is read from the unpacked copy, and only then does the
 * folder get its real name. Nothing from the archive is included or executed at
 * any point - the provider file is only read as text to confirm the class name.
 */
class AddonInstaller
{
    /** Extensions that run on this server, or that exist to be executed by something else. */
    private const BLOCKED_EXTENSIONS = [
        'phar', 'sh', 'bash', 'zsh', 'exe', 'dll', 'so', 'dylib', 'bat', 'cmd', 'com',
        'cgi', 'pl', 'py', 'rb', 'jar', 'class', 'bin', 'elf', 'msi', 'scr', 'vbs', 'ps1',
    ];

    /** Every spelling of a PHP file. Only allowed under src/. */
    private const PHP_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps'];

    public function __construct(private readonly AddonManager $manager) {}

    /**
     * Unpack and register one addon from a zip file.
     *
     * @param  string  $zipPath  absolute path to the uploaded archive
     * @param  bool  $replace  overwrite an addon with the same slug
     */
    public function install(string $zipPath, bool $replace = false): Addon
    {
        $this->assertArchive($zipPath);

        $staging = $this->makeStaging();

        try {
            $zip = new ZipArchive;

            if ($zip->open($zipPath) !== true) {
                throw new UnsafeArchiveException('The file is not a readable zip archive.');
            }

            try {
                $entries = $this->inspect($zip);
                $this->extract($zip, $entries, $staging);
            } finally {
                $zip->close();
            }

            $root = $this->locateRoot($staging);
            $manifest = Manifest::fromFile($root.'/addon.json', $this->storeVersion());
            $manifest->verifyFiles($root);

            $target = $this->addonsPath().'/'.$manifest->slug;

            if (file_exists($target)) {
                if (! $replace) {
                    throw new AddonAlreadyInstalledException(
                        "An addon with the slug [{$manifest->slug}] is already installed. Remove it first, or install with replace."
                    );
                }

                // The old copy may be running: its listeners and its autoloader
                // leave the process before its files move, and the row is
                // switched off before anything on disk changes.
                $this->manager->unload($manifest->slug);

                Addon::query()->where('slug', $manifest->slug)->update([
                    'enabled' => false,
                    'disabled_at' => now(),
                ]);

                $this->moveToTrash($manifest->slug, $target);
            }

            if (! @rename($root, $target)) {
                throw new AddonException("The addon [{$manifest->slug}] could not be moved into place.");
            }

            return $this->record($manifest);
        } finally {
            $this->deleteTree($staging);
        }
    }

    public function enable(string $slug): Addon
    {
        $addon = $this->find($slug);

        // Re-read the manifest from disk before switching on: the files may have
        // been edited or half-removed since the addon was installed.
        $manifest = Manifest::fromFile($addon->folder().'/addon.json', $this->storeVersion());
        $manifest->verifyFiles($addon->folder());

        $addon->fill([
            'name' => $manifest->name,
            'version' => $manifest->version,
            'author' => $manifest->author,
            'description' => $manifest->descriptionFor('en'),
            'manifest' => $manifest->toArray(),
            'enabled' => true,
            'failures' => 0,
            'last_error' => null,
            'enabled_at' => now(),
            'disabled_at' => null,
        ])->save();

        if ($this->manager->isBooted()) {
            $this->manager->refresh();
        }

        return $addon->fresh();
    }

    public function disable(string $slug): Addon
    {
        $addon = $this->find($slug);

        $addon->fill([
            'enabled' => false,
            'disabled_at' => now(),
        ])->save();

        // Drop the listeners and the autoloader for the rest of this request,
        // so the switch takes effect without waiting for a new one.
        $this->manager->unload($slug);

        return $addon->fresh();
    }

    /**
     * Delete the files and the row. An addon that is still on is switched off
     * first, because its code may be in memory right now.
     */
    public function remove(string $slug): bool
    {
        $addon = $this->find($slug);

        $this->manager->unload($slug);
        $this->deleteTree($addon->folder());
        $addon->delete();

        return true;
    }

    /**
     * Register every addon folder on disk that the table does not hold yet.
     *
     * A folder dropped into addons/ by a deploy is invisible until something
     * reads it, and a store that lists nothing is a store whose owner cannot
     * turn anything on. This reads the folder, not the database, and it never
     * changes the switch of an addon that is already known.
     *
     * @return array{registered: array<int, string>, updated: array<int, string>, skipped: array<string, string>}
     */
    public function discover(): array
    {
        $report = ['registered' => [], 'updated' => [], 'skipped' => []];

        $base = $this->addonsPath();

        if (! is_dir($base)) {
            return $report;
        }

        foreach ((array) scandir($base) as $folder) {
            if ($folder === '.' || $folder === '..' || str_starts_with($folder, '.')) {
                continue;
            }

            $root = $base.'/'.$folder;

            if (! is_dir($root) || ! is_file($root.'/addon.json')) {
                continue;
            }

            try {
                $manifest = Manifest::fromFile($root.'/addon.json', $this->storeVersion());

                if ($manifest->slug !== $folder) {
                    throw new InvalidManifestException(
                        "The folder is [{$folder}] but the manifest says [{$manifest->slug}]; the folder has to carry the slug."
                    );
                }

                $manifest->verifyFiles($root);
            } catch (Throwable $e) {
                $report['skipped'][$folder] = $e->getMessage();

                continue;
            }

            $addon = Addon::query()->where('slug', $manifest->slug)->first();

            if ($addon instanceof Addon) {
                // What the folder says is the truth for everything except the
                // switch, the failure count and when it was installed.
                $addon->fill([
                    'name' => $manifest->name,
                    'version' => $manifest->version,
                    'author' => $manifest->author,
                    'description' => $manifest->descriptionFor('en'),
                    'manifest' => $manifest->toArray(),
                ])->save();

                $report['updated'][] = $manifest->slug;

                continue;
            }

            Addon::query()->create([
                'slug' => $manifest->slug,
                'name' => $manifest->name,
                'version' => $manifest->version,
                'author' => $manifest->author,
                'description' => $manifest->descriptionFor('en'),
                'manifest' => $manifest->toArray(),
                'enabled' => false,
                'failures' => 0,
                'installed_at' => now(),
            ]);

            $report['registered'][] = $manifest->slug;
        }

        return $report;
    }

    /**
     * @return Collection<int, Addon>
     */
    public function list(): Collection
    {
        return Addon::query()->orderBy('slug')->get();
    }

    public function find(string $slug): Addon
    {
        if (preg_match(Manifest::SLUG_PATTERN, $slug) !== 1) {
            throw new AddonNotFoundException("There is no addon called [{$slug}].");
        }

        $addon = Addon::query()->where('slug', $slug)->first();

        if (! $addon instanceof Addon) {
            throw new AddonNotFoundException("There is no addon called [{$slug}].");
        }

        return $addon;
    }

    public function addonsPath(): string
    {
        return $this->manager->addonsPath();
    }

    private function storeVersion(): string
    {
        return (string) config('addons.store_version', '1.0.0');
    }

    private function assertArchive(string $zipPath): void
    {
        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw new UnsafeArchiveException('The uploaded file could not be read.');
        }

        $size = (int) filesize($zipPath);
        $limit = (int) config('addons.limits.archive_bytes', 20 * 1024 * 1024);

        if ($size <= 0) {
            throw new UnsafeArchiveException('The uploaded file is empty.');
        }

        if ($size > $limit) {
            throw new UnsafeArchiveException(
                'The archive is '.(round($size / 1048576, 1)).' MB; the limit is '.round($limit / 1048576, 1).' MB.'
            );
        }
    }

    /**
     * Read every entry without unpacking anything.
     *
     * @return array<int, array{name: string, path: string, size: int}>
     */
    private function inspect(ZipArchive $zip): array
    {
        $maxFiles = (int) config('addons.limits.files', 2000);

        if ($zip->numFiles > $maxFiles) {
            throw new UnsafeArchiveException("The archive has {$zip->numFiles} entries; the limit is {$maxFiles}.");
        }

        $entries = [];
        $total = 0;
        $limit = (int) config('addons.limits.extracted_bytes', 60 * 1024 * 1024);

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if (! is_string($name)) {
                continue;
            }

            $path = $this->safePath($name);

            if (str_ends_with($path, '/')) {
                continue;
            }

            $this->rejectLink($zip, $index, $path);
            $this->checkExtension($path);

            $stat = $zip->statIndex($index);
            $size = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
            $total += $size;

            if ($total > $limit) {
                throw new UnsafeArchiveException(
                    'The archive unpacks to more than '.round($limit / 1048576, 1).' MB.'
                );
            }

            $entries[] = ['name' => $name, 'path' => $path, 'size' => $size];
        }

        if ($entries === []) {
            throw new UnsafeArchiveException('The archive has no files in it.');
        }

        return $entries;
    }

    /**
     * The one place a path from the archive is allowed to become a path on disk.
     */
    private function safePath(string $name): string
    {
        $path = str_replace('\\', '/', $name);

        if (str_contains($path, "\0")) {
            throw new UnsafeArchiveException('An entry in the archive has a null byte in its name.');
        }

        if (str_starts_with($path, '/') || preg_match('#^[A-Za-z]:#', $path) === 1) {
            throw new UnsafeArchiveException("The archive contains an absolute path [{$name}].");
        }

        $trimmed = rtrim($path, '/');

        foreach (explode('/', $trimmed) as $segment) {
            if ($segment === '..') {
                throw new UnsafeArchiveException("The archive contains a path that climbs out of its folder [{$name}].");
            }

            if ($segment === '' || $segment === '.') {
                throw new UnsafeArchiveException("The archive contains a malformed path [{$name}].");
            }
        }

        return $path;
    }

    private function rejectLink(ZipArchive $zip, int $index, string $path): void
    {
        $system = 0;
        $attributes = 0;

        if (! $zip->getExternalAttributesIndex($index, $system, $attributes)) {
            return;
        }

        if ($system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
            throw new UnsafeArchiveException("The archive contains a symbolic link [{$path}].");
        }
    }

    private function checkExtension(string $path): void
    {
        $base = strtolower(basename($path));
        $extension = strtolower(pathinfo($base, PATHINFO_EXTENSION));

        if ($base === '.htaccess' || $base === '.user.ini') {
            throw new UnsafeArchiveException("The archive contains [{$path}], which this server would execute.");
        }

        if (in_array($extension, self::BLOCKED_EXTENSIONS, true)) {
            throw new UnsafeArchiveException("The archive contains an executable file [{$path}].");
        }

        // A zip wrapped in one folder is common; the folder is stripped after
        // the check, so src/ is allowed at the top or under a single root.
        if (in_array($extension, self::PHP_EXTENSIONS, true) && preg_match('#^([^/]+/)?src/#', $path) !== 1) {
            throw new UnsafeArchiveException(
                "PHP file [{$path}] is outside src/. Addon code belongs in src/."
            );
        }
    }

    /**
     * @param  array<int, array{name: string, path: string, size: int}>  $entries
     */
    private function extract(ZipArchive $zip, array $entries, string $staging): void
    {
        $limit = (int) config('addons.limits.extracted_bytes', 60 * 1024 * 1024);
        $written = 0;

        foreach ($entries as $entry) {
            $target = $staging.'/'.$entry['path'];
            $directory = dirname($target);

            if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
                throw new AddonException("The addon could not be unpacked: [{$entry['path']}] has no writable folder.");
            }

            $source = $zip->getStream($entry['name']);

            if (! is_resource($source)) {
                throw new UnsafeArchiveException("The archive entry [{$entry['name']}] could not be read.");
            }

            $out = @fopen($target, 'wb');

            if ($out === false) {
                fclose($source);

                throw new AddonException("The addon could not be unpacked at [{$entry['path']}].");
            }

            try {
                while (! feof($source)) {
                    $chunk = fread($source, 65536);

                    if ($chunk === false) {
                        throw new UnsafeArchiveException("The archive entry [{$entry['name']}] could not be read.");
                    }

                    $written += strlen($chunk);

                    if ($written > $limit) {
                        throw new UnsafeArchiveException('The archive unpacks to more than '.round($limit / 1048576, 1).' MB.');
                    }

                    fwrite($out, $chunk);
                }
            } finally {
                fclose($out);
                fclose($source);
            }
        }
    }

    /**
     * A zip built by a file manager usually wraps everything in one folder.
     * Accept that shape as well as a flat one.
     */
    private function locateRoot(string $staging): string
    {
        if (is_file($staging.'/addon.json')) {
            return $staging;
        }

        $children = array_values(array_filter(
            (array) scandir($staging),
            static fn (string $item): bool => $item !== '.' && $item !== '..',
        ));

        if (count($children) === 1 && is_dir($staging.'/'.$children[0]) && is_file($staging.'/'.$children[0].'/addon.json')) {
            return $staging.'/'.$children[0];
        }

        throw new InvalidManifestException('The archive has no addon.json at its root.');
    }

    private function record(Manifest $manifest): Addon
    {
        return Addon::query()->updateOrCreate(
            ['slug' => $manifest->slug],
            [
                'name' => $manifest->name,
                'version' => $manifest->version,
                'author' => $manifest->author,
                'description' => $manifest->descriptionFor('en'),
                'manifest' => $manifest->toArray(),
                'enabled' => false,
                'failures' => 0,
                'last_error' => null,
                'installed_at' => now(),
            ],
        );
    }

    private function makeStaging(): string
    {
        $base = $this->addonsPath().'/.tmp';

        if (! is_dir($base) && ! @mkdir($base, 0755, true) && ! is_dir($base)) {
            throw new AddonException('The addons folder is not writable.');
        }

        // Keep the working folder out of version control and out of the addon
        // list: a dot folder is neither a slug nor a deliverable.
        if (! is_file($base.'/.gitignore')) {
            @file_put_contents($base.'/.gitignore', "*\n");
        }

        $staging = $base.'/'.Str::random(24);

        if (! @mkdir($staging, 0755, true)) {
            throw new AddonException('A working folder for the upload could not be created.');
        }

        return $staging;
    }

    private function moveToTrash(string $slug, string $target): void
    {
        $trash = $this->addonsPath().'/.trash';

        if (! is_dir($trash) && ! @mkdir($trash, 0755, true) && ! is_dir($trash)) {
            throw new AddonException('The old copy of the addon could not be set aside.');
        }

        if (! is_file($trash.'/.gitignore')) {
            @file_put_contents($trash.'/.gitignore', "*\n");
        }

        // Two replaces in the same second would land on one name and the
        // second rename would fail; the suffix keeps them apart.
        $aside = $trash.'/'.$slug.'-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));

        if (! @rename($target, $aside)) {
            throw new AddonException("The installed copy of [{$slug}] could not be replaced.");
        }

        $this->pruneTrash($trash);
    }

    /**
     * Keep the last few replaced copies and drop the rest. A folder nothing
     * cleans is a folder that fills a small disk.
     */
    private function pruneTrash(string $trash): void
    {
        $keep = max(0, (int) config('addons.keep_trashed', 5));

        $folders = array_values(array_filter(
            (array) scandir($trash),
            static fn (string $item): bool => $item !== '.' && $item !== '..' && is_dir($trash.'/'.$item),
        ));

        if (count($folders) <= $keep) {
            return;
        }

        sort($folders);

        foreach (array_slice($folders, 0, count($folders) - $keep) as $old) {
            $this->deleteTree($trash.'/'.$old);
        }
    }

    private function deleteTree(string $path): void
    {
        if (! is_dir($path)) {
            if (is_file($path)) {
                @unlink($path);
            }

            return;
        }

        $items = @scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $this->deleteTree($path.'/'.$item);
        }

        @rmdir($path);
    }
}
