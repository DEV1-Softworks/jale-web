# Jale: quotes and CoDi payments for independent tradespeople

A tool for workers (mechanics, carpenters, cleaners, plumbers, electricians). **It is not a marketplace.** A worker builds a quote on their phone and sends the link by WhatsApp. The client, with no account and no install, accepts it, pays a deposit with CoDi and later pays the balance. Both keep a receipt.

**Money never goes through us.** Each worker connects their own Pey account, so every charge is created with that worker's API key and lands in that worker's account. Never add a platform account, a commission or payouts. Never present Jale as an official Pey or Banco de México product; copy may say "cobra con CoDi".

Laravel 13, PHP 8.4, Blade + Alpine + Tailwind 3 (no SPA), PostgreSQL, Redis, Pest 5. Pey goes through `dev1/pey-laravel` on `dev1/pey-php-sdk`. UI copy is Spanish (es_MX); code, comments, commits and docs are English.

Detailed rules live in `.claude/rules/`: `laravel.md`, `frontend-blade-alpine.md`, `payments-and-pey.md`, `security.md`, `testing.md`. Machine-specific notes go in `CLAUDE.local.md` (gitignored).

## Make targets

Everything runs in Docker Compose (app, queue, scheduler, postgres, redis, mailpit).

- `make up`: build, install, build assets, migrate and start. App on http://localhost:8000, Mailpit on :8025.
- `make test`: Pest against PostgreSQL (`jale_test`).
- `make lint` / `make lint-fix`: Pint, with `declare(strict_types=1)` everywhere.
- `make analyse`: Larastan level 9. Never add a baseline, `ignoreErrors` or `@phpstan-ignore`.
- `make check`: lint, analyse and test, as CI does.
- `make sh`, `make logs`, `make fresh`, `make down`, `make help`.

Without Docker, `composer check` runs the same three on SQLite.

## Security (short form; full rules in `.claude/rules/security.md`)

1. Pey API keys and webhook secrets are encrypted at rest and never shown again, logged, queued, put in events or exceptions, or returned in a response.
2. Never retry a POST to Pey. Never mark a payment paid from a webhook alone: confirm with the API using that worker's client, and match ids and amount.
3. Verify every webhook signature before parsing, and deduplicate by `webhook-id`.
4. Every worker resource has a policy. Public pages use unguessable tokens, are rate-limited, and answer 404 (never 403) for unknown tokens.
5. Mask phone numbers in logs and in any UI the client did not type themselves. A worker's CLABE lives only in the database, encrypted, never in `.env` or config, and is masked everywhere else.
6. Money is integer centavos end to end (`App\Support\Money`). No floats.
7. `.env*` is gitignored (except `.env.example`); gitleaks runs in CI.

## Git workflow

- `master` is production; `develop` is the integration branch. **Never create or use a branch named `main`.**
- Branch `feature/<name>` from the latest `develop`. One PR per feature, targeting `develop`, never stacked.
- Conventional Commits: small, one logical change each, no WIP commits.
- The PR body lists changes, tests, anything left out, and any proposed change to `dev1/pey-laravel`.
- Self-merge only when CI is fully green. **Wait for human review on `pey-connection`, `payments` and `webhooks-and-confirmation`.**
- Release: `release/x.y.z` into `master`, back-merge into `develop`, tag `vx.y.z`.
- If `gh` is not authenticated or there is no remote, print the PR title and body instead.
