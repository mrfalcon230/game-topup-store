<?php

namespace Tests\Feature;

use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The last code on the shelf and fifty shoppers pressing "pay" at once.
 *
 * The guarantee these tests check lives in the database (row locks and a
 * conditional update), so they run the real service against a real database in
 * separate processes. A single-process test could never catch a lost update.
 *
 * The connection comes from OVERSELL_CONNECTION:
 *   sqlite (default) — a throwaway database file next to the test
 *   mysql            — a scratch database on the server in DB_HOST/DB_PORT
 *
 * Run it against MySQL to exercise the row locks the production schema relies
 * on; SQLite locks the whole file, which hides a lost update.
 */
class OversellUnderLoadTest extends TestCase
{
    private const CONNECTION = 'oversell_load';

    private int $buyers = 50;

    private int $waveSize = 0;

    private string $databasePath = '';

    private string $databaseName = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required to run buyers in parallel.');
        }

        $this->buyers = (int) (getenv('OVERSELL_BUYERS') ?: 50);

        // Big crowds are pushed in waves: forking five hundred processes at
        // once is a way to kill the machine, not a way to test the database.
        $this->waveSize = (int) (getenv('OVERSELL_WAVE_SIZE') ?: $this->buyers);

        $driver = getenv('OVERSELL_CONNECTION') ?: 'sqlite';

        $driver === 'mysql' ? $this->useMysql() : $this->useSqlite();

        DB::purge(self::CONNECTION);
        Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]);
        DB::setDefaultConnection(self::CONNECTION);

        if ($driver === 'sqlite') {
            // Write-ahead logging lets the buyers read while one of them
            // writes, which is what a server database gives us.
            DB::connection(self::CONNECTION)->statement('PRAGMA journal_mode=WAL');
        }
    }

    private function useSqlite(): void
    {
        $this->databasePath = tempnam(sys_get_temp_dir(), 'oversell').'.sqlite';
        touch($this->databasePath);

        config([
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => $this->databasePath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
    }

    private function useMysql(): void
    {
        $this->databaseName = 'topup_oversell';

        $host = (string) (getenv('DB_HOST') ?: '127.0.0.1');
        $port = (string) (getenv('DB_PORT') ?: '3306');
        $user = (string) (getenv('DB_USERNAME') ?: 'root');
        $password = (string) (getenv('DB_PASSWORD') ?: '');

        $server = new \PDO("mysql:host={$host};port={$port}", $user, $password);
        $server->exec('DROP DATABASE IF EXISTS `'.$this->databaseName.'`');
        $server->exec('CREATE DATABASE `'.$this->databaseName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        config([
            'database.connections.'.self::CONNECTION => [
                'driver' => 'mysql',
                'host' => $host,
                'port' => $port,
                'database' => $this->databaseName,
                'username' => $user,
                'password' => $password,
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => null,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);

        if ($this->databasePath !== '') {
            foreach ([$this->databasePath, $this->databasePath.'-wal', $this->databasePath.'-shm'] as $file) {
                if (file_exists($file)) {
                    @unlink($file);
                }
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function every_buyer_who_loses_the_race_is_told_it_sold_out(): void
    {
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->create(['product_id' => $product->id]);

        $buyers = User::factory()->count($this->buyers)->create();

        $results = ['sold' => 0, 'sold_out' => 0, 'errors' => 0, 'first_error' => ''];

        foreach (array_chunk($buyers->all(), $this->waveSize) as $wave) {
            $waveResult = $this->runBuyers($wave, $product);

            $results['sold'] += $waveResult['sold'];
            $results['sold_out'] += $waveResult['sold_out'];
            $results['errors'] += $waveResult['errors'];
            $results['first_error'] = $results['first_error'] === '' ? $waveResult['first_error'] : $results['first_error'];
        }

        $this->assertSame(1, $results['sold'], 'Exactly one buyer may win the last code.');
        $this->assertSame($this->buyers - 1, $results['sold_out'], 'Every other buyer must be told it sold out.');
        $this->assertSame(0, $results['errors'], 'No buyer may fail with an unexpected error: '.$results['first_error']);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
        $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Reserved)->count());
    }

    /**
     * Every buyer runs in its own process, the way fifty browsers would hit
     * fifty PHP workers. Each child reports how its attempt ended.
     *
     * @param  array<int, User>  $buyers
     * @return array{sold: int, sold_out: int, errors: int, first_error: string}
     */
    private function runBuyers(array $buyers, Product $product): array
    {
        $pipes = [];

        foreach ($buyers as $buyer) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->fail('Could not fork a buyer process.');
            }

            if ($pid === 0) {
                // Child: drop the inherited connection, then wait at the gate
                // so all the shoppers really do press pay together.
                fclose($pair[0]);

                fread($pair[1], 1);

                DB::purge();
                DB::setDefaultConnection(self::CONNECTION);

                try {
                    app(OrderService::class)->create($buyer, [
                        ['product_id' => $product->id, 'quantity' => 1],
                    ]);

                    $message = 'sold';
                } catch (InsufficientStockException) {
                    $message = 'sold_out';
                } catch (\Throwable $e) {
                    $message = 'error: '.get_class($e).': '.$e->getMessage();
                }

                fwrite($pair[1], $message);
                fclose($pair[1]);

                exit(0);
            }

            fclose($pair[1]);
            $pipes[$pid] = $pair[0];
        }

        $tally = ['sold' => 0, 'sold_out' => 0, 'errors' => 0, 'first_error' => ''];

        // Everyone is forked and waiting; open the gate at once.
        foreach ($pipes as $pipe) {
            fwrite($pipe, 'g');
        }

        foreach ($pipes as $pid => $pipe) {
            $message = stream_get_contents($pipe);
            fclose($pipe);
            pcntl_waitpid($pid, $status);

            if ($message === 'sold') {
                $tally['sold']++;
            } elseif ($message === 'sold_out') {
                $tally['sold_out']++;
            } else {
                $tally['errors']++;
                $tally['first_error'] = $tally['first_error'] === '' ? (string) $message : $tally['first_error'];
            }
        }

        return $tally;
    }
}
