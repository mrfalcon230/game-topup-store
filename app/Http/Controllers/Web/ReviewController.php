<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->reviews->submit(
                $request->user(),
                $product,
                (int) $validated['rating'],
                $validated['body'] ?? null,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->validator->errors())->withInput();
        }

        return back()->with('status', 'شكراً! تقييمك هيظهر بعد المراجعة.');
    }
}
