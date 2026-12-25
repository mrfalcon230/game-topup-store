<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Who is making the current request, captured once, at the start of it.
 *
 * Why this exists instead of calling auth()->id() at the point of the write:
 * the auth manager resolves a guard, and a guard holds the Request it was built
 * with. Code that writes an audit row outside the request cycle — a queue
 * worker, a console command, or a second simulated request in a test — therefore
 * reads the *previous* request's user, or nobody at all. That is how a wallet
 * change made by a job ends up attributed to a shopper who was browsing at the
 * time.
 *
 * So: one capture per request, from the live request; everything else reads the
 * captured value. No request, no actor — which is the honest answer for a job,
 * and the row says so instead of naming the wrong person.
 */
final class AuditContext
{
    public ?int $userId = null;

    public ?string $ip = null;

    public ?string $userAgent = null;

    /** True once a request has filled this in, so a job can be told apart. */
    public bool $captured = false;

    public function capture(Request $request): void
    {
        $this->captured = true;
        $this->userId = $request->user()?->getKey();
        $this->ip = $request->ip();
        $this->userAgent = mb_substr((string) $request->userAgent(), 0, 250);
    }

    /**
     * Who to record as the actor.
     *
     * Inside a request this is the captured user. Outside one — a console
     * command, or a test that acts as a user and then writes a row — there is no
     * request to capture, and the auth manager's answer is the only one there
     * is. The fallback runs only when nothing was ever captured, so a real
     * request never reads a guard that belongs to a different one.
     */
    public function actorId(): ?int
    {
        if ($this->captured) {
            return $this->userId;
        }

        // Resolving a guard here would be a bug, not a shortcut: outside a
        // request the auth manager builds one around whatever request the
        // container still holds, and caches it. The next real request then
        // reuses that guard and answers with the previous caller — one audit
        // row written from a console command was enough to make an API request
        // read someone else's order. So: only ask a guard that already exists.
        return Auth::hasResolvedGuards() ? Auth::guard()->id() : null;
    }

    /** For a job or a command that acts on purpose: "the system did this". */
    public static function system(): self
    {
        return new self();
    }
}
