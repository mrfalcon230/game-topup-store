<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The Arabic / English switch. It remembers the choice and returns where it was. */
final class LocaleController extends Controller
{
    public function update(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetLocale::SUPPORTED, true), 404);

        $request->session()->put('locale', $locale);

        if ($request->user() !== null) {
            $request->user()->forceFill(['locale' => $locale])->save();
        }

        // Back to the page they were reading, never to the home page.
        return redirect()->to($this->safeBack($request));
    }

    private function safeBack(Request $request): string
    {
        $back = (string) $request->headers->get('referer', '');

        // Same host only: a referer from another site would turn this into an
        // open redirect.
        return $back !== '' && str_starts_with($back, (string) config('app.url'))
            ? $back
            : route('store.index');
    }
}
