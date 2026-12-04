# Jale

Quotes and CoDi payments for independent tradespeople in Mexico: mechanics, carpenters, cleaners, plumbers and electricians.

A worker builds a quote on their phone and sends the link by WhatsApp. The client, with no account and nothing to install, accepts it, pays a deposit with CoDi and later pays the balance. Both keep a receipt.

> **Jale is not a marketplace, and money never goes through it.** Each worker connects their own [Pey](https://pey.mx) account, so every charge lands directly in that worker's account. Jale is an independent project: it is not an official Pey or Banco de México product.

Built for Hackatón México 2026 with Laravel 13, Blade, Alpine.js and Tailwind CSS, on [`dev1/pey-laravel`](https://github.com/DEV1-Softworks/pey-laravel) and [`dev1/pey-php-sdk`](https://github.com/DEV1-Softworks/pey-php-sdk).

## Status

Work in progress. What works today:

- A worker registers, verifies their email and fills in their trade, zone, phone and public link.
- Each worker has a public page at `/t/{slug}` where anyone can ask for a quote. The worker gets an email and sees the request in the app.
- A worker builds a quote with labor and materials, a deposit percentage and a validity date, and sends its link by WhatsApp. Totals are computed on the server in centavos.
- The client opens the link at `/q/{token}` with no account, sees the quote and accepts it with their name, phone and consent. The worker sees when it was opened and accepted. An unknown token, or a quote that was never sent, answers 404.
- Once a quote is accepted, both sides have a receipt at `/r/{token}`: the agreement, the payments with their Pey transaction ids, and what is left to pay. It has its own token, shows no phone number and gives no way to act on the quote, so it can be passed on. The worker can send it by WhatsApp.
- A worker connects their own Pey account in "Cobros con CoDi": API key, webhook secret and CLABE. The key is tried on a read-only call to Pey before anything is stored; the three values are encrypted in the database and never shown again, only their last 4 characters. There is no platform account: `PEY_API_KEY` is not used and `PEY_ALLOWED_CLABES` stays empty.
- Once a quote is accepted, the client asks for the deposit on the same page: a CoDi notification on their phone, a QR code or a payment link. The charge is created with that worker's own Pey key, once: a repeated request gets the charge that already exists, and a request with no answer from Pey is never sent again. The page counts down the time to pay and refreshes itself. When the work is done the worker asks for the balance, which the client pays the same way.
- Pey tells each worker's own address, `/webhooks/pey/{worker}`, when a charge is paid. The signature is checked with that worker's secret before the body is read, and each webhook is handled once. The webhook is never proof: Jale asks Pey's API for the transaction with that worker's key, and marks the charge paid only when Pey says it is paid, it is the transaction of that charge, and the amount without tip matches to the centavo. Then the quote moves on, the timeline records it, and the worker gets an email and a badge in the app. Another amount is flagged for the worker and never moves the quote.
- Every minute the scheduler checks with Pey the charges that are about to expire or already have (`php artisan jale:reconcile-payments`), with each worker's own key and only by reading. A payment whose webhook never arrived is found and confirmed the same way as one that did. A charge nobody paid becomes "vencido" a minute after its time, once Pey has answered that nobody paid it; while Pey cannot be asked it stays pending. A charge Pey never answered for is looked for among the worker's latest transactions by the reference it was sent with, and it expires after about ten minutes if it is not there: only then can the client ask for another. A payment that Pey reports after a charge expired still counts.
- With `PEY_MODE=fake` the whole app runs without Pey and without money: see "Try the whole flow without Pey" below.
- A worker can install Jale on their phone from the browser. Without a connection it shows a page that says so; it never keeps a quote, a payment status or a signed-in page on the phone.
- Security headers with a Content Security Policy that allows no inline code and no `eval`, rate limits on the public pages, and a privacy notice at `/privacidad`.

## Quick start

You need Docker with Compose, and `make`.

```bash
git clone git@github.com:DEV1-Softworks/jale-web.git
cd jale-web
make up
```

`make up` builds the image, installs the PHP and Node dependencies, builds the assets, creates `.env` from `.env.example`, runs the migrations and starts every service.

| Service | Address |
|---|---|
| Jale | http://localhost:8000 |
| Mailpit (every email the app sends) | http://localhost:8025 |
| PostgreSQL | `localhost:5432`, database `jale`, user `jale` |

If a port is taken, change `APP_PORT`, `MAILPIT_PORT` or `DB_FORWARD_PORT` in `.env` and run `make up` again.

## Try the whole flow without Pey

Pey has no sandbox: with the real Pey every charge is real money. To try or show Jale without any, set `PEY_MODE=fake` in `.env` and run `make up` again. Each worker then gets a made-up Pey account that lives in the cache and is shared by the web server, the queue worker, the scheduler and the commands. Every page says "Modo de prueba", and the mode is refused in production.

```bash
make sh
php artisan jale:demo-seed            # a demo worker and a quote that is already sent; prints the links and a password
# open the quote's link, accept it and ask for the deposit
php artisan jale:simulate-payment     # the client "pays" the latest pending charge
```

- `jale:demo-seed` creates the worker once, with a random password it prints that one time, and adds a sample quote on every run. In fake mode the worker gets a made-up Pey account; with the real Pey it connects none, and you connect one in "Cobros con CoDi". `--phone=` sets the phone of the worker and the client; the default is not a real number.
- `jale:simulate-payment {payment?}` marks a charge paid at the made-up Pey, signs the webhook Pey would send with the SDK's signer and that worker's secret, and posts it to the worker's own address. From there the app does what it always does: it checks the signature, asks Pey for the transaction and makes the one transition. `--twice` delivers the webhook twice, which still makes one transition. `--url=` posts it somewhere else.
- Only what Pey would answer is made up. Charges are still created once, confirmed before they count, expired by the scheduler and found again when a webhook is lost.

The made-up accounts are the Pey SDK's own `FakePeyClient`, saved between processes with its `snapshot()`. They hold the charges, with the phone each one was sent to, and no key or secret. `php artisan cache:clear` forgets them.

## Everyday commands

| Command | What it does |
|---|---|
| `make up` / `make down` | Start or stop everything. Data is kept. |
| `make test` | Run the tests (Pest) against PostgreSQL. |
| `make lint` / `make lint-fix` | Check or fix the code style (Pint). |
| `make analyse` | Static analysis (Larastan, level 9, no baseline). |
| `make check` | Lint, analyse and test: what CI runs. |
| `make sh` | Open a shell in the app container. |
| `make logs` | Follow the logs of every service. |
| `make fresh` | Drop every table, migrate and seed. Local data is lost. |
| `make help` | List every target. |

Run Composer, Artisan and npm through `make sh`, so they use the container's PHP 8.4 and Node 22.

### Without Docker

With PHP 8.4 or later (extensions `fileinfo`, `intl`, `mbstring`, `pdo_sqlite`, `sockets`), Composer and Node 22:

```bash
composer install
cp .env.example .env && php artisan key:generate
npm ci && npm run build
composer check
```

`composer check` runs Pint, Larastan and the tests on an in-memory SQLite database. PostgreSQL and Redis are only exercised in Docker and in CI.

### Browser tests

`tests/Browser` drives the pages in a real Chromium on a phone 360 px wide: a client accepting a quote, the quote editor, the menu and dialogs, the service worker and the offline page, and the height of every button and field. They are not part of `composer check` or `make test`, because they need a browser:

```bash
npm run build
npx playwright install chromium   # once
composer test:browser
```

CI runs them on every pull request, in the `browser` job. A failed test leaves a screenshot in `tests/Browser/Screenshots`.

## Deploying

Production is one server with Docker Compose and automatic HTTPS: `make deploy DEPLOY_HOST=user@server`. [docs/deploy.md](docs/deploy.md) covers the first deploy, the `.env` file, backups and restoring one.

## Money

Every amount is an integer number of centavos, from the form to the database to Pey. `App\Support\Money` is the only place that turns centavos into text and back, and it never uses a float. Views print amounts with `@money($centavos)`.

## Contributing

`master` is production and `develop` is the integration branch; there is no `main`. Work happens on `feature/<name>` branches with one pull request each, targeting `develop`. See [CLAUDE.md](CLAUDE.md) and [.claude/rules/](.claude/rules/) for the project's rules on security, payments, the front end and testing.
