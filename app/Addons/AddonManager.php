<?php

namespace App\Addons;

use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Loads the enabled addons and hands out the hook registry.
 *
 * Loading is lazy: nothing is read from the addons table, and no addon file is
 * touched, until something asks for a hook. A store with no addons, or one
 * where nobody calls a hook, pays nothing.
 *
 * A disabled addon is never loaded - no autoloader is registered for it and its
 * provider is never constructed - so its code is not even reachable by class
 * name. That is the whole point of the switch: an addon that is off cannot be
 * an attack surface, a slowdown or a fatal error.
 */
class AddonManager
{
    private ?HookRegistry $registry = null;

    private bool $booted = false;

    /** @var array<string, AddonProvider> */
    private array $loaded = [];

    /** @var array<string, Closure(string): void> */
    private array $autoloaders = [];

    public function addonsPath(): string
    {
        return rtrim((string) config('addons.path', base_path('addons')), '/');
    }

    /**
     * The registry, with the enabled addons already registered on it.
     */
    public function hooks(): HookRegistry
    {
        $this->boot();

        return $this->registry();
    }

    /**
     * The registry as it stands, without loading anything.
     */
    public function registry(): HookRegistry
    {
        return $this->registry ??= new HookRegistry(fn (?string $slug, string $hook, Throwable $e) => $this->handleFailure($slug, $hook, $e));
    }

    /**
     * Load every enabled addon once per process.
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        foreach ($this->enabledAddons() as $addon) {
            $this->load($addon);
        }
    }

    public function isBooted(): bool
    {
        return $this->booted;
    }

    /**
     * Run a hook and return what the listeners left behind.
     *
     * @param  array<string, mixed>  $context
     */
    public function apply(string $hook, mixed $value, array $context = []): mixed
    {
        return $this->hooks()->apply($hook, $value, $context);
    }

    /**
     * Run a hook that collects markup and join it into one string. An addon
     * that wants to print something appends a string to the list it is given.
     *
     * @param  array<string, mixed>  $context
     */
    public function render(string $hook, array $context = []): string
    {
        $parts = $this->apply($hook, [], $context);

        if (! is_array($parts)) {
            return '';
        }

        return implode("\n", array_filter($parts, static fn ($part): bool => is_string($part) && $part !== ''));
    }

    /**
     * @return array<int, string> slugs whose code is in memory right now
     */
    public function loaded(): array
    {
        return array_keys($this->loaded);
    }

    public function isLoaded(string $slug): bool
    {
        return isset($this->loaded[$slug]);
    }

    /**
     * Load one addon: register its autoloader, build its provider, let it
     * register its listeners.
     *
     * @return bool true when the addon is up
     */
    public function load(Addon $addon): bool
    {
        $slug = $addon->slug;

        if (isset($this->loaded[$slug])) {
            return true;
        }

        try {
            $manifest = $this->manifestFor($addon);
        } catch (Throwable $e) {
            $this->handleFailure($slug, 'load', $e);

            return false;
        }

        $this->registerAutoload($manifest);

        $class = $manifest->providerClass();

        try {
            if (! class_exists($class)) {
                throw new \RuntimeException("The addon's provider [{$class}] could not be loaded from addons/{$slug}.");
            }

            $provider = app($class);

            if (! $provider instanceof AddonProvider) {
                throw new \RuntimeException("[{$class}] must extend ".AddonProvider::class.'.');
            }

            $this->registry()->withOwner($slug, fn () => $provider->register($this->registry()));
        } catch (Throwable $e) {
            $this->unload($slug);
            $this->handleFailure($slug, 'register', $e);

            return false;
        }

        $this->loaded[$slug] = $provider;

        return true;
    }

    /**
     * Take an addon out of the running process: its listeners go, and its
     * autoloader is removed so a later request does not load its classes.
     */
    public function unload(string $slug): void
    {
        $this->registry()->forget($slug);
        unset($this->loaded[$slug]);

        $autoloader = $this->autoloaders[$slug] ?? null;

        if ($autoloader instanceof Closure) {
            spl_autoload_unregister($autoloader);
            unset($this->autoloaders[$slug]);
        }
    }

    /**
     * Throw away everything that is loaded and read the table again. Called
     * after the panel changes a switch, so the next hook call in the same
     * process sees the new state.
     */
    public function refresh(): void
    {
        foreach (array_keys($this->loaded) as $slug) {
            $this->unload($slug);
        }

        foreach (array_keys($this->autoloaders) as $slug) {
            $this->unload($slug);
        }

        $this->registry()->forgetAll();
        $this->loaded = [];
        $this->booted = false;
        $this->boot();
    }

    /**
     * Count a failure against the addon that caused it.
     *
     * The exception never reaches the caller: a broken addon must not be able
     * to break a page, a checkout or a webhook. After the configured number of
     * failures the addon is switched off, and its listeners are removed from
     * this process so the rest of the request does not keep hitting them.
     */
    public function handleFailure(?string $slug, string $hook, Throwable $e): void
    {
        if ($slug === null) {
            // Core listeners are not an addon; there is nothing to switch off.
            report($e);

            return;
        }

        Log::warning('Addon failed and was skipped.', [
            'addon' => $slug,
            'hook' => $hook,
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);

        try {
            $addon = Addon::query()->where('slug', $slug)->first();
        } catch (Throwable) {
            return;
        }

        if (! $addon instanceof Addon) {
            return;
        }

        try {
            $disabled = $addon->recordFailure($e::class.': '.$e->getMessage());
        } catch (Throwable) {
            return;
        }

        if ($disabled) {
            $this->unload($slug);

            Log::error('Addon disabled itself after repeated failures.', [
                'addon' => $slug,
                'failures' => $addon->failures,
            ]);
        }
    }

    /**
     * @return array<int, Addon>
     */
    private function enabledAddons(): array
    {
        try {
            return Addon::query()->enabled()->orderBy('id')->get()->all();
        } catch (Throwable) {
            // Before the first migration there is no addons table, and the
            // store still has to boot.
            return [];
        }
    }

    private function manifestFor(Addon $addon): Manifest
    {
        $file = $addon->folder().'/addon.json';

        // The file on disk wins: it is what the provider class is read from,
        // so a manifest edited on the server takes effect on the next boot.
        if (is_file($file)) {
            return Manifest::fromFile($file, (string) config('addons.store_version', '1.0.0'));
        }

        $stored = $addon->manifest;

        if (! is_array($stored)) {
            throw new \RuntimeException("The addon [{$addon->slug}] has no addon.json and no stored manifest.");
        }

        return Manifest::fromArray($stored, (string) config('addons.store_version', '1.0.0'));
    }

    private function registerAutoload(Manifest $manifest): void
    {
        $slug = $manifest->slug;

        if (isset($this->autoloaders[$slug])) {
            return;
        }

        $root = $this->addonsPath().'/'.$slug;

        $autoloader = static function (string $class) use ($manifest, $root): void {
            foreach ($manifest->autoload as $prefix => $directory) {
                if (! str_starts_with($class, $prefix)) {
                    continue;
                }

                $relative = substr($class, strlen($prefix));
                $file = rtrim($root, '/').'/'.trim($directory, '/').'/'.str_replace('\\', '/', $relative).'.php';

                if (is_file($file)) {
                    require $file;
                }

                return;
            }
        };

        spl_autoload_register($autoloader);
        $this->autoloaders[$slug] = $autoloader;
    }
}
