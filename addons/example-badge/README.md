# Example Badge

A small addon that shows the shape of one: a manifest, a provider, and two
hooks.

## What it does

When a product is on offer (`compare_at_minor` above `minor`), the product card
gets a green "Sale" badge next to the price. The stylesheet for that badge rides
along in the page head.

## Hooks

| Hook | What it adds |
| --- | --- |
| `product.price` | `badge` and `badge_html` on the price array when the product is discounted |
| `storefront.head` | the `.addon-badge` rule |
| `theme.tokens` | `--addon-badge-bg` as a theme token, so a theme can recolour the badge |

## Turning it on

It ships disabled, like every addon:

```php
app(\App\Addons\AddonInstaller::class)->enable('example-badge');
```

Off again:

```php
app(\App\Addons\AddonInstaller::class)->disable('example-badge');
```

## Using it as a starting point

Copy the folder, change `slug`, `name` and the namespace in `addon.json`, then
install it as a zip from the panel. The full contract is in `docs/addons.md`.
