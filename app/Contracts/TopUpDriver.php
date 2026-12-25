<?php

namespace App\Contracts;

use App\Models\OrderItem;

/**
 * A supplier that can put credit on a player's account by ID.
 *
 * Nothing implements this yet. The interface exists so the fulfilment path has
 * one shape to call: until a driver is bound in the container, a top-up order
 * stops at «قيد المعالجة» and waits for a person.
 */
interface TopUpDriver
{
    /**
     * @return array{ok: bool, reference?: string, error?: string}
     */
    public function topUp(OrderItem $item): array;
}
