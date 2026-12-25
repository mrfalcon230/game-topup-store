<?php

namespace App\Services;

use App\Enums\Currency;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer store credit.
 *
 * Every movement happens under a row lock on the wallet, the balance can never
 * go below zero, and an order can only be charged once — the guards are in the
 * database transaction, not in the controller.
 */
class WalletService
{
    public function __construct(private readonly CurrencyService $currencies) {}

    public function for(User $user): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['balance_minor' => 0, 'currency' => $this->currencies->base()->value],
        );
    }

    public function balance(User $user): Money
    {
        return Money::of($this->for($user)->balance_minor, $this->currencies->base());
    }

    public function deposit(User $user, Money $amount, ?string $note = null): Wallet
    {
        if ($amount->currency !== $this->currencies->base()) {
            throw ValidationException::withMessages([
                'amount' => 'الإيداع لازم يكون بعملة المتجر الأساسية.',
            ]);
        }

        return $this->move($user, WalletTransaction::TYPE_DEPOSIT, $amount->minor, null, $note);
    }

    public function withdraw(User $user, Money $amount, ?string $note = null): Wallet
    {
        return $this->move($user, WalletTransaction::TYPE_ADJUSTMENT, -$amount->minor, null, $note);
    }

    /**
     * Spend wallet credit on an order. Returns the amount actually taken, in the
     * order's currency — it can be less than asked when the balance runs out.
     */
    public function charge(User $user, Order $order, Money $wanted): Money
    {
        if ($order->user_id !== $user->id) {
            throw ValidationException::withMessages(['wallet' => 'الأوردر ده مش بتاعك.']);
        }

        return DB::transaction(function () use ($user, $order, $wanted): Money {
            // The wallet row is the lock for this user's money, so the
            // "already charged?" question is asked after it is held, not
            // before: two concurrent checkouts of one order would both read
            // "no" outside the lock and charge twice.
            $wallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->first()
                ?? $this->for($user);

            $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $alreadyCharged = WalletTransaction::query()
                ->where('wallet_id', $wallet->id)
                ->where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_PURCHASE)
                ->exists();

            if ($alreadyCharged) {
                throw ValidationException::withMessages(['wallet' => 'الأوردر ده اتخصم من المحفظة قبل كده.']);
            }

            $wantedInBase = $this->currencies->convert($wanted, $wallet->currency);
            $spendable = min($wantedInBase->minor, $wallet->balance_minor);

            if ($spendable <= 0) {
                throw ValidationException::withMessages(['wallet' => 'مفيش رصيد كافي في المحفظة.']);
            }

            // Conditional decrement: the balance only moves while it still
            // holds the money, so two checkouts racing on one wallet can never
            // spend the same pound twice or push the balance below zero.
            $taken = Wallet::query()
                ->whereKey($wallet->id)
                ->where('balance_minor', '>=', $spendable)
                ->decrement('balance_minor', $spendable);

            if ($taken !== 1) {
                throw ValidationException::withMessages(['wallet' => 'مفيش رصيد كافي في المحفظة.']);
            }

            $wallet->refresh();

            WalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'user_id' => $user->id,
                'type' => WalletTransaction::TYPE_PURCHASE,
                'amount_minor' => -$spendable,
                'balance_after_minor' => $wallet->balance_minor,
                'currency' => $wallet->currency->value,
                'order_id' => $order->id,
            ]);

            // Report the spend back in the order's currency.
            return $this->currencies->convert(
                Money::of($spendable, $wallet->currency),
                $wanted->currency,
            );
        });
    }

    /**
     * Give back whatever the wallet covered when an order is cancelled.
     */
    public function refund(Order $order): ?Money
    {
        $charged = WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('type', WalletTransaction::TYPE_PURCHASE)
            ->first();

        if ($charged === null) {
            return null;
        }

        $alreadyRefunded = WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('type', WalletTransaction::TYPE_REFUND)
            ->exists();

        if ($alreadyRefunded) {
            return null;
        }

        $amount = Money::of(abs($charged->amount_minor), Currency::from($charged->currency));

        $this->move($order->user, WalletTransaction::TYPE_REFUND, $amount->minor, $order, 'استرجاع أوردر '.$order->reference);

        return $amount;
    }

    private function move(User $user, string $type, int $signedAmount, ?Order $order = null, ?string $note = null): Wallet
    {
        return DB::transaction(function () use ($user, $type, $signedAmount, $order, $note): Wallet {
            $this->for($user);

            $wallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            if ($signedAmount < 0) {
                // Take the money only if it is still there. The guard lives in
                // the WHERE clause, so a concurrent spend cannot slip between
                // the read and the write.
                $moved = Wallet::query()
                    ->whereKey($wallet->id)
                    ->where('balance_minor', '>=', -$signedAmount)
                    ->decrement('balance_minor', -$signedAmount);

                if ($moved !== 1) {
                    throw ValidationException::withMessages(['wallet' => 'الرصيد مش كافي.']);
                }
            } else {
                Wallet::query()->whereKey($wallet->id)->increment('balance_minor', $signedAmount);
            }

            $wallet->refresh();
            $after = $wallet->balance_minor;

            WalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount_minor' => $signedAmount,
                'balance_after_minor' => $after,
                'currency' => $wallet->currency->value,
                'order_id' => $order?->id,
                'note' => $note,
            ]);

            return $wallet;
        });
    }
}
