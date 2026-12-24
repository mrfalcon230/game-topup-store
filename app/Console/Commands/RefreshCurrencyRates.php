<?php

namespace App\Console\Commands;

use App\Services\CurrencyService;
use Illuminate\Console\Command;

class RefreshCurrencyRates extends Command
{
    protected $signature = 'fx:refresh';

    protected $description = 'Pull fresh exchange rates for every currency the store offers';

    /**
     * The old name keeps working: anything already scheduled or scripted
     * against it does not break because the command was renamed.
     *
     * @var array<int, string>
     */
    protected $aliases = ['currencies:refresh'];

    public function handle(CurrencyService $currencies): int
    {
        $result = $currencies->refresh();

        $this->line($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
