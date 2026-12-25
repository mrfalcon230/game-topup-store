# Notifications

The shop can send its own alerts to a Telegram chat. Nothing is required: with
no token the panel shows "not tested" and no message is sent.

## Set it up

1. Talk to **@BotFather** on Telegram, create a bot, copy the token.
2. Send the bot one message, then open
   `https://api.telegram.org/bot<TOKEN>/getUpdates` and read `chat.id`.
3. In the panel: **Settings → Notifications**. Paste the token and the chat id,
   choose the message types, and switch notifications on.
4. Press **Send a test message**. If it does not arrive, the panel shows why
   in the attempt log.

## What is stored

`telegram_settings.bot_token` and `chat_id` use Laravel's `encrypted` cast, so
they are ciphertext in the database. The panel only ever renders a mask
(`••••1234`); an empty field on save keeps the stored value.

## The switches

- **Enable notifications** is the master switch. While it is off nothing is sent,
  whatever the type.
- Each type has its own checkbox. "All" selects or clears them all; when only
  some are on it shows the mixed state.

Types: `order_new`, `payment_confirmed`, `topup_processing`, `topup_shipped`,
`topup_failed`, `refund`, `low_stock`, `receipt_waiting`.

## Delivery

Sending happens in `SendTelegramMessage` (queued, three tries, backoff 5s/30s),
so a slow or blocked Telegram never holds up a checkout, a webhook or a panel
page. `TelegramService` catches every failure, records it in
`notification_attempts`, and returns false — the caller carries on.

The panel lists the last twenty attempts with time, type, result and error.

## Webhook

`POST /api/v1/webhooks/telegram` is the receiving URL. Register or delete it
from the panel. Requests must carry
`X-Telegram-Bot-Api-Secret-Token` equal to `sha256(bot_token)`; anything else is
refused with 403. The shop's bot only sends, so an accepted update changes
nothing.
