<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\CurrencyRate;
use Database\Seeders\CurrencySeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The storefront's browser configuration.
 *
 * The Content-Security-Policy in SecurityHeaders refuses inline scripts, so any
 * value the page needs in JavaScript has to arrive as data. These tests keep it
 * that way: a script tag creeping back into a view would be blocked in the
 * browser and nothing on the server would notice.
 */
class StorefrontConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    #[Test]
    public function the_currency_config_arrives_as_a_data_attribute(): void
    {
        $response = $this->get('/')->assertOk();

        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/<body[^>]*data-topup="/s', $html);
        $this->assertStringNotContainsString('window.TOPUP', $html);

        preg_match('/data-topup="([^"]+)"/', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? '');

        $config = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);

        $this->assertIsArray($config);
        $this->assertSame('EGP', $config['currency']['code']);
        $this->assertSame('EGP', $config['currency']['baseCode']);
        $this->assertSame(2, $config['currency']['decimals']);
        $this->assertSame(1.0, (float) $config['currency']['rate']);
        $this->assertNotEmpty($config['currency']['symbol']);
    }

    #[Test]
    public function the_config_follows_the_currency_the_visitor_picked(): void
    {
        CurrencyRate::query()->where('code', Currency::KWD->value)->update(['enabled' => true, 'rate' => 0.0062]);

        $response = $this->withSession(['currency' => 'KWD'])->get('/')->assertOk();

        preg_match('/data-topup="([^"]+)"/', $response->getContent(), $matches);
        $config = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);

        $this->assertSame('KWD', $config['currency']['code']);
        $this->assertSame(3, $config['currency']['decimals']);
        $this->assertSame('د.ك', $config['currency']['symbol']);
    }

    #[Test]
    public function no_view_ships_an_inline_script_or_an_inline_handler(): void
    {
        $offenders = [];

        /** @var Filesystem $files */
        $files = app('files');

        foreach ($files->allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $contents = $files->get($file->getPathname());

            // A <script> without src is inline, and the CSP blocks it. So is an
            // onclick/onchange attribute, which needs 'unsafe-inline' too.
            // Structured data is the exception: <script type="application/ld+json">
            // is JSON the browser never executes, and it carries the nonce the
            // CSP asks for.
            $inlineScript = preg_match('/<script(?![^>]*\ssrc=)(?![^>]*application\/ld\+json)[^>]*>/i', $contents) === 1;
            $inlineHandler = preg_match('/\s(on[a-z]+)=/i', $contents) === 1;

            if ($inlineScript || $inlineHandler) {
                $offenders[] = str_replace(resource_path('views').'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders, 'These views carry an inline script the CSP will block: '.implode(', ', $offenders));
    }
}
