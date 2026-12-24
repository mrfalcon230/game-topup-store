<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    #[Test]
    public function an_admin_can_upload_a_real_image(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/v1/admin/uploads', [
            'file' => UploadedFile::fake()->image('cover.png', 800, 600),
        ])->assertCreated();

        $path = $response->json('path');
        Storage::disk('public')->assertExists($path);

        $stored = Storage::disk('public')->get($path);
        $this->assertStringStartsWith("\x89PNG", $stored);
    }

    #[Test]
    public function a_text_file_named_as_an_image_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $file = UploadedFile::fake()->createWithContent('evil.png', '<?php echo "pwned"; ?>');

        $this->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    #[Test]
    public function an_svg_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $file = UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        );

        $this->postJson('/api/v1/admin/uploads', ['file' => $file])->assertStatus(422);
    }

    #[Test]
    public function a_customer_cannot_upload(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/admin/uploads', [
            'file' => UploadedFile::fake()->image('cover.png'),
        ])->assertForbidden();
    }

    #[Test]
    public function a_file_over_the_size_limit_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/admin/uploads', [
            'file' => UploadedFile::fake()->create('big.png', 5000, 'image/png'),
        ])->assertStatus(422);
    }
}
