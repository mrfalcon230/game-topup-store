<?php

declare(strict_types=1);

namespace PlayerVerify\Contracts;

/**
 * Public contract for player-ID verification.
 *
 * verify() always returns an array with these keys:
 *   found     bool     true only when a provider returned a real nickname
 *   nickname  ?string  the in-game name, or null
 *   region    ?string  two-letter country/region when the provider reports it
 *   provider  ?string  which provider produced the answer
 *   code      string   SUCCESS | NOT_FOUND | UNVERIFIED | RATE_LIMITED | BLOCKED | INVALID_INPUT | ALL_PROVIDERS_FAILED
 *   message   string   human readable, safe to show next to the form
 *   cached    bool
 *   attempts  array    per-provider diagnostics (never shown to the customer)
 */
interface PlayerIdVerifier
{
    public function verify(string $game, string $playerId): array;
}
