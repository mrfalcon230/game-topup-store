<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierMapping;
use App\Suppliers\SupplierAdapterManager;
use App\Suppliers\SupplierSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Registering an upstream feed and describing its shape. Nothing here is
 * supplier-specific code: the mapping rows are the whole integration.
 */
class SupplierController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Supplier::query()
                ->withCount('mappings')
                ->latest('id')
                ->get(),
            'meta' => ['adapters' => app(SupplierAdapterManager::class)->names()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $supplier = Supplier::query()->create($this->validated($request));

        return response()->json(['data' => $supplier], 201);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $supplier->update($this->validated($request, $supplier));

        return response()->json(['data' => $supplier->refresh()]);
    }

    /**
     * Save the field paths for one supplier.
     */
    public function mappings(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'mappings' => ['required', 'array', 'min:1'],
            'mappings.*.field' => ['required', Rule::in(SupplierMapping::FIELDS)],
            'mappings.*.source_path' => ['required', 'string', 'max:190'],
            'mappings.*.transform' => ['nullable', Rule::in(SupplierMapping::TRANSFORMS)],
            'mappings.*.required' => ['nullable', 'boolean'],
        ]);

        foreach ($validated['mappings'] as $row) {
            $supplier->mappings()->updateOrCreate(
                ['field' => $row['field']],
                [
                    'source_path' => $row['source_path'],
                    'transform' => $row['transform'] ?? 'none',
                    'required' => (bool) ($row['required'] ?? false),
                ],
            );
        }

        return response()->json(['data' => $supplier->mappings()->get()]);
    }

    /**
     * Show what the first few items would look like after the mapping, without
     * writing anything.
     */
    public function preview(Supplier $supplier, SupplierSyncService $sync): JsonResponse
    {
        try {
            $result = $sync->preview($supplier, 5);
        } catch (\Throwable $e) {
            // The provider's exception text carries paths and response bodies.
            // The admin gets a sentence; the detail goes to the log.
            Log::warning('supplier preview failed', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'مقدرناش نجيب الأسعار من المورد. جرّب تاني أو راجع إعداداته.', 'code' => 'preview_failed'], 422);
        }

        return response()->json([
            'data' => $result['items'],
            'errors' => $result['errors'],
            'meta' => ['items_root' => $supplier->items_root, 'markup_percent' => (float) $supplier->markup_percent],
        ]);
    }

    public function syncNow(Supplier $supplier, SupplierSyncService $sync): JsonResponse
    {
        return response()->json(['data' => $sync->sync($supplier)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'adapter' => ['nullable', Rule::in(app(SupplierAdapterManager::class)->names())],
            'active' => ['nullable', 'boolean'],
            'currency' => ['nullable', 'string', 'size:3'],
            'items_root' => ['nullable', 'string', 'max:190'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'sync_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
        ]);

        if (blank($data['api_key'] ?? null) && $supplier !== null) {
            // A blank key means "keep the one already saved".
            unset($data['api_key']);
        }

        return $data;
    }
}
