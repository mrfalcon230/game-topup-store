<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportAdminController extends Controller
{
    public function __construct(private readonly SupportTicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->with('user:id,name,email')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('priority'), fn ($query, $priority) => $query->where('priority', $priority))
            ->latest('last_reply_at')
            ->paginate(25);

        return response()->json($tickets);
    }

    public function show(SupportTicket $ticket): JsonResponse
    {
        return response()->json($ticket->load('messages.user:id,name', 'user:id,name,email', 'order:id,reference'));
    }

    public function reply(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $message = $this->tickets->reply($ticket, $request->user(), $validated['body'], true);

        return response()->json($message, 201);
    }

    public function close(SupportTicket $ticket): JsonResponse
    {
        return response()->json($this->tickets->close($ticket));
    }
}
