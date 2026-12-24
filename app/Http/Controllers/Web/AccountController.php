<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        return view('store.account', [
            'user' => $request->user(),
            'orders' => $request->user()->orders()->with('items')->latest()->paginate(10),
        ]);
    }
}
