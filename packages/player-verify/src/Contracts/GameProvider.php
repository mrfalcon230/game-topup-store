<?php

declare(strict_types=1);

namespace PlayerVerify\Contracts;

/**
 * One upstream source of nicknames (Garena shop2game, Codashop, Midasbuy, ...).
 *
 * lookup() must never throw. It returns:
 *   code      SUCCESS | NOT_FOUND | RATE_LIMITED | BLOCKED | PROVIDER_ERROR | NOT_CONFIGURED
 *   nickname  ?string
 *   region    ?string
 *   message   string
 *   meta      array   (http status, timing, raw bits for logs)
 */
interface GameProvider
{
    public function name(): string;

    /** @return string[] canonical game codes this provider can answer for */
    public function games(): array;

    public function lookup(string $game, string $playerId): array;

    /**
     * Whether a NOT_FOUND from this provider may be shown to the customer as
     * "this account does not exist".
     *
     * Keep this false for any source that has been observed returning an empty
     * nickname for accounts that do exist (aggregator APIs regularly do).
     * A false negative tells a paying customer their own account is fake.
     */
    public function trustsNegative(): bool;
}
