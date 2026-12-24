<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_reference_page_is_served_with_local_assets_only(): void
    {
        $html = (string) file_get_contents(public_path('api/docs/index.html'));

        $this->assertStringContainsString('/vendor/swagger-ui/swagger-ui-bundle.js', $html);
        $this->assertStringContainsString('/vendor/swagger-ui/swagger-ui.css', $html);
        $this->assertStringContainsString('/api/openapi.yaml', $html);

        // Nothing loaded from another host: the page has to work offline.
        $this->assertDoesNotMatchRegularExpression('#(src|href)="https?://#', $html);

        $this->assertFileExists(public_path('vendor/swagger-ui/swagger-ui-bundle.js'));
        $this->assertFileExists(public_path('vendor/swagger-ui/swagger-ui.css'));
        $this->assertFileExists(public_path('api/openapi.yaml'));
    }

    #[Test]
    public function the_spec_covers_every_reseller_endpoint(): void
    {
        $spec = (string) file_get_contents(public_path('api/openapi.yaml'));

        foreach ([
            '/catalog/categories',
            '/catalog/products',
            '/catalog/products/{id}',
            '/catalog/stock',
            '/catalog/prices',
            '/catalog/changes',
            '/reseller/balance',
            '/reseller/transactions',
            '/reseller/orders',
            '/reseller/keys',
            '/reseller/keys/{key}/rotate',
            '/reseller/webhooks',
        ] as $path) {
            $this->assertStringContainsString($path.':', $spec, "The spec is missing {$path}");
        }

        $this->assertStringContainsString('openapi: 3.1.0', $spec);
        $this->assertStringContainsString('name: X-Api-Key', $spec);
        $this->assertStringContainsString('insufficient_balance', $spec);
    }

    #[Test]
    public function the_published_copy_matches_the_source(): void
    {
        $this->assertSame(
            file_get_contents(base_path('docs/openapi.yaml')),
            file_get_contents(public_path('api/openapi.yaml')),
        );
    }
}
