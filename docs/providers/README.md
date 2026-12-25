# Top-up providers

A provider is how the shop fulfils an order: it hands over a code, or tops up a
player's account by their ID. Every provider is a driver behind
`App\Payments\*` (codes) or `PlayerVerify\Contracts\GameProvider` (ID checks).

The shop ships with `manual`: the order is stored, flagged, and a person
finishes it. That is a real mode, not a stub — a small shop can run on it.

| Provider | What it needs | File |
| --- | --- | --- |
| `manual` | nothing | default, no file |
| `player-verify` chain | `PLAYER_VERIFY_DRIVER` | `docs/providers/player-verify.md` |
| Code suppliers | an API key per supplier | `docs/providers/code-suppliers.md` |

## Adding one

1. Implement the contract (`GameProvider` for an ID check, the code-delivery
   interface for a code supplier).
2. Never let it throw: return `NOT_CONFIGURED`, `PROVIDER_ERROR`,
   `RATE_LIMITED` or `BLOCKED` instead. A dead upstream must not break checkout.
3. Answer `trustsNegative()` honestly. If the provider ever returns an empty
   nickname for an account that exists, return `false` — otherwise a paying
   customer is told their own account is fake.
4. Add a file here with what it needs, how to set the key, and how to test it.
