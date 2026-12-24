<?php

namespace App\Services;

use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SupportTicketService
{
    public function open(User $user, string $subject, string $body, ?int $orderId = null): SupportTicket
    {
        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'order_id' => $orderId,
            'subject' => $subject,
            'status' => SupportTicket::STATUS_OPEN,
            'last_reply_at' => now(),
        ]);

        $this->addMessage($ticket, $user, $body, false);

        return $ticket->load('messages');
    }

    public function reply(SupportTicket $ticket, User $author, string $body, bool $isStaff): SupportMessage
    {
        if (! $ticket->isOpen()) {
            throw ValidationException::withMessages(['body' => 'التذكرة دي مقفولة.']);
        }

        $message = $this->addMessage($ticket, $author, $body, $isStaff);

        $ticket->forceFill([
            'status' => $isStaff ? SupportTicket::STATUS_ANSWERED : SupportTicket::STATUS_OPEN,
            'last_reply_at' => now(),
        ])->save();

        return $message;
    }

    public function close(SupportTicket $ticket): SupportTicket
    {
        $ticket->forceFill([
            'status' => SupportTicket::STATUS_CLOSED,
            'closed_at' => now(),
        ])->save();

        return $ticket;
    }

    private function addMessage(SupportTicket $ticket, User $author, string $body, bool $isStaff): SupportMessage
    {
        return SupportMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $author->id,
            'is_staff' => $isStaff,
            'body' => $body,
        ]);
    }
}
