<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\User;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WalletPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    #[Test]
    public function a_customer_sees_the_balance_and_every_movement(): void
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class);
        $wallet->deposit($user, Money::of(25000, Currency::EGP), 'هدية ترحيب');

        $this->actingAs($user)->get('/account/wallet')
            ->assertOk()
            ->assertSee('250.00')
            ->assertSee('هدية ترحيب')
            ->assertSee('إيداع');
    }

    #[Test]
    public function the_account_page_shows_the_balance(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->deposit($user, Money::of(15000, Currency::EGP), 'رصيد تجريبي');

        $this->actingAs($user)->get('/account')
            ->assertOk()
            ->assertSee('150.00');
    }

    #[Test]
    public function an_admin_can_add_credit_with_a_written_reason(): void
    {
        $customer = User::factory()->create(['name' => 'عميل تجريبي']);

        $this->actingAs($this->admin())
            ->post('/admin/wallets/'.$customer->id.'/adjust', [
                'direction' => 'add',
                'amount' => '75.50',
                'reason' => 'تعويض عن أوردر متأخر',
            ])
            ->assertRedirect();

        $this->assertSame(7550, $customer->fresh()->wallet->balance_minor);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $customer->id,
            'amount_minor' => 7550,
            'note' => 'تعويض عن أوردر متأخر',
        ]);
    }

    #[Test]
    public function an_admin_cannot_take_more_than_the_customer_holds(): void
    {
        $customer = User::factory()->create();
        app(WalletService::class)->deposit($customer, Money::of(1000, Currency::EGP), 'رصيد');

        $this->actingAs($this->admin())
            ->post('/admin/wallets/'.$customer->id.'/adjust', [
                'direction' => 'subtract',
                'amount' => '50.00',
                'reason' => 'تصحيح',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(1000, $customer->fresh()->wallet->balance_minor);
    }

    #[Test]
    public function a_reason_is_required_for_any_adjustment(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($this->admin())
            ->post('/admin/wallets/'.$customer->id.'/adjust', [
                'direction' => 'add',
                'amount' => '10',
            ])
            ->assertSessionHasErrors('reason');
    }

    #[Test]
    public function a_customer_cannot_reach_the_admin_wallet_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/wallets')
            ->assertForbidden();
    }
}
