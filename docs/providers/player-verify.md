# Player-ID verification

Some products are topped up by the buyer's player ID rather than a code. The ID
is what a stranger's account gets credited to if it is wrong, so the cart has a
"Check the ID" button.

## What it needs

Nothing, by default. `PLAYER_VERIFY_DRIVER=manual` means "we cannot check this
now": the ID is stored, the order is marked unverified, and a person looks at it
before the top-up. The buyer sees "we will check before fulfilling", never a refusal.

With a provider:

```dotenv
PLAYER_VERIFY_DRIVER=shop2game,codashop
PLAYER_VERIFY_TIMEOUT=6
PLAYER_VERIFY_CACHE_TTL=600
PLAYER_VERIFY_KEY=            # for keyed providers (evogamestore, gameidchecker)
PLAYER_VERIFY_URL=
```

## The rule that matters

**A provider that is unsure must never say "account not found".** Only a provider
whose `trustsNegative()` is true can produce a NOT_FOUND. Everything else —
rate limit, captcha, 403, timeout — becomes `UNVERIFIED`, and the order still
goes through.

The official sources (Garena shop2game, Midasbuy) answer from a real browser
only; from a server they return DataDome 403 and risk-verify 1101. That is why
the default is `manual` and why the code is written to work when the answer is
"we do not know".

## What to check before you switch the driver

Verify one real player ID, then try an ID that does not exist, then try a request
while the provider is unreachable. The third one matters most: an unknown answer
must never block a purchase, and the order waits for a human instead.
