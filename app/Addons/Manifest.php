<?php

namespace App\Addons;

use App\Addons\Exceptions\InvalidManifestException;
use Illuminate\Support\Str;

/**
 * The addon.json of one addon, read and checked.
 *
 * Everything that decides whether a folder is an addon lives here: the slug the
 * folder is named after, the version of the store it needs, the hooks it says
 * it uses, and where its classes are. Reading this file never loads code.
 */
final class Manifest
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const VERSION_PATTERN = '/^\d{1,4}(?:\.\d{1,4}){0,3}(?:-[A-Za-z0-9.]{1,20})?$/';

    /** What an addon may declare it needs. Informational: the panel shows it before someone enables the addon. */
    public const PERMISSIONS = ['network', 'filesystem', 'database', 'mail', 'queue', 'cache'];

    /**
     * @param  array<int, string>  $provides
     * @param  array<int, string>  $permissions
     * @param  array<string, string>  $autoload
     */
    public function __construct(
        public readonly string $name,
        public readonly string $slug,
        public readonly string $version,
        public readonly ?string $author,
        /** @var array<string, string> language code => one line */
        public readonly array $description,
        public readonly string $requires,
        public readonly array $provides,
        public readonly array $permissions,
        public readonly array $autoload,
    ) {}

    public static function fromFile(string $file, string $coreVersion): self
    {
        if (! is_file($file)) {
            throw new InvalidManifestException('The archive has no addon.json at its root.');
        }

        $raw = @file_get_contents($file);

        if ($raw === false) {
            throw new InvalidManifestException('addon.json could not be read.');
        }

        $data = json_decode($raw, true);

        if (! is_array($data)) {
            throw new InvalidManifestException('addon.json is not a JSON object: '.json_last_error_msg().'.');
        }

        return self::fromArray($data, $coreVersion);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $coreVersion): self
    {
        $name = self::text($data, 'name', 120, true);
        $slug = self::text($data, 'slug', 60, true);
        $version = self::text($data, 'version', 32, true);
        $requires = self::text($data, 'requires', 32, true);
        $author = self::text($data, 'author', 120, false);
        $description = self::localized($data, 'description', 500);

        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            throw new InvalidManifestException(
                "The slug [{$slug}] is not allowed. Use lower-case letters, digits and single dashes, for example example-badge."
            );
        }

        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw new InvalidManifestException("The version [{$version}] is not a version number such as 1.0.0.");
        }

        if (preg_match(self::VERSION_PATTERN, $requires) !== 1) {
            throw new InvalidManifestException("requires [{$requires}] is not a version number such as 1.0.0.");
        }

        if (version_compare($coreVersion, $requires, '<')) {
            throw new InvalidManifestException(
                "This addon needs store version {$requires} or newer; this store is {$coreVersion}."
            );
        }

        $provides = self::strings($data, 'provides', 'hook');

        foreach ($provides as $hook) {
            if (! Hooks::exists($hook)) {
                throw new InvalidManifestException(
                    "provides names [{$hook}], which is not a hook this store fires. Known hooks: ".implode(', ', Hooks::all()).'.'
                );
            }
        }

        $permissions = self::strings($data, 'permissions', 'permission');

        foreach ($permissions as $permission) {
            if (! in_array($permission, self::PERMISSIONS, true)) {
                throw new InvalidManifestException(
                    "permissions names [{$permission}], which is not one of: ".implode(', ', self::PERMISSIONS).'.'
                );
            }
        }

        $namespace = 'Addons\\'.Str::studly($slug).'\\';
        $autoload = self::autoload($data, $namespace);

        return new self(
            name: $name,
            slug: $slug,
            version: $version,
            author: $author,
            description: $description,
            requires: $requires,
            provides: $provides,
            permissions: $permissions,
            autoload: $autoload,
        );
    }

    /**
     * The line the panel shows, in the reader's language. A manifest written in
     * one language is English, and English is the fallback for the rest.
     */
    public function descriptionFor(?string $locale = null): ?string
    {
        if ($this->description === []) {
            return null;
        }

        $locale = strtolower($locale ?? (string) app()->getLocale());
        $short = substr($locale, 0, 2);

        return $this->description[$locale]
            ?? $this->description[$short]
            ?? $this->description['en']
            ?? (array_values($this->description)[0] ?? null);
    }

    public function namespace(): string
    {
        return 'Addons\\'.Str::studly($this->slug);
    }

    public function providerClass(): string
    {
        return $this->namespace().'\\Provider';
    }

    /**
     * Where the provider file has to sit, worked out from the autoload map so a
     * custom layout still points at the same class.
     */
    public function providerFile(string $root): string
    {
        $directory = $this->autoload[$this->namespace().'\\'] ?? 'src';

        return rtrim($root, '/').'/'.trim($directory, '/').'/Provider.php';
    }

    /**
     * Check the files the manifest promises are actually there.
     *
     * This reads the provider file as text to confirm the class it declares; it
     * never includes it, so an addon cannot run code by being inspected.
     */
    public function verifyFiles(string $root): void
    {
        foreach ($this->autoload as $prefix => $directory) {
            $path = rtrim($root, '/').'/'.trim($directory, '/');

            if (! is_dir($path)) {
                throw new InvalidManifestException("The autoload path [{$directory}] for [{$prefix}] is not a folder in the archive.");
            }
        }

        $file = $this->providerFile($root);

        if (! is_file($file)) {
            throw new InvalidManifestException(
                'The addon has no provider at ['.ltrim(Str::after($file, rtrim($root, '/')), '/').']. Expected the class '.$this->providerClass().' in that file.'
            );
        }

        $source = (string) @file_get_contents($file);

        if (preg_match('/\bclass\s+Provider\b/', $source) !== 1) {
            throw new InvalidManifestException('The provider file does not declare a class named Provider.');
        }

        if (preg_match('/\bnamespace\s+'.preg_quote($this->namespace(), '/').'\s*;/', $source) !== 1) {
            throw new InvalidManifestException('The provider file is not in the namespace '.$this->namespace().'.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'slug' => $this->slug,
            'version' => $this->version,
            'author' => $this->author,
            'description' => $this->description,
            'requires' => $this->requires,
            'provides' => $this->provides,
            'permissions' => $this->permissions,
            'autoload' => $this->autoload,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $key, int $max, bool $required): ?string
    {
        $value = $data[$key] ?? null;

        if ($value === null || $value === '') {
            if ($required) {
                throw new InvalidManifestException("addon.json is missing the required field [{$key}].");
            }

            return null;
        }

        if (! is_string($value)) {
            throw new InvalidManifestException("The field [{$key}] must be text.");
        }

        $value = trim($value);

        if ($required && $value === '') {
            throw new InvalidManifestException("addon.json is missing the required field [{$key}].");
        }

        if (mb_strlen($value) > $max) {
            throw new InvalidManifestException("The field [{$key}] is longer than {$max} characters.");
        }

        return $value;
    }

    /**
     * A field that may be one line or a map of language code to line.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private static function localized(array $data, string $key, int $max): array
    {
        $value = $data[$key] ?? null;

        if ($value === null || $value === '') {
            return [];
        }

        // Manifests written before the map existed carry one English line.
        if (is_string($value)) {
            $value = ['en' => $value];
        }

        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidManifestException(
                "The field [{$key}] must be text, or a map of language code to text such as {\"en\": \"...\", \"ar\": \"...\"}."
            );
        }

        $out = [];

        foreach ($value as $locale => $text) {
            if (! is_string($locale) || preg_match('/^[a-z]{2}(-[A-Za-z]{2})?$/', $locale) !== 1) {
                throw new InvalidManifestException("The field [{$key}] has [{$locale}], which is not a language code such as en or ar.");
            }

            if (! is_string($text) || trim($text) === '') {
                throw new InvalidManifestException("The [{$locale}] line in [{$key}] is empty.");
            }

            $text = trim($text);

            if (mb_strlen($text) > $max) {
                throw new InvalidManifestException("The [{$locale}] line in [{$key}] is longer than {$max} characters.");
            }

            $out[$locale] = $text;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private static function strings(array $data, string $key, string $label): array
    {
        $value = $data[$key] ?? [];

        if ($value === null) {
            return [];
        }

        if (! is_array($value) || array_is_list($value) === false) {
            throw new InvalidManifestException("The field [{$key}] must be a list of {$label} names.");
        }

        $out = [];

        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                throw new InvalidManifestException("Every entry in [{$key}] must be a non-empty {$label} name.");
            }

            $out[] = trim($item);
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private static function autoload(array $data, string $defaultNamespace): array
    {
        $value = $data['autoload'] ?? null;

        if ($value === null) {
            return [$defaultNamespace => 'src'];
        }

        if (! is_array($value) || $value === []) {
            throw new InvalidManifestException('The field [autoload] must map a namespace prefix to a folder, for example {"'.$defaultNamespace.'": "src"}.');
        }

        $map = [];

        foreach ($value as $prefix => $directory) {
            if (! is_string($prefix) || ! str_ends_with($prefix, '\\')) {
                throw new InvalidManifestException("The autoload prefix [{$prefix}] must be a namespace ending in a backslash.");
            }

            if (! is_string($directory)) {
                throw new InvalidManifestException("The autoload folder for [{$prefix}] must be text.");
            }

            $directory = trim(str_replace('\\', '/', $directory), '/');

            if ($directory === '' || str_starts_with($directory, '/') || preg_match('#(^|/)\.\.(/|$)#', $directory) === 1) {
                throw new InvalidManifestException("The autoload folder [{$directory}] must be a path inside the addon, such as src.");
            }

            $map[$prefix] = $directory;
        }

        if (! isset($map[$defaultNamespace])) {
            throw new InvalidManifestException('The autoload map must include the addon namespace '.$defaultNamespace.'\\ so the store can find its provider.');
        }

        return $map;
    }
}
