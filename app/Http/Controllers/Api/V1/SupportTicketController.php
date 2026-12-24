<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer side of support: open a ticket (optionally on an order), read it,
 * reply to it. A ticket is only ever visible to its owner.
 */
class SupportTicketController extends Controller
{
    public function __construct(private readonly SupportTicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest('last_reply_at')
            ->paginate(20);

        return response()->json($tickets);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
        ]);

        if (isset($validated['order_id'])) {
            $owns = $request->user()->orders()->whereKey($validated['order_id'])->exists();

            abort_unless($owns, 403);
        }

        $ticket = $this->tickets->open(
            $request->user(),
            $validated['subject'],
            $validated['body'],
            $validated['order_id'] ?? null,
        );

        return response()->json($ticket, 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorizeOwner($request, $ticket);

        return response()->json($ticket->load('messages'));
    }

    public function reply(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorizeOwner($request, $ticket);

        $validated = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $message = $this->tickets->reply($ticket, $request->user(), $validated['body'], false);

        return response()->json($message, 201);
    }

    private function authorizeOwner(Request $request, SupportTicket $ticket): void
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);
    }
}
