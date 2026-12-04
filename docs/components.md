# Components

This document lists what Jale is built on: the two packages DEV1 wrote for Pey, and every third-party component with its version and licence.

Versions are the ones locked on this branch, in `composer.lock`, `package-lock.json`, `docker/Dockerfile` and the Compose files. The licences of PHP and npm packages are read from those lock files. The licences of the services and base images are as each project publishes them.

## Jale itself

Jale's own code has no licence file yet, and `composer.json` declares it `proprietary`. Choosing a licence is an open decision for the maintainers.

## Our own packages

DEV1 Softworks wrote two packages for the Pey API. Jale is their first user.

| Package | Version | Licence | Repository |
| --- | --- | --- | --- |
| `dev1/pey-php-sdk` | 0.1.5 | MIT | [DEV1-Softworks/pey-php-sdk](https://github.com/DEV1-Softworks/pey-php-sdk) |
| `dev1/pey-laravel` | 0.1.2 | MIT | [DEV1-Softworks/pey-laravel](https://github.com/DEV1-Softworks/pey-laravel) |

### `dev1/pey-php-sdk`

A PHP client for the Pey API that does not depend on a framework. Jale uses it for:

- **Charges**: CoDi notifications to a phone, CoDi QR codes and payment links.
- **Transactions**: reading one transaction, and listing a worker's transactions.
- **Amounts**: `Amount::fromCentavos()`, so no float ever reaches Pey.
- **`IdempotentRequests`**: a guard that refuses to send the same charge twice, because Pey has no idempotency keys.
- **`Secret`**: a wrapper that prints as `[REDACTED]` and refuses to be serialized.
- **`Clabe`**: validation of a CLABE.
- **Webhook signatures**: verification, and `WebhookSigner` for tests and fake mode.
- **`FakePeyClient`**: a made-up Pey for tests, with `snapshot()` and `fromSnapshot()` to share it between processes. Jale's fake mode is built on it.

### `dev1/pey-laravel`

The Laravel bridge for the SDK. Jale uses it for:

- **One Pey client per worker**: `Pey::forTenant()` and `Pey::idempotentFor()`, fed by a resolver that Jale implements (`App\Pey\WorkerCredentialsResolver`). Jale calls them only from `App\Pey\WorkerPey`.
- **One webhook address per worker**: `Route::peyTenantWebhooks()` verifies each webhook with that worker's secret, removes duplicates by `webhook-id` and raises an event.
- **Testing**: `Pey::fake()` and the `InteractsWithPey` helpers.

Jale uses only the public API of both packages and nothing they mark `@internal`. It has no signature check, HTTP client or retry rule of its own for Pey.

## Runtime services and base images

| Component | Version | Used for | Licence |
| --- | --- | --- | --- |
| PHP | 8.4 | The language runtime. | PHP License 3.01 |
| FrankenPHP | 1.14.1 | The application server. It includes Caddy. | MIT |
| Caddy | bundled with FrankenPHP | The web server, and HTTPS certificates in production. | Apache-2.0 |
| PostgreSQL | 17.12 | The database. | PostgreSQL License |
| Redis | 7.4.12 | Cache, sessions, queues and locks. | RSALv2 or SSPLv1 |
| Mailpit | 1.34.1 | Catches email in development only. | MIT |
| Node.js | 22.23.5 | Builds the assets. It is not in the production image. | MIT |
| Composer | 2.11.3 | Installs the PHP packages at build time. | MIT |

Redis 7.4 is source-available, not open source: its licences allow running it unmodified as a cache and queue for an application, which is how Jale uses it. Jale does not offer Redis as a service to anyone.

The Docker images are built on Debian and Alpine Linux, whose packages carry their own licences.

## PHP packages

### Required directly

| Package | Version | Used for | Licence |
| --- | --- | --- | --- |
| `laravel/framework` | 13.45.0 | The framework. | MIT |
| `dev1/pey-laravel` | 0.1.2 | Pey, as described above. | MIT |
| `bacon/bacon-qr-code` | 3.1.1 | Draws the CoDi QR code on the server, so no script or image comes from another origin. | BSD-2-Clause |
| `laravel/tinker` | 3.2.0 | A console for maintenance. | MIT |

### Development only

These are not installed in the production image.

| Package | Version | Used for | Licence |
| --- | --- | --- | --- |
| `pestphp/pest` | 5.3.7 | Tests. | MIT |
| `pestphp/pest-plugin-laravel` | 5.0.1 | Tests. | MIT |
| `pestphp/pest-plugin-browser` | 5.2.0 | Browser tests. | MIT |
| `larastan/larastan` | 3.15.0 | Static analysis. | MIT |
| `laravel/pint` | 1.32.3 | Code style. | MIT |
| `laravel/breeze` | 2.4.2 | The starting point for sign-in and registration pages. | MIT |
| `laravel/pail` | 1.3.0 | Reads logs in development. | MIT |
| `laravel/pao` | 1.1.6 | Compact output from tests and tools. | MIT |
| `fakerphp/faker` | 1.24.1 | Made-up data in tests. | MIT |
| `mockery/mockery` | 1.6.15 | Test doubles. | BSD-3-Clause |
| `nunomaduro/collision` | 8.9.6 | Error output in the console. | MIT |

### Everything installed in production

The 83 packages in `composer.lock` that production installs, including the ones above and what they require. By licence: 73 MIT, 5 BSD-3-Clause, 2 BSD-2-Clause, 1 Apache-2.0, and 2 (`nette/schema` and `nette/utils`) offered under BSD-3-Clause, GPL-2.0-only or GPL-3.0-only, which Jale uses under BSD-3-Clause.

| Package | Version | Licence |
| --- | --- | --- |
| `bacon/bacon-qr-code` | 3.1.1 | BSD-2-Clause |
| `brick/math` | 1.0.0 | MIT |
| `carbonphp/carbon-doctrine-types` | 3.2.1 | MIT |
| `dasprid/enum` | 1.0.7 | BSD-2-Clause |
| `dev1/pey-laravel` | 0.1.2 | MIT |
| `dev1/pey-php-sdk` | 0.1.5 | MIT |
| `dflydev/dot-access-data` | 3.0.3 | MIT |
| `doctrine/inflector` | 2.1.1 | MIT |
| `doctrine/lexer` | 3.0.3 | MIT |
| `dragonmantank/cron-expression` | 3.6.1 | MIT |
| `egulias/email-validator` | 4.0.5 | MIT |
| `fruitcake/php-cors` | 1.4.0 | MIT |
| `graham-campbell/result-type` | 1.2.0 | MIT |
| `guzzlehttp/guzzle` | 8.6.2 | MIT |
| `guzzlehttp/promises` | 3.2.0 | MIT |
| `guzzlehttp/psr7` | 3.6.0 | MIT |
| `guzzlehttp/uri-template` | 2.0.1 | MIT |
| `laravel/framework` | 13.45.0 | MIT |
| `laravel/prompts` | 0.3.28 | MIT |
| `laravel/serializable-closure` | 2.2.0 | MIT |
| `laravel/tinker` | 3.2.0 | MIT |
| `league/commonmark` | 2.10.11 | BSD-3-Clause |
| `league/config` | 1.2.0 | BSD-3-Clause |
| `league/flysystem` | 3.36.0 | MIT |
| `league/flysystem-local` | 3.35.3 | MIT |
| `league/mime-type-detection` | 1.17.0 | MIT |
| `league/uri` | 7.10.1 | MIT |
| `league/uri-interfaces` | 7.10.1 | MIT |
| `monolog/monolog` | 3.13.0 | MIT |
| `nesbot/carbon` | 3.15.2 | MIT |
| `nette/schema` | 1.4.0 | BSD-3-Clause or GPL-2.0-only or GPL-3.0-only |
| `nette/utils` | 4.1.6 | BSD-3-Clause or GPL-2.0-only or GPL-3.0-only |
| `nikic/php-parser` | 5.10.0 | BSD-3-Clause |
| `nunomaduro/termwind` | 2.4.1 | MIT |
| `php-http/discovery` | 1.21.0 | MIT |
| `phpoption/phpoption` | 1.10.0 | Apache-2.0 |
| `psr/clock` | 1.0.0 | MIT |
| `psr/container` | 2.0.2 | MIT |
| `psr/event-dispatcher` | 1.0.0 | MIT |
| `psr/http-client` | 1.0.3 | MIT |
| `psr/http-factory` | 1.1.0 | MIT |
| `psr/http-message` | 2.0 | MIT |
| `psr/log` | 3.0.2 | MIT |
| `psr/simple-cache` | 3.0.0 | MIT |
| `psy/psysh` | 0.12.24 | MIT |
| `ramsey/collection` | 2.1.1 | MIT |
| `ramsey/uuid` | 4.10.0 | MIT |
| `standard-webhooks/standard-webhooks` | 1.4.0 | MIT |
| `symfony/clock` | 8.2.0 | MIT |
| `symfony/console` | 8.2.0 | MIT |
| `symfony/css-selector` | 8.2.0 | MIT |
| `symfony/deprecation-contracts` | 3.8.1 | MIT |
| `symfony/error-handler` | 8.2.0 | MIT |
| `symfony/event-dispatcher` | 8.2.0 | MIT |
| `symfony/event-dispatcher-contracts` | 3.8.1 | MIT |
| `symfony/finder` | 8.2.0 | MIT |
| `symfony/http-foundation` | 8.2.0 | MIT |
| `symfony/http-kernel` | 8.2.0 | MIT |
| `symfony/mailer` | 8.2.0 | MIT |
| `symfony/mime` | 8.2.0 | MIT |
| `symfony/polyfill-ctype` | 1.37.0 | MIT |
| `symfony/polyfill-deepclone` | 1.43.2 | MIT |
| `symfony/polyfill-intl-grapheme` | 1.43.3 | MIT |
| `symfony/polyfill-intl-idn` | 1.43.0 | MIT |
| `symfony/polyfill-intl-normalizer` | 1.43.0 | MIT |
| `symfony/polyfill-mbstring` | 1.43.3 | MIT |
| `symfony/polyfill-php80` | 1.43.0 | MIT |
| `symfony/polyfill-php82` | 1.43.0 | MIT |
| `symfony/polyfill-php84` | 1.43.0 | MIT |
| `symfony/polyfill-php85` | 1.44.0 | MIT |
| `symfony/polyfill-php86` | 1.43.0 | MIT |
| `symfony/polyfill-time` | 1.42.0 | MIT |
| `symfony/process` | 8.2.0 | MIT |
| `symfony/routing` | 8.2.0 | MIT |
| `symfony/service-contracts` | 3.8.1 | MIT |
| `symfony/string` | 8.2.0 | MIT |
| `symfony/translation` | 8.2.0 | MIT |
| `symfony/translation-contracts` | 3.8.1 | MIT |
| `symfony/uid` | 8.2.0 | MIT |
| `symfony/var-dumper` | 8.2.0 | MIT |
| `tijsverkoyen/css-to-inline-styles` | 2.4.0 | BSD-3-Clause |
| `vlucas/phpdotenv` | 5.8.1 | BSD-3-Clause |
| `voku/portable-ascii` | 2.1.1 | MIT |

## JavaScript and CSS packages

All of them are development dependencies: they build the assets, and none runs on the server.

| Package | Version | Used for | Licence |
| --- | --- | --- | --- |
| `@alpinejs/csp` | 3.17.6 | Alpine.js, in the build that works under a strict Content Security Policy. **It is bundled into the JavaScript the browser receives.** | MIT |
| `tailwindcss` | 3.4.19 | Generates the CSS. | MIT |
| `@tailwindcss/forms` | 0.5.11 | Form styles for Tailwind. | MIT |
| `vite` | 8.4.1 | Builds the assets. | MIT |
| `laravel-vite-plugin` | 3.2.1 | Connects Vite and Laravel. | MIT |
| `postcss` | 8.5.34 | Processes the CSS. | MIT |
| `autoprefixer` | 10.7.1 | Adds vendor prefixes to the CSS. | MIT |
| `concurrently` | 10.1.0 | Runs the development processes together. | MIT |
| `playwright` | 1.65.2 | Drives Chromium in the browser tests. | Apache-2.0 |

`package-lock.json` holds 186 packages in all, counting what these require. By licence: 151 MIT, 12 ISC, 12 MPL-2.0, 7 Apache-2.0, and one each under BSD-3-Clause, 0BSD, CC-BY-4.0 and MIT or CC0-1.0. They are build and test tools. The only third-party code that reaches a browser is Alpine.js and the CSS that Tailwind generates.

## Nothing from another origin

Jale's pages load no web font, no CDN script, no analytics and no third-party widget. The system font stack is the font. The Content Security Policy allows this origin only, and a test (`tests/Feature/HomeTest.php`) checks that pages refer to no font service or CDN.

## Checking this list

```bash
composer licenses --no-dev      # PHP packages installed in production
composer licenses               # with the development ones
composer show --direct          # what Jale requires directly
npm ls --all                    # every npm package
```

CI runs `composer audit` and `npm audit` on every pull request.
