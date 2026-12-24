<?php

namespace App\Console\Commands;

use App\Models\Supplier;
use App\Suppliers\SupplierSyncService;
use Illuminate\Console\Command;

class SyncSuppliers extends Command
{
    protected $signature = 'suppliers:sync {--supplier= : Only this supplier id}';

    protected $description = 'Pull the catalog from every supplier that is due';

    public function handle(SupplierSyncService $sync): int
    {
        $query = Supplier::query()->where('active', true);

        if ($this->option('supplier')) {
            $query->whereKey((int) $this->option('supplier'));
        }

        $failed = 0;

        foreach ($query->get() as $supplier) {
            if (! $supplier->isDue() && ! $this->option('supplier')) {
                continue;
            }

            $report = $sync->sync($supplier);

            $this->line(sprintf(
                '%s: %s — seen %d, created %d, updated %d, skipped %d, missing %d',
                $supplier->name,
                $report['status'] ?? 'unknown',
                $report['seen'] ?? 0,
                $report['created'] ?? 0,
                $report['updated'] ?? 0,
                $report['skipped'] ?? 0,
                $report['missing'] ?? 0,
            ));

            if (($report['status'] ?? '') === 'failed') {
                $failed++;
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
