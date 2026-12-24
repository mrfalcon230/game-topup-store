<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The owner's queue: nothing a customer writes reaches the product page until
 * it is approved here.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString() ?: Review::STATUS_PENDING;

        return view('admin.reviews', [
            'reviews' => Review::query()
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->with(['product', 'user'])
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'status' => $status,
            'pendingCount' => Review::query()->where('status', Review::STATUS_PENDING)->count(),
        ]);
    }

    public function approve(Review $review): RedirectResponse
    {
        $this->reviews->approve($review);

        return back()->with('status', 'التقييم اتنشر.');
    }

    public function reject(Review $review): RedirectResponse
    {
        $this->reviews->reject($review);

        return back()->with('status', 'التقييم اترفض.');
    }
}
