<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The audit trail, newest first, filterable by what changed, who changed it and
 * when. Admin only.
 */
class ActivityLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $logs = ActivityLog::query()
            ->with('user')
            ->when($request->query('subject_type'), fn ($query, $type) => $query->where('subject_type', 'like', '%'.$type.'%'))
            ->when($request->query('subject_id'), fn ($query, $id) => $query->where('subject_id', $id))
            ->when($request->query('user_id'), fn ($query, $id) => $query->where('user_id', $id))
            ->when($request->query('action'), fn ($query, $action) => $query->where('action', $action))
            ->when($request->query('from'), fn ($query, $from) => $query->where('created_at', '>=', $from))
            ->when($request->query('to'), fn ($query, $to) => $query->where('created_at', '<=', $to))
            ->latest('id')
            ->paginate(PageSize::for($request, 25, 100));

        return ActivityLogResource::collection($logs);
    }
}
