<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductCodeStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CodeController extends Controller
{
    public function index(): View
    {
        return view('admin.codes.index', [
            'codes' => ProductCode::query()->with('product')->latest('id')->paginate(15),
            'products' => Product::query()->active()->orderBy('name')->get(),
        ]);
    }

    /**
     * Exports the inventory as CSV: one row per code, with the product SKU and
     * its status, so it can be re-imported or audited in a spreadsheet.
     */
    public function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['sku', 'code', 'status', 'sold_at']);

            ProductCode::query()->with('product')->orderBy('id')->chunk(500, function ($codes) use ($handle): void {
                foreach ($codes as $code) {
                    fputcsv($handle, [$code->product->sku, $code->code, $code->status->value, $code->sold_at?->toIso8601String()]);
                }
            });

            fclose($handle);
        }, 'codes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimetypes:text/plain,text/csv,application/csv', 'max:2048'],
        ]);

        $contents = (string) file_get_contents($validated['file']->getRealPath());

        // A CSV is text. Anything that looks like code is refused before it is
        // parsed, and the upload is never written to disk.
        if (str_contains($contents, '<?') || str_contains($contents, "\0")) {
            throw ValidationException::withMessages(['file' => 'الملف لازم يكون CSV نصي من غير أي كود.']);
        }

        if (substr_count($contents, "\n") > 5000) {
            throw ValidationException::withMessages(['file' => 'الملف أكبر من ٥٠٠٠ سطر.']);
        }

        $handle = fopen($validated['file']->getRealPath(), 'r');
        $header = fgetcsv($handle);
        $added = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || count($row) < 2) {
                continue;
            }

            $product = Product::query()->where('sku', trim($row[0]))->first();

            if ($product === null) {
                $skipped++;

                continue;
            }

            $code = ProductCode::firstOrCreate(
                ['code' => trim($row[1])],
                ['product_id' => $product->id, 'status' => ProductCodeStatus::Available],
            );

            $code->wasRecentlyCreated ? $added++ : $skipped++;
        }

        fclose($handle);

        return redirect()->route('admin.codes.index')
            ->with('status', "تم استيراد {$added} كود، وتم تجاهل {$skipped}.");
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'codes' => ['required', 'string'],
        ]);

        $codes = collect(preg_split('/\r\n|\r|\n/', $validated['codes']))
            ->map(fn (string $code) => trim($code))
            ->filter()
            ->unique();

        foreach ($codes as $code) {
            ProductCode::firstOrCreate(
                ['code' => $code],
                ['product_id' => $validated['product_id'], 'status' => ProductCodeStatus::Available],
            );
        }

        return redirect()->route('admin.codes.index')->with('status', "تم إضافة {$codes->count()} كود.");
    }
}
