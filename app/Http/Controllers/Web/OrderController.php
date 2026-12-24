<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Contracts\View\View;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        return view('store.order', [
            'order' => $order->load(['items.codes', 'payment']),
        ]);
    }
}
