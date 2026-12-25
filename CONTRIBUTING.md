# Contributing

Bug reports and pull requests are welcome.

## Getting a dev environment

```bash
cp .env.example .env
docker compose up
```

The store boots with `fakegateway`, a `log` mailer and `manual` provider
drivers, so nothing needs an API key. If you are not using Docker, run MySQL 8
yourself and `php artisan migrate --seed`.

## Before you open a pull request

```bash
php artisan test          # the suite runs against MySQL, not SQLite
./vendor/bin/pint --test  # style
```

- Add a test for anything that could take money, send mail, or change a price.
  A test that only asserts a page returns 200 is not a test of the feature.
- Keep comments about *why*. The code already says what it does.
- Arabic is the product language. New user-facing strings go through the same
  tone as the rest of the interface, not machine translation.

## Commit messages

One line, imperative, then a short paragraph on the reason when it is not
obvious. `fix: cart accepted a quantity the checkout refuses` beats `updates`.
