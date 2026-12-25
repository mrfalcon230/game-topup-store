<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

/**
 * Gives every product the picture of its brand.
 *
 * The manifest keys on the category name, so a product finds its picture by
 * walking up to its category. A product whose brand has no picture is listed by
 * name and left alone: a wrong brand's card on the shelf is worse than a plain
 * one, because the shopper buys the wrong thing.
 */
class AttachBrandImages extends Command
{
    protected $signature = 'products:attach-brand-images
                            {--dry-run : Count what would change and change nothing}
                            {--force : Overwrite products that already have an image}';

    protected $description = 'Attach each product the card image of its brand';

    public function handle(): int
    {
        $manifest = public_path('images/brand-cards/manifest.json');

        if (! is_file($manifest)) {
            $this->error('manifest.json is missing from public/images/brand-cards');

            return self::FAILURE;
        }

        $decoded = json_decode((string) file_get_contents($manifest), true);
        $byBrand = [];

        foreach ($decoded['images'] ?? [] as $image) {
            $byBrand[mb_strtolower((string) $image['brand'])] = 'images/brand-cards/'.$image['file'];
        }

        $dry = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $attached = 0;
        $kept = 0;
        $missing = [];

        Product::query()
            ->with('category.parent')
            ->orderBy('id')
            ->each(function (Product $product) use ($byBrand, $dry, $force, &$attached, &$kept, &$missing): void {
                if (! $force && ! empty($product->image_path)) {
                    $kept++;

                    return;
                }

                $names = array_filter([
                    mb_strtolower((string) $product->category?->parent?->name),
                    mb_strtolower((string) $product->category?->name),
                    mb_strtolower((string) $product->platform),
                ]);

                $path = null;

                foreach ($names as $name) {
                    if (isset($byBrand[$name])) {
                        $path = $byBrand[$name];
                        break;
                    }
                }

                if ($path === null) {
                    $missing[] = $product->name.' ('.$product->platform.')';

                    return;
                }

                if (! is_file(public_path($path))) {
                    $missing[] = $product->name.' — file not found: '.$path;

                    return;
                }

                if (! $dry) {
                    $product->forceFill(['image_path' => $path])->saveQuietly();
                }

                $attached++;
            });

        $this->line(($dry ? 'DRY RUN — nothing written. ' : '').'attached: '.$attached.', already had one: '.$kept.', no picture: '.count($missing));

        foreach (array_slice($missing, 0, 20) as $name) {
            $this->warn('  no picture: '.$name);
        }

        if (count($missing) > 20) {
            $this->warn('  … and '.(count($missing) - 20).' more');
        }

        return self::SUCCESS;
    }
}
