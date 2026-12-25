<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * Puts a message into the same `@error` bag a validated form uses, for the
 * pages that answer with a rendered view instead of a redirect.
 *
 * The rate limiters used to answer 302 back to the form. That reads fine in a
 * browser and is invisible to a monitor, which looks for 429 — so a flood of
 * contact messages looked exactly like a quiet day.
 */
trait FlashErrors
{
    protected function flashError(Request $request, string $key, string $message): ViewErrorBag
    {
        $errors = $request->session()->get('errors');

        if (! $errors instanceof ViewErrorBag) {
            $errors = new ViewErrorBag;
        }

        $errors = $errors->put('default', new MessageBag([$key => [$message]]));
        $request->session()->flash('errors', $errors);

        // Keep what the sender typed: the page comes back, and it should not
        // come back empty.
        $request->session()->flash('_old_input', $request->except(['_token', 'password', 'password_confirmation']));

        // The view shares its error bag once, when the middleware runs, so a
        // bag flashed afterwards has to be handed to the view directly or the
        // page renders as if nothing happened.
        return $errors;
    }
}
