<?php

namespace App\Suppliers;

use App\Models\Supplier;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * Reads a JSON feed and pulls the array of items out of it using the supplier's
 * `items_root`. Retries twice with a short backoff and never waits longer than
 * the configured timeout.
 */
class GenericJsonSupplierAdapter implements SupplierAdapter
{
    public function fetch(Supplier $supplier, int $limit = 0): array
    {
        $response = $this->client($supplier)->get($supplier->base_url);

        $response->throw();

        $body = $response->json();

        if (! is_array($body)) {
            return [];
        }

        $items = $supplier->items_root ? Arr::get($body, $supplier->items_root, []) : $body;

        if (! is_array($items)) {
            return [];
        }

        // Some feeds hand back an object keyed by id instead of a list.
        $items = array_values($items);

        return $limit > 0 ? array_slice($items, 0, $limit) : $items;
    }

    private function client(Supplier $supplier): PendingRequest
    {
        $request = Http::timeout(15)->retry(2, 200, throw: false)->acceptJson();

        if (filled($supplier->api_key)) {
            $request = $request->withHeaders(['X-Api-Key' => $supplier->api_key]);
        }

        return $request;
    }
}
