<?php

namespace App\Suppliers;

use App\Models\Supplier;

/**
 * One method: give me the supplier's items. Everything about how a particular
 * feed is shaped lives in the mapping rows, not in the adapter.
 */
interface SupplierAdapter
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function fetch(Supplier $supplier, int $limit = 0): array;
}
