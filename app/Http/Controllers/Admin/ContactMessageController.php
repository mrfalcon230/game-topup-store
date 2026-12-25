<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The contact form's inbox. Answering a message marks it answered, and
 * deleting it removes the row.
 */
class ContactMessageController extends Controller
{
    public function index(Request $request): View
    {
        $filter = (string) $request->query('status', '');

        $messages = ContactMessage::query()
            ->when($filter === 'new', fn ($query) => $query->where('status', ContactMessage::STATUS_NEW))
            ->when($filter === 'answered', fn ($query) => $query->where('status', ContactMessage::STATUS_ANSWERED))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.messages.index', [
            'messages' => $messages,
            'filter' => $filter,
            'newCount' => ContactMessage::query()->where('status', ContactMessage::STATUS_NEW)->count(),
        ]);
    }

    public function update(Request $request, ContactMessage $message): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:new,answered'],
        ]);

        $message->update([
            'status' => $data['status'],
            'answered_at' => $data['status'] === ContactMessage::STATUS_ANSWERED ? now() : null,
        ]);

        return back()->with('status', 'الرسالة اتحدّثت.');
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $message->delete();

        return back()->with('status', 'الرسالة اتمسحت.');
    }
}
