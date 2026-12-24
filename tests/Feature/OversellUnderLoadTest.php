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
 * These tests run the real service against a real database file in separate
 * processes, because the guarantee they check lives in the database (row locks
 * and a conditional update), not in PHP. A single-process test could never
 * catch a lost update.
 */
class OversellUnderLoadTest extends TestCase
{
    private const CONNECTION = 'oversell_load';

    private const BUYERS = 50;

    private string $databasePath = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required to run buyers in parallel.');
        }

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

        DB::purge(self::CONNECTION);
        Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]);
        DB::setDefaultConnection(self::CONNECTION);

        // Write-ahead logging lets the buyers read while one of them writes,
        // which is what a real MySQL/Postgres deployment gives us.
        DB::connection(self::CONNECTION)->statement('PRAGMA journal_mode=WAL');
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);

        foreach ([$this->databasePath, $this->databasePath.'-wal', $this->databasePath.'-shm'] as $file) {
            if ($file !== '' && file_exists($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function fifty_buyers_of_the_last_code_produce_exactly_one_order(): void
    {
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->create(['product_id' => $product->id]);

        $buyers = User::factory()->count(self::BUYERS)->create();

        $results = $this->runBuyers($buyers->all(), $product);

        $this->assertSame(1, $results['sold'], 'Exactly one buyer may win the last code.');
        $this->assertSame(self::BUYERS - 1, $results['sold_out'], 'Every other buyer must be told it sold out.');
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
        $processes = [];

        foreach ($buyers as $buyer) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->fail('Could not fork a buyer process.');
            }

            if ($pid === 0) {
                // Child: drop the inherited connection, then wait at the gate
                // so all fifty shoppers really do press pay together.
                fclose($pair[0]);

                fread($pair[1], 1);

                DB::purge();
                DB::setDefaultConnection(self::CONNECTION);
                DB::connection(self::CONNECTION)->statement('PRAGMA busy_timeout=10000');

                try {
                    app(OrderService::class)->create($buyer, [
                        ['product_id' => $product->id, 'quantity' => 1],
                    ]);

                    $message = 'sold';
                } catch (InsufficientStockException) {
                    $message = 'sold_out';
                } catch (\Throwable $e) {
                    $message = 'error: '.$e->getMessage();
                }

                fwrite($pair[1], $message);
                fclose($pair[1]);

                exit(0);
            }

            fclose($pair[1]);
            $pipes[$pid] = $pair[0];
            $processes[$pid] = true;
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
