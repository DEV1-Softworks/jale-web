# Jale

Quotes and CoDi payments for independent tradespeople in Mexico: mechanics, carpenters, cleaners, plumbers and electricians.

A worker builds a quote on their phone and sends the link by WhatsApp. The client, with no account and nothing to install, accepts it, pays a deposit with CoDi and later pays the balance. Both keep a receipt.

> **Jale is not a marketplace, and money never goes through it.** Each worker connects their own [Pey](https://pey.mx) account, so every charge lands directly in that worker's account. Jale is an independent project: it is not an official Pey or Banco de México product.

Built for Hackatón México 2026 with Laravel 13, Blade, Alpine.js and Tailwind CSS, on two packages of our own: [`dev1/pey-laravel`](https://github.com/DEV1-Softworks/pey-laravel) and [`dev1/pey-php-sdk`](https://github.com/DEV1-Softworks/pey-php-sdk).

## The problem

A plumber or a mechanic who works on their own usually quotes by voice or in a WhatsApp message, and asks for a deposit in cash or by bank transfer before buying materials.

- The quote is a chat message. Nobody can tell later what was agreed, or for how much.
- For a transfer, the worker dictates an 18-digit CLABE, the client types it into their bank's app, and the worker waits for a screenshot to believe it.
- Cash means that somebody has to travel before the work can start.
- Neither side keeps a receipt.

CoDi, Banco de México's payment scheme, solves the payment itself: the client approves a charge in their own bank's app, with no card and no account number to type, and the money arrives in seconds. But a worker cannot create a CoDi charge from a chat. Jale puts the quote, the charge and the receipt behind one link.

## How it works

| 1. The worker writes the quote | 2. The client opens the link | 3. The client pays the deposit |
| :---: | :---: | :---: |
| <img src="docs/screenshots/jale-1-worker-quote.png" width="220" alt="The quote editor on a phone: client, items, deposit percentage and totals"> | <img src="docs/screenshots/jale-2-client-quote.png" width="220" alt="The quote as the client sees it, with the form to accept it"> | <img src="docs/screenshots/jale-3-paying.png" width="220" alt="The accepted quote with a CoDi charge waiting and a countdown"> |

| 4. The deposit is confirmed | 5. Both keep the receipt | 6. The worker sees every step |
| :---: | :---: | :---: |
| <img src="docs/screenshots/jale-4-deposit-paid.png" width="220" alt="The client's page after the deposit was paid"> | <img src="docs/screenshots/jale-5-receipt.png" width="220" alt="The receipt with both payments and their Pey transaction ids"> | <img src="docs/screenshots/jale-6-worker-timeline.png" width="220" alt="The worker's view of a paid quote, with its timeline"> |

The screenshots were taken on a screen 360 px wide in fake mode, which is why each one carries the yellow "Modo de prueba" notice.

1. **The worker writes a quote** with labor and materials, a deposit percentage and a validity date, and taps "Enviar por WhatsApp". The server computes every total in centavos.
2. **The client opens the link.** They have no account and install nothing. They see what is included and what it costs, and accept with their name and phone.
3. **The client pays the deposit with CoDi**: a notification on their phone, a QR code, or a payment link as a fallback. The page counts down the time to pay and refreshes itself.
4. **Jale confirms the payment with Pey** and the quote moves to "Anticipo pagado". The worker gets an email and a badge in the app.
5. **Both keep a receipt** at its own link, with the agreement, the payments and their Pey transaction ids. It shows no phone number, so it can be passed on.
6. **The worker sees every step** on the quote's timeline. When the work is done they ask for the balance, and the client pays it the same way from the same link.

A worker also gets a public page, `/t/{slug}`, where anyone can ask them for a quote.

## How CoDi and Pey are used

[Pey](https://pey.mx) is the service that creates the CoDi charges. Jale talks to its API through our two packages.

- **Each worker connects their own Pey account**, with their API key, webhook secret and CLABE. The three are encrypted in the database and never shown again. Jale has no Pey account of its own, takes no commission and pays nobody out.
- **A charge is created with that worker's key**, so the money goes from the client's bank to the worker's bank. Jale only asks for the charge and later reads its status.
- **Three ways to pay**: a CoDi notification sent to the client's phone, a CoDi QR code to scan with a bank's app, and a Pey payment link.
- **Each charge is sent once.** Pey has no sandbox and no idempotency keys, so a repeated request would be a second charge. A request that gets no answer is never sent again: Jale asks Pey what happened instead.
- **A webhook is never proof of payment.** Pey calls each worker's own address when a charge is paid. Jale verifies the signature with that worker's secret and then asks Pey's API for the transaction. The charge counts as paid only when Pey says it is paid, it is the transaction of that charge, and the amount matches to the centavo.
- **Lost webhooks are recovered.** Every minute, Jale checks with Pey the charges that are about to expire, and expires the ones nobody paid.

[docs/architecture.md](docs/architecture.md) describes all of this in detail.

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

## Documentation

| Document | What it covers |
| --- | --- |
| [docs/architecture.md](docs/architecture.md) | How the application is put together, and the life of a quote and of a charge. |
| [docs/security.md](docs/security.md) | What is protected, how, which tests check it, and the known limits. |
| [docs/components.md](docs/components.md) | Our own Pey packages and every third-party component, with versions and licences. |
| [docs/deploy.md](docs/deploy.md) | Production: the first deploy, the `.env` file, backups and restoring one. |
| `/privacidad` | The privacy notice, in the app: what is stored, what for, and how to ask for deletion. |

## Status

The whole flow works in fake mode, from a new quote to a receipt paid in full, and CI proves `make up && make test` from a clean checkout on every pull request.

Still to do before `v0.1.0`:

- Jale is not deployed yet. The production image and stack run in CI, but the first deploy to a real server has not happened.
- No real CoDi payment has been made yet. Everything is tested against the Pey packages' fake, because every request to the real Pey moves money.
- A worker cannot yet act on a payment of the wrong amount from the app. It is flagged and never counts as paid.

## Money

Every amount is an integer number of centavos, from the form to the database to Pey. `App\Support\Money` is the only place that turns centavos into text and back, and it never uses a float. Views print amounts with `@money($centavos)`.

## Contributing

`master` is production and `develop` is the integration branch; there is no `main`. Work happens on `feature/<name>` branches with one pull request each, targeting `develop`. See [CLAUDE.md](CLAUDE.md) and [.claude/rules/](.claude/rules/) for the project's rules on security, payments, the front end and testing.
