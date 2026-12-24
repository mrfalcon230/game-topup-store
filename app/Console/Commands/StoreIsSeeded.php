<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Exit code 0 when the store already has its rows, 1 when it is empty.
 *
 * The container entrypoint seeds a fresh disk on every boot, and it needs a
 * cheap, dependency-free way to tell "new disk" from "already built". Counting
 * users is enough: the seeder always creates them, and it never creates them
 * twice.
 */
class StoreIsSeeded extends Command
{
    protected $signature = 'store:seeded';

    protected $description = 'Exit 0 when the store already has data, 1 when it is empty';

    public function handle(): int
    {
        return User::query()->exists() ? self::SUCCESS : self::FAILURE;
    }
}
