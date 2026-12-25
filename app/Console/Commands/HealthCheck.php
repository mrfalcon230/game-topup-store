<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The answer a load balancer needs. A 200 from the web server only proves PHP
 * started; this checks the two things the shop cannot serve a page without:
 * the database and the cache store.
 */
class HealthCheck extends Command
{
    protected $signature = 'health:check {--json : Print the report as JSON}';

    protected $description = 'Check that the database and cache are reachable';

    public function handle(): int
    {
        $checks = [
            'database' => $this->database(),
            'cache' => $this->cache(),
        ];

        $healthy = ! in_array(false, $checks, true);

        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => $healthy, 'checks' => $checks]));
        } else {
            foreach ($checks as $name => $ok) {
                $this->line(($ok ? 'ok   ' : 'FAIL ').$name);
            }
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }

    private function database(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function cache(): bool
    {
        try {
            $key = 'health:'.bin2hex(random_bytes(4));
            Cache::put($key, 'ok', 10);
            $value = Cache::get($key);
            Cache::forget($key);

            return $value === 'ok';
        } catch (Throwable) {
            return false;
        }
    }
}
