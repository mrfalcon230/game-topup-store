<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\WalletService;
use App\Support\Money;
use App\Support\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reseller orders are paid from the account balance.
 *
 * The order, the stock reservation and the wallet charge all happen in one
 * database transaction: either the reseller gets the codes and the balance
 * moves, or nothing happens at all. There is no half-paid order to clean up.
 */
class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly WalletService $wallets,
        private readonly PaymentService $payments,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $user = $request->user();

        try {
            $order = DB::transaction(function () use ($request, $user, $validated): Order {
                $order = $this->orders->create($user, $validated['items'], $request->input('discount_code'));

                $due = Money::of($order->total_minor, $order->currency);
                $covered = $this->wallets->charge($user, $order, $due);

                if ($covered->minor < $due->minor) {
                    throw ValidationException::withMessages([
                        'balance' => 'الرصيد مش كافي لتغطية الأوردر كله.',
                    ]);
                }

                $order->forceFill(['wallet_paid_minor' => $covered->minor, 'total_minor' => 0])->save();
                $this->payments->markPaid($order->refresh());

                return $order->refresh();
            });
        } catch (ValidationException $e) {
            // The wallet refuses with either key; both mean the same thing here.
            if (array_key_exists('balance', $e->errors()) || array_key_exists('wallet', $e->errors())) {
                $balance = $this->wallets->balance($user);

                return response()->json([
                    'message' => 'رصيدك مش كافي. اشحن الحساب وكرر الطلب.',
                    'code' => 'insufficient_balance',
                    'available_minor' => $balance->minor,
                    'currency' => $balance->currency->value,
                ], 402);
            }

            throw $e;
        }

        $balance = $this->wallets->balance($user);

        return (new OrderResource($order->load('items', 'payment')))
            ->additional([
                'balance' => [
                    'available_minor' => $balance->minor,
                    'currency' => $balance->currency->value,
                ],
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        return (new OrderResource($order->load('items', 'payment')))->response();
    }

    /**
     * What the reseller has now, and what is still in flight.
     */
    public function balance(Request $request): JsonResponse
    {
        $user = $request->user();
        $balance = $this->wallets->balance($user);

        $reserved = Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::Paid])
            ->sum('total_minor');

        return response()->json([
            'data' => [
                'available_minor' => $balance->minor,
                'reserved_minor' => (int) $reserved,
                'currency' => $balance->currency->value,
                'decimals' => $balance->currency->exponent(),
            ],
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $rows = WalletTransaction::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->paginate(PageSize::for($request, 25, 100));

        return response()->json($rows);
    }
}
