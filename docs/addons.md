# Addons

An addon is a folder of PHP that hangs extra behaviour on the store without
touching the store's own code. It is switched on and off from the database, and
when it is off none of its code is loaded.

## Read this first

An addon runs as ordinary PHP inside this application. It has the same access as
the store itself: the database, the `.env` file, every order, every payment
credential, the filesystem. There is no sandbox and no permission check at run
time.

That is why installing one is an act of trust, not a feature toggle:

- Install addons you wrote, or ones you have read.
- The `permissions` field in the manifest is a label for the person clicking
  enable. It does not restrict anything.
- The installer checks the archive for the obvious traps (paths that climb out
  of the folder, links, executables, oversized uploads). It cannot tell whether
  the PHP inside is friendly.

## Layout

```
addons/example-badge/
  addon.json
  src/Provider.php
  README.md
```

The folder name is the slug. `addons/example-badge` holds the addon whose
manifest says `"slug": "example-badge"`.

Only `src/` may hold PHP. A file ending in `.php` anywhere else in the archive is
refused, because a stray file at the addon root is one web-server misconfiguration
away from being reachable.

## addon.json

| Field | Required | Notes |
| --- | --- | --- |
| `name` | yes | What the panel shows. Up to 120 characters. |
| `slug` | yes | Lower-case letters, digits and single dashes: `^[a-z0-9]+(-[a-z0-9]+)*$`. Becomes the folder name. |
| `version` | yes | `1.0.0` style. |
| `author` | no | Shown in the panel. |
| `description` | no | One line, or a map of language code to line: `{"en": "...", "ar": "..."}`. The panel shows the reader's language and falls back to English. |
| `requires` | yes | The oldest store version this addon runs on. Compared against `config('addons.store_version')`. |
| `provides` | no | The hooks the addon uses. Every name must be a real hook, so a typo fails at install time instead of quietly never running. |
| `permissions` | no | Any of `network`, `filesystem`, `database`, `mail`, `queue`, `cache`. Informational. |
| `autoload` | no | Namespace prefix to folder. Defaults to `{"Addons\\<StudlySlug>\\": "src"}`. |

```json
{
    "name": "Example Badge",
    "slug": "example-badge",
    "version": "1.0.0",
    "author": "Topup",
    "description": {
        "en": "Puts a badge on a discounted product card.",
        "ar": "بيحط شارة على كارت المنتج اللي عليه خصم."
    },
    "requires": "1.0.0",
    "provides": ["storefront.head", "product.price"],
    "permissions": [],
    "autoload": {"Addons\\ExampleBadge\\": "src"}
}
```

The provider class is fixed: `Addons\<StudlySlug>\Provider`, in
`src/Provider.php`. It must extend `App\Addons\AddonProvider` and implement
`register()`.

```php
<?php

namespace Addons\ExampleBadge;

use App\Addons\AddonProvider;
use App\Addons\HookRegistry;
use App\Addons\Hooks;

class Provider extends AddonProvider
{
    public function register(HookRegistry $hooks): void
    {
        $hooks->on(Hooks::PRODUCT_PRICE, [$this, 'price'], Hooks::DEFAULT_PRIORITY);
        $hooks->on(Hooks::STOREFRONT_HEAD, [$this, 'head'], Hooks::LATE);
    }

    public function price(array $price): array
    {
        if (($price['compare_at_minor'] ?? 0) > ($price['minor'] ?? 0)) {
            $price['badge'] = 'Sale';
        }

        return $price;
    }

    public function head(array $head): array
    {
        $head[] = '<style>.addon-badge{background:#16a34a;color:#fff}</style>';

        return $head;
    }
}
```

`register()` is called once, only while the addon is enabled. It is the only
place to attach listeners; there is no second lifecycle method.

## Hooks

Every hook is a filter. A listener receives the current value and a context
array, and returns the value the caller should see. Returning `null` means "no
opinion" and leaves the value as the previous listener left it.

| Hook | Fires | Value | Context |
| --- | --- | --- | --- |
| `product.price` | while a product card or product page works out its price | `array{minor, currency, compare_at_minor, badge}` | `product` |
| `checkout.before` | after the cart is validated, before the order row is written | list of item lines (`product_id`, `quantity`, `player_id`) | `request`, `user` |
| `checkout.after` | right after the order is stored | `App\Models\Order` | `request` |
| `order.paid` | when a payment is confirmed, before fulfilment | `App\Models\Order` | `payment` |
| `order.fulfilled` | when the order is marked delivered | `App\Models\Order` | `codes` |
| `admin.menu` | while the admin sidebar is built | list of groups, each with `title` and `items` | `user` |
| `storefront.head` | inside `<head>` of every storefront page | list of HTML strings | `request` |
| `storefront.footer` | just before `</body>` | list of HTML strings | `request` |
| `payment.gateways` | while the checkout collects the methods it can offer | `key => label` | `order` |
| `supplier.drivers` | while the supplier sync resolves a driver | `key => class` | none |
| `theme.tokens` | after the theme file is linked, before `</head>` | CSS text | `theme` |
| `product.tabs` | while a product page builds its tab strip | list of `{id, label, html}` | `product` |

### Order

Listeners run by priority, lowest first, and two listeners on the same priority
run in the order their addons were loaded. `Hooks::EARLY` is 5,
`Hooks::DEFAULT_PRIORITY` is 10 and `Hooks::LATE` is 50.

A hook runs its listeners once per call. If a listener fires the same hook again
- an addon that renders a card from inside a page hook, say - the nested call
gets its value back untouched instead of running everything a second time.

Registering the same callback twice on the same hook is one listener, not two.

### Where each hook is fired

`order.paid` and `order.fulfilled` are already connected to the store's events,
so an addon listening to them needs nothing else.

The rest are fired by the screen that owns the value. These are the call sites,
for whoever is wiring a new one:

```blade
{{-- resources/views/layouts/store.blade.php, inside <head> --}}
{!! app(\App\Addons\AddonManager::class)->render('storefront.head', ['request' => request()]) !!}
```

```blade
{{-- resources/views/components/price.blade.php, before the amount is printed --}}
@php
    $price = app(\App\Addons\AddonManager::class)->apply('product.price', [
        'minor' => (int) $minor,
        'currency' => $source->value,
        'compare_at_minor' => null,
        'badge' => null,
    ], ['product' => $product ?? null]);
@endphp
{{ $price['badge_html'] ?? '' }}
```

```php
// app/Payments/PaymentGatewayManager::available()
$available = app(\App\Addons\AddonManager::class)->apply('payment.gateways', $available);
```

```blade
{{-- resources/views/partials/theme-tokens.blade.php, after the theme stylesheet --}}
{!! app(\App\Addons\AddonManager::class)->apply('theme.tokens', '') !!}
```

`theme.tokens` is a string, not a map: the listener gets the CSS collected so far
and returns it with its own rules added. The block is printed after the theme
file, so a rule here wins on equal specificity without editing the theme.

`Addons::apply(...)` is the same call through the facade, which is shorter
inside a Blade file: `\Addons::render('storefront.head')`.

## On and off

The switch is the `addons` table. Nothing about an addon lives in `.env`, so the
panel can change it without a deploy.

- Installed addons start **off**.
- Off means off: no autoloader is registered for the addon, its provider is never
  built, and `class_exists()` on its classes returns false.
- Turning one on takes effect on the next request. Turning it off takes effect
  immediately, including for the request that flipped it.

### When an addon throws

A listener that throws does not reach the page, the checkout or the webhook. The
exception is logged with the addon's slug, the store carries on with the value it
already had, and the failure is counted on the row. After
`config('addons.failures_before_disable')` failures - three by default - the
addon switches itself off and its listeners are removed from the running process.

The count resets when someone enables the addon again.

## Installing from a zip

`App\Addons\AddonInstaller` is the service the admin upload screen calls. It does
not care where the zip came from.

```php
$installer = app(\App\Addons\AddonInstaller::class);

$addon = $installer->install('/tmp/example-badge.zip');   // installed, switched off
$installer->enable('example-badge');
$installer->disable('example-badge');
$installer->remove('example-badge');                      // files and row
$installer->list();                                       // every installed addon
```

`install()` takes a second argument, `replace: true`, to overwrite an addon that
is already there. Without it a second upload of the same slug is refused.

What the installer refuses:

| Check | Limit |
| --- | --- |
| Archive size | 20 MB |
| Unpacked size | 60 MB |
| Entries | 2000 |
| Paths | absolute, containing `..`, containing a null byte, or malformed |
| Links | any symbolic link |
| PHP outside `src/` | refused |
| `.phar`, `.sh`, `.exe`, `.so`, `.dll`, `.bat`, `.cmd`, `.pl`, `.py`, `.rb`, `.jar` and friends | refused |
| `.htaccess`, `.user.ini` | refused |
| Manifest | required fields, slug shape, hook names, store version |

The order matters: the archive is read entry by entry and every path is checked
before a single byte is written, the files land in `addons/.tmp/<random>`, the
manifest is read from that copy, the provider file is read as text to confirm the
class and namespace, and only then does the folder get renamed to
`addons/<slug>`. Nothing from the archive is included or executed during any of
that. A failed install leaves nothing behind.

`addons/.tmp` and `addons/.trash` are working folders; each carries a
`.gitignore` so a replaced copy does not show up in the repository.

## Writing one

1. Copy `addons/example-badge` to `addons/my-thing`, change the slug, the name
   and the namespace in both `addon.json` and `src/Provider.php`.
2. Attach listeners in `register()` for the hooks in the table above.
3. Try it with the folder in place: enable it, look at the page, then disable it
   and look again. The difference should be exactly your addon.
4. Zip the folder - `addons/my-thing` at the root of the zip, or a single folder
   containing it - and install it from the panel.

## Things that will bite

- A storefront page served from the catalog cache keeps the markup it was cached
  with. The middleware that prints `storefront.head` runs after the cache, so a
  switch takes effect on the next request; the cached copy is fine, an addon that
  changed what a cached page *contained* is not.
- The addon's code is loaded per process. A queue worker keeps its copy until it
  restarts, the same as the web process.
- Hook names and their value shapes are part of this store's contract. Raise
  `config('addons.store_version')` when one changes, so an addon that needs the
  old shape is refused at install instead of failing at run time.
