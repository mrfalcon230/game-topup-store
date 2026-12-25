<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DeliveryStats;
use Illuminate\Http\JsonResponse;

/**
 * The public delivery numbers: the last few deliveries and how much stock is
 * live right now. The figures themselves live in DeliveryStats, which the
 * storefront reads too, so the page and the endpoint can never disagree.
 */
class StatsController extends Controller
{
    public function __construct(private readonly DeliveryStats $stats) {}

    public function deliveries(): JsonResponse
    {
        return response()->json($this->stats->snapshot());
    }
}
