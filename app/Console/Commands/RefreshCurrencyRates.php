<?php

namespace App\Console\Commands;

use App\Services\CurrencyService;
use Illuminate\Console\Command;

class RefreshCurrencyRates extends Command
{
    protected $signature = 'currencies:refresh';

    protected $description = 'Pull fresh exchange rates for every currency the store offers';

    public function handle(CurrencyService $currencies): int
    {
        $result = $currencies->refresh();

        $this->line($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
