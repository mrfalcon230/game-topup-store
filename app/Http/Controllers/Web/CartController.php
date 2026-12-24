<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class CartController extends Controller
{
    /**
     * The cart itself lives in the browser (localStorage) so a visitor can shop
     * before signing in; this page only renders the shell.
     */
    public function index(): View
    {
        return view('store.cart');
    }
}
