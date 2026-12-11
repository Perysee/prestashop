# Perysee for PrestaShop

The PrestaShop module of [Perysee](https://perysee.com), privacy-friendly web analytics. PrestaShop 8 and 9
(Classic and Hummingbird themes).

- The tracker on every page, with the settings of the site in Perysee (mode, consent, automatic tracking), read
  from the instance: nothing to copy but its address and the site identifier.
- Addresses and ranges not counted (your office, your connection).
- 404 pages are reported when the site tracks them.
- Sales: `purchase` with the amount, `add_to_cart`, `begin_checkout`.

## Installation

1. Download `perysee.zip` from the [latest release](https://github.com/Perysee/prestashop/releases/latest), upload it in Modules > Module Manager, then Configure.
2. The address of Perysee and the site identifier (the `data-site` value of the snippet).
3. Save, then **Check the connection**. The tracker is added once Perysee has answered; the settings of the site
   are read again once a day, when the back office is opened.

## Events

| Event | When | Value | Properties |
| --- | --- | --- | --- |
| `purchase` | order confirmation page | total paid, taxes included | `items`, `payment` (payment module), `product` (the line that weighs most) |
| `add_to_cart` | a product added (page or AJAX button); sent on the next page | price × quantity | `product`, `quantity` |
| `begin_checkout` | checkout page | cart total | `items` |

The `id` of a purchase is the order reference, nine random letters in PrestaShop: a reloaded confirmation page
counts once and nobody can guess a future one. No name, e-mail address nor postal address leaves the shop. An order
of several products is classed under its main line. Amounts are sent in the currency of the order: the
configuration warns when the currency of the shop differs from the one of the site in Perysee.

Employees signed in to the back office cannot be recognised on the pages of the shop (the back office cookie is
limited to its folder): exclude their addresses instead.

## Release

Push a tag `vX.Y.Z` matching `$this->version` in `perysee.php`: the release workflow builds `perysee.zip` (`bin/package.sh`) and publishes it with its SHA-256.

## Development

```sh
composer install && composer test
ADMIN_PASSWORD=… podman compose up -d     # PrestaShop 8 on :8082 and 9 on :8083 (or docker compose)
podman exec perysee-ps_ps8_1 php bin/console prestashop:module install perysee
```

## Licence

Academic Free License 3.0 (AFL-3.0).
