<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Support\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = $request->user()->orders()
            ->with('items', 'payment')
            ->when($request->query('status'), function ($query, $status) {
                $query->where('status', OrderStatus::tryFrom((string) $status)?->value ?? $status);
            })
            ->latest()
            ->paginate(PageSize::for($request, 15, 50));

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create(
            $request->user(),
            $request->validated('items'),
            $request->validated('discount_code'),
        );

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        $this->authorize('view', $order);

        return new OrderResource($order->load('items', 'payment'));
    }

    public function cancel(Order $order): OrderResource
    {
        $this->authorize('cancel', $order);

        return new OrderResource($this->orders->cancel($order));
    }

    /**
     * Opens a payment for the order. In production this would return a
     * redirect URL from the gateway; here it returns the pending payment the
     * webhook will later settle.
     */
    public function checkout(Order $order): JsonResponse
    {
        $this->authorize('view', $order);

        return (new PaymentResource($this->payments->startCheckout($order)))
            ->response()
            ->setStatusCode(201);
    }
}
