<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $alerts = AdminAlert::query()
            ->when($request->boolean('unread'), fn ($query) => $query->unread())
            ->when($request->query('type'), fn ($query, $type) => $query->where('type', $type))
            ->latest('id')
            ->paginate(25);

        return response()->json($alerts);
    }

    public function markRead(AdminAlert $alert): JsonResponse
    {
        $alert->forceFill(['read_at' => now()])->save();

        return response()->json($alert);
    }
}
