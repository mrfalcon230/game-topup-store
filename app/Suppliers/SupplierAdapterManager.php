<?php

namespace App\Suppliers;

use InvalidArgumentException;

class SupplierAdapterManager
{
    /** @var array<string, class-string<SupplierAdapter>> */
    private const ADAPTERS = [
        'generic-json' => GenericJsonSupplierAdapter::class,
    ];

    public function driver(string $name): SupplierAdapter
    {
        $class = self::ADAPTERS[$name] ?? null;

        if ($class === null) {
            throw new InvalidArgumentException("Unknown supplier adapter [{$name}].");
        }

        return app($class);
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys(self::ADAPTERS);
    }
}
