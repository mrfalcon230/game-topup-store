<?php

namespace App\Addons;

use Closure;
use InvalidArgumentException;
use Throwable;

/**
 * Holds the listeners for every hook and runs them in a fixed order.
 *
 * Order is (priority, registration order): a listener at priority 5 always sees
 * what a listener at priority 10 produced, and two listeners on the same
 * priority run in the order their addons were loaded. That makes a page render
 * the same way on every request instead of depending on how a hash table
 * happens to iterate.
 *
 * A hook fires once per call. A listener that triggers the same hook again -
 * directly, or through a model event that loops back - gets the value it
 * passed in, unchanged, so the store cannot recurse itself to death.
 */
final class HookRegistry
{
    /**
     * @var array<string, array<int, array{priority: int, sequence: int, owner: ?string, id: string, callback: callable}>>
     */
    private array $listeners = [];

    /** @var array<string, true> hooks that are running right now */
    private array $running = [];

    private int $sequence = 0;

    /** The addon whose provider is registering right now, so a listener is attributed without the addon passing its own name. */
    private ?string $currentOwner = null;

    /**
     * @param  (Closure(?string, string, Throwable): void)|null  $onFailure  called with the owner slug, the hook and the exception
     */
    public function __construct(private readonly ?Closure $onFailure = null) {}

    /**
     * Register one listener.
     *
     * `$owner` is the addon slug, and is what failure counting and unloading
     * work on. Core code passes null and is never unloaded.
     */
    public function on(string $hook, callable $callback, int $priority = Hooks::DEFAULT_PRIORITY, ?string $owner = null): void
    {
        if (! Hooks::exists($hook)) {
            throw new InvalidArgumentException("Unknown hook [{$hook}].");
        }

        $owner ??= $this->currentOwner;
        $id = self::identify($callback);

        // The same callback on the same hook from the same owner is one
        // listener. Registering it twice is a bug in the addon, not two runs.
        foreach ($this->listeners[$hook] ?? [] as $listener) {
            if ($listener['id'] === $id && $listener['owner'] === $owner) {
                return;
            }
        }

        $this->listeners[$hook][] = [
            'priority' => $priority,
            'sequence' => $this->sequence++,
            'owner' => $owner,
            'id' => $id,
            'callback' => $callback,
        ];
    }

    /**
     * Run every listener for a hook and hand back the value they left behind.
     *
     * A listener that returns null is treated as "no opinion": the value keeps
     * the shape the previous listener gave it.
     *
     * @param  array<string, mixed>  $context
     */
    public function apply(string $hook, mixed $value, array $context = []): mixed
    {
        if (! Hooks::exists($hook)) {
            throw new InvalidArgumentException("Unknown hook [{$hook}].");
        }

        if (($this->listeners[$hook] ?? []) === []) {
            return $value;
        }

        // Already inside this hook: hand the value back untouched rather than
        // running the same listeners a second time for the same event.
        if (isset($this->running[$hook])) {
            return $value;
        }

        $this->running[$hook] = true;

        try {
            foreach ($this->ordered($hook) as $listener) {
                try {
                    $next = ($listener['callback'])($value, $context);
                } catch (Throwable $e) {
                    if ($this->onFailure !== null) {
                        ($this->onFailure)($listener['owner'], $hook, $e);
                    }

                    continue;
                }

                if ($next !== null) {
                    $value = $next;
                }
            }
        } finally {
            unset($this->running[$hook]);
        }

        return $value;
    }

    /**
     * Run a provider's registration with its slug attached to everything it
     * registers.
     */
    public function withOwner(string $owner, callable $callback): void
    {
        $previous = $this->currentOwner;
        $this->currentOwner = $owner;

        try {
            $callback();
        } finally {
            $this->currentOwner = $previous;
        }
    }

    public function hasListeners(string $hook): bool
    {
        return ($this->listeners[$hook] ?? []) !== [];
    }

    /**
     * Drop every listener an addon registered, in every hook.
     */
    public function forget(?string $owner): void
    {
        if ($owner === null) {
            return;
        }

        foreach (array_keys($this->listeners) as $hook) {
            $this->listeners[$hook] = array_values(array_filter(
                $this->listeners[$hook],
                static fn (array $listener): bool => $listener['owner'] !== $owner,
            ));

            if ($this->listeners[$hook] === []) {
                unset($this->listeners[$hook]);
            }
        }
    }

    public function forgetAll(): void
    {
        $this->listeners = [];
        $this->running = [];
    }

    /**
     * What is registered, in the order it will run. Used by the panel and by
     * the tests; not part of what an addon may rely on.
     *
     * @return array<int, array{owner: ?string, priority: int, id: string}>
     */
    public function listeners(string $hook): array
    {
        return array_map(
            static fn (array $listener): array => [
                'owner' => $listener['owner'],
                'priority' => $listener['priority'],
                'id' => $listener['id'],
            ],
            $this->ordered($hook),
        );
    }

    /**
     * @return array<int, string> the hooks that have at least one listener
     */
    public function hooked(): array
    {
        return array_keys($this->listeners);
    }

    /**
     * @return array<int, array{priority: int, sequence: int, owner: ?string, id: string, callback: callable}>
     */
    private function ordered(string $hook): array
    {
        $listeners = $this->listeners[$hook] ?? [];

        usort($listeners, static function (array $a, array $b): int {
            return [$a['priority'], $a['sequence']] <=> [$b['priority'], $b['sequence']];
        });

        return $listeners;
    }

    /**
     * A stable name for a callable, so the same listener is not registered
     * twice.
     */
    private static function identify(callable $callback): string
    {
        if ($callback instanceof Closure) {
            return 'closure:'.spl_object_id($callback);
        }

        if (is_string($callback)) {
            return 'fn:'.$callback;
        }

        if (is_array($callback)) {
            [$target, $method] = $callback;

            return 'method:'.(is_object($target) ? $target::class.'#'.spl_object_id($target) : $target).'::'.$method;
        }

        return 'invokable:'.$callback::class.'#'.spl_object_id($callback);
    }
}
