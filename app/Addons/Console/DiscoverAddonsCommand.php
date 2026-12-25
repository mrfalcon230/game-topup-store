<?php

namespace App\Addons\Console;

use App\Addons\AddonInstaller;
use Illuminate\Console\Command;

/**
 * Registers every addon folder the database does not know about yet.
 *
 * A deploy that copies a folder into addons/ has not told the store anything;
 * this is the step that does. It never switches anything on.
 */
class DiscoverAddonsCommand extends Command
{
    protected $signature = 'addons:discover';

    protected $description = 'Register addon folders that are not in the database yet';

    public function handle(AddonInstaller $installer): int
    {
        $report = $installer->discover();

        foreach ($report['registered'] as $slug) {
            $this->line("registered {$slug}");
        }

        foreach ($report['skipped'] as $folder => $reason) {
            $this->warn("skipped {$folder}: {$reason}");
        }

        $this->info(count($report['registered']).' registered, '.count($report['updated']).' already there, '.count($report['skipped']).' skipped.');

        return self::SUCCESS;
    }
}
