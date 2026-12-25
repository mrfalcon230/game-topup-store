# Security policy

## Reporting a vulnerability

Write to the address set in `SECURITY_CONTACT` (read in `config/app.php` as
`app.security_contact`), or open a private security advisory on GitHub. Please do not open a public issue for a
vulnerability that could take money or data from a running shop.

What helps:

- the version or commit you tested,
- what you did, step by step, and what you expected instead,
- a request/response capture or a screenshot.

You will get an answer within a few days. There is no bug bounty; there is
credit in the advisory if you want it.

## The demo gateway

`fakegateway` exists so a fresh checkout can complete without a merchant
account. In production it is refused three times over: the app does not boot
with it as the active gateway, `isConfigured()` answers false, and
`parseWebhook()` rejects every event. It never signs with a value published in
this repository. `tests/Feature/PaymentGatewaySecurityTest.php` replays the
attack — a hand-signed webhook using the value from `.env.example` — and expects
a 404 with the order still pending.

## Dependencies

`composer audit` runs on every build and fails it when a published advisory
matches anything in `composer.lock`. The check is the source of truth: this
section is a note, not a promise.

At the time of writing the audit is clean. `nesbot/carbon` sits on 3.16.1,
which is the newest published release; no fixed version has been released for
the advisory that names older branches. Pinning an older release would ship
worse code, so the package stays where it is and the audit keeps watching.
Nothing here is a substitute for reading the advisory yourself before you
deploy.

## What is already covered

`docs/security-review.md` lists the checks that pass today, with the test that
pins each one: order IDOR, admin routes, admin API scope, webhook signature,
amount mismatch, concurrent purchase of the last code, SQL injection, XSS,
upload handling, coupon rules, and the Arabic error pages.

## Deploying safely

Read `docs/deployment.md` before you point a domain at this. The short version:
change `APP_KEY`, set a real `ADMIN_PASSWORD`, turn on a real payment gateway,
and never run `PAYMENT_PROVIDER=fakegateway` outside a demo — the app refuses to
boot with it in production.
