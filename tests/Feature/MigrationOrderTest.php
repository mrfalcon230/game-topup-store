<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Migration order, checked without a database.
 *
 * SQLite lets a table be created with a foreign key pointing at a table that
 * does not exist yet, so the suite stayed green while `php artisan migrate`
 * failed outright on PostgreSQL and MySQL. This test walks the migration files
 * in the order they run and fails when a foreign key names a table that has not
 * been created at that point.
 */
class MigrationOrderTest extends TestCase
{
    #[Test]
    public function every_foreign_key_points_at_a_table_that_already_exists(): void
    {
        $files = collect(glob(database_path('migrations/*.php')))->sort()->values();

        $this->assertNotEmpty($files, 'No migrations found.');

        /** @var array<string, string> $created table => the file that creates it */
        $created = [];
        $problems = [];

        foreach ($files as $file) {
            $sql = (string) file_get_contents($file);
            $name = basename($file);

            // Tables this file creates are available to the foreign keys in it.
            preg_match_all("/Schema::create\(\s*'([a-z0-9_]+)'/", $sql, $creates);

            foreach ($creates[1] as $table) {
                $created[$table] = $name;
            }

            foreach ($this->foreignKeys($sql) as [$column, $target]) {
                if (! isset($created[$target])) {
                    $problems[] = "{$name}: {$column} references `{$target}`, which no migration has created yet.";
                }
            }
        }

        $this->assertSame([], $problems, "Foreign keys out of order:\n".implode("\n", $problems));
    }

    #[Test]
    public function the_product_codes_table_is_created_after_order_items(): void
    {
        // The specific regression this guard was written for.
        $files = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f))->sort()->values();

        $codes = $files->first(fn ($f) => str_contains($f, 'create_product_codes_table'));
        $items = $files->first(fn ($f) => str_contains($f, 'create_order_items_table'));

        $this->assertNotNull($codes);
        $this->assertNotNull($items);
        $this->assertLessThan(
            $files->search($codes),
            $files->search($items),
            'create_order_items_table has to run before create_product_codes_table, because product_codes holds a foreign key to it.',
        );
    }

    /**
     * Every foreign key in one migration file, as [column, target table].
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function foreignKeys(string $sql): array
    {
        $keys = [];

        // foreignId('order_item_id')->constrained('order_items') / ->constrained()
        preg_match_all("/foreignId\(\s*'([a-z0-9_]+)'\s*\)([^;]*?)(?:constrained\(\s*'?([a-z0-9_]+)'?\s*\)|references\()/s", $sql, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $column = $match[1];
            $explicit = $match[3] ?? '';
            $target = $explicit !== '' ? $explicit : $this->tableFor($column);

            $keys[] = [$column, $target];
        }

        // $table->foreign('x')->references('id')->on('y')
        preg_match_all("/->foreign\(\s*'([a-z0-9_]+)'\s*\)[^;]*?->on\(\s*'([a-z0-9_]+)'/s", $sql, $named, PREG_SET_ORDER);

        foreach ($named as $match) {
            $keys[] = [$match[1], $match[2]];
        }

        return $keys;
    }

    private function tableFor(string $column): string
    {
        return Str::plural(Str::beforeLast($column, '_id'));
    }
}
