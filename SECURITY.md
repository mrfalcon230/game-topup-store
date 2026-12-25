# Security policy

## Reporting a vulnerability

Write to the address in `config/security.php` (`SECURITY_CONTACT`), or open a
private security advisory on GitHub. Please do not open a public issue for a
vulnerability that could take money or data from a running shop.

What helps:

- the version or commit you tested,
- what you did, step by step, and what you expected instead,
- a request/response capture or a screenshot.

You will get an answer within a few days. There is no bug bounty; there is
credit in the advisory if you want it.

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
