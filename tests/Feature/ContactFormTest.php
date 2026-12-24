<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The contact form replaced a support address nobody owns: the message has to
 * land in the database and be readable in the panel.
 */
class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_visitor_can_open_the_contact_page(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertSee('تواصل معنا')
            ->assertSee('name="message"', false);
    }

    #[Test]
    public function a_message_is_stored_and_confirmed_on_the_page(): void
    {
        $this->post('/contact', [
            'name' => 'محمود',
            'email' => 'buyer@example.com',
            'order_reference' => 'ORD-ABC12345',
            'message' => 'الكود مش شغال، محتاج مساعدة فيه.',
        ])->assertRedirect('/contact')
            ->assertSessionHas('status');

        $message = ContactMessage::query()->firstOrFail();
        $this->assertSame('buyer@example.com', $message->email);
        $this->assertSame('ORD-ABC12345', $message->order_reference);
        $this->assertSame(ContactMessage::STATUS_NEW, $message->status);
    }

    #[Test]
    public function a_signed_in_visitor_does_not_have_to_type_their_name_again(): void
    {
        $user = User::factory()->create(['name' => 'سارة', 'email' => 'sara@example.com']);

        $this->actingAs($user)->get('/contact')
            ->assertOk()
            ->assertSee('سارة')
            ->assertSee('sara@example.com');

        $this->actingAs($user)->post('/contact', [
            'name' => 'سارة',
            'email' => 'sara@example.com',
            'message' => 'عايزة أعرف مدة التسليم.',
        ])->assertRedirect('/contact');

        $this->assertSame($user->id, ContactMessage::query()->firstOrFail()->user_id);
    }

    #[Test]
    public function an_incomplete_message_is_refused_with_arabic_errors(): void
    {
        $this->post('/contact', ['name' => '', 'email' => 'not-an-email', 'message' => 'قصير'])
            ->assertSessionHasErrors(['name', 'email', 'message']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    #[Test]
    public function the_honeypot_silently_drops_a_bot(): void
    {
        $this->post('/contact', [
            'name' => 'bot',
            'email' => 'bot@example.com',
            'message' => 'buy cheap things now, a long enough body',
            'website' => 'http://spam.example',
        ])->assertRedirect('/contact');

        $this->assertDatabaseCount('contact_messages', 0);
    }

    #[Test]
    public function the_contact_form_is_capped_per_address(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/contact', [
                'name' => 'عميل '.$i,
                'email' => "person{$i}@example.com",
                'message' => 'رسالة رقم '.$i.' طويلة كفاية.',
            ])->assertRedirect('/contact');
        }

        $this->post('/contact', [
            'name' => 'عميل 6',
            'email' => 'person6@example.com',
            'message' => 'رسالة رقم ٦ طويلة كفاية.',
        ])->assertRedirect('/contact')
            ->assertSessionHasErrors('message');

        $this->assertDatabaseCount('contact_messages', 5);
    }

    #[Test]
    public function an_admin_reads_the_messages_and_marks_them_answered(): void
    {
        $admin = User::factory()->admin()->create();
        $message = ContactMessage::create([
            'name' => 'عميل',
            'email' => 'person@example.com',
            'message' => 'محتاج مساعدة في أوردر.',
            'status' => ContactMessage::STATUS_NEW,
        ]);

        $this->actingAs($admin)->get('/admin/messages')
            ->assertOk()
            ->assertSee('person@example.com')
            ->assertSee('محتاج مساعدة في أوردر.');

        $this->actingAs($admin)
            ->patch('/admin/messages/'.$message->id, ['status' => 'answered'])
            ->assertRedirect();

        $message->refresh();
        $this->assertSame(ContactMessage::STATUS_ANSWERED, $message->status);
        $this->assertNotNull($message->answered_at);
    }

    #[Test]
    public function a_customer_cannot_read_the_contact_inbox(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/messages')
            ->assertForbidden();
    }

    #[Test]
    public function no_page_carries_a_placeholder_support_address(): void
    {
        foreach (['/about', '/contact', '/refund-policy', '/terms', '/privacy', '/faq'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('topup.test');
        }
    }
}
