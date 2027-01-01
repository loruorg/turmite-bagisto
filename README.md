# Turmite for Bagisto

Accept Bitcoin, Monero, USDT, USDC and other coins in Bagisto through your own [Turmite](https://turmite.com) server. Turmite is a free, open source crypto payment gateway that you host yourself.

The customer selects "Crypto" at checkout and pays on the invoice page of your server. Turmite sends signed payment updates (IPN) to the shop, and the package makes the invoice of the order.

The package holds no keys and no funds. It sends requests only to your Turmite server, and it has no tracking.

## Requirements

- Bagisto 2.5
- PHP 8.4 or later
- A Turmite server, an API key and the IPN secret of a Turmite project

## Install

```sh
composer require turmite/bagisto-payment
php artisan migrate
php artisan optimize:clear
```

Then open Configure > Sales > Payment Methods in the admin area, turn on Turmite and fill in the settings.

## Settings

| Setting | Value |
|---|---|
| Title, Description | The texts at checkout, for each channel and language |
| Turmite URL | The site URL of your Turmite server, for example `https://pay.example.com`. It can have a path |
| API key | An API key of your project. It starts with `tm_` |
| IPN secret | The IPN secret of the same project |

Customers see the payment method when the URL, the key and the secret are set. Each channel can have its own settings.

The IPN URL is `https://shop.example.com/turmite/ipn`. Your Turmite server must be able to reach it.

## Order status

| Turmite status | Bagisto order |
|---|---|
| Order placed, no payment yet | Pending Payment |
| `waiting`, `confirming`, `confirmed` | No change |
| `partially_paid` | Pending Payment, with a comment |
| `finished` | The order gets a paid invoice and a transaction with the Turmite payment ID. The status is Processing, or Completed when nothing must be shipped |
| `expired` | Canceled. The products go back to the stock |
| `refunded` | Closed, with a refund of all items |

A payment that does not agree with the order (amount, currency or invoice) does not change the order. The order gets a comment. The order page in the admin area shows each payment update.

The [documentation](https://turmite.com/docs/bagisto/) has the details and help for problems.

## Test

Connect the shop to a Turmite server with `TURMITE_MODE=testnet` and pay an order with testnet coins. To run the tests of the package, see [AGENTS.md](AGENTS.md).

## License

[MIT](LICENSE). The source of the server is in [turmitehq/turmite](https://github.com/turmitehq/turmite).
