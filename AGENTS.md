# turmite/bagisto-payment

Composer package with a payment method for Bagisto 2.5. It places the order, sends the customer to an invoice of a Turmite server and
makes the Bagisto invoice when a signed IPN arrives. The API client and the signature check are in the package `turmite/sdk`.

- `src/TurmiteMethod.php` is the payment method that Bagisto shows at checkout. The settings are in `src/config/system.php`.
- `src/Payments/Checkout.php` places the order of a cart and makes the Turmite invoice. It cancels the order and gives the cart back when the
  customer returns without a payment.
- `src/Payments/Decision.php` decides what an IPN changes. It has no side effects, so `tests/Unit/DecisionTest.php` covers it.
- `src/Payments/OrderUpdater.php` applies the decision in one database transaction, with a lock on the order.
- Bagisto cannot invoice a canceled order. For a late payment, `reopen()` takes the products from the stock again first.
- The pages of Bagisto are Vue templates, so text in a view of the admin area needs `v-pre`.
- The IPN route is outside the `web` group: no session, no CSRF check.

## Test

- `composer install`, then `composer lint` and `composer test`
- `tests/phpstan.sh DIR`, where DIR has a Bagisto with this package and larastan. The CI job `analyse` has the commands.
- End to end, on a Linux host with Docker and Node. `SDK` is the folder of a checkout of turmitehq/turmite-php:

  ```sh
  cd tests/e2e
  npm install && npx playwright install chromium
  ./turmite-testbed up
  SDK=../../../turmite-php ./shop.sh up
  node run.mjs
  ./shop.sh down && ./turmite-testbed down
  ```

## Release

1. Push to `main` and wait for CI. A change of the tables needs a new migration.
2. `git tag v1.2.3 && git push origin v1.2.3`. Packagist reads the tag through its GitHub hook.
