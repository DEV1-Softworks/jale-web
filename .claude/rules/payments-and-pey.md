# Payments and Pey

Pey has **no sandbox and no idempotency keys**: every request to `api.pey.mx` moves real money, and a repeated POST creates a second charge. Read `dev1/pey-php-sdk`'s `docs/` before changing anything here.

## Whose money

- Each worker connects **their own** Pey account. A charge is always created with that worker's client and lands in that worker's account.
- There is no platform Pey account, no commission and no payout. Hackathon rules forbid concentrating payments or charging to an account that does not belong to the credential holder.
- Each worker's CLABE is stored in the database, encrypted, on their `pey_connections` row. It is never a setting: `PEY_ALLOWED_CLABES` stays empty, and a CLABE allowlist, where a worker's client needs one, is built from that worker's row only.
- No request sends a `bankAccountId` taken from request input, so no client can register or redirect to another bank account.
- The demo worker uses this project's own Pey key, which no other project shares.

## Packages, not re-implementations

- Clients, validation, retries, signature checks, idempotency decisions and DTOs belong to `dev1/pey-php-sdk`; Laravel wiring belongs to `dev1/pey-laravel`. If the app needs something they lack, stop and propose a change in that repo.
- Never hand-roll a signature check. Never use anything the packages mark `@internal`.
- Reach a worker's Pey account through `App\Pey\WorkerPey` (`client()` and `idempotent()`), never through `Pey::forTenant()` or `Pey::idempotentFor()` directly: it is what makes fake mode work, and a test refuses the facade anywhere else in `app/`.
- v0.1.0 of the bridge is single-tenant. Per-worker clients and per-worker webhook secrets are being added there; do not build them in the app without the maintainer's approval.

## Creating a charge

- Amounts are integer centavos; build Pey amounts with `Amount::fromCentavos()`.
- `payments` has a unique key `(quote_id, kind, attempt)`. A repeated request returns the existing payment; it never sends again.
- Send through the SDK's `IdempotentRequests` as a second guard. **Never retry a POST to Pey**, in code, in a queue (`tries` must not resend it) or by hand.
- A POST that fails without an answer has an unknown outcome: the charge may exist, and a push may already be on the client's phone. Keep the payment pending, reconcile after it expires, and only then allow a new attempt.
- Methods: `push` by default on phones, `qr` on desktop, `link` as fallback. Expiration is at least 360 seconds.
- Payment links have no expiration at Pey, cannot be cancelled and also accept cards. Expiring one locally does not stop it from being paid.

## Confirming a payment

- A webhook is a notification, not proof. **Never mark a payment paid from the payload alone.**
- Confirm with `transactions()->get()` on **that worker's** client: status `PAID`, the expected payable type and id, and `amountBreakdown->base` equal to the payment's centavos. `amount` includes tip and fee; do not compare it.
- Look the payment up among that worker's quotes only, so one worker's webhook can never touch another's payment.
- An amount that does not match sets `amount_mismatch` and alerts the worker. It never advances the quote.
- The transition runs once: in a transaction, under a row lock, re-checking the state, with a unique index on the Pey transaction id.

## Webhooks

- One endpoint per worker: `/webhooks/pey/{worker_ulid}`, verified with that worker's secret before the body is parsed, deduplicated per worker by `webhook-id`, excluded from CSRF explicitly.
- Unknown worker: 404. Bad signature: 400. Listeners are queued and idempotent.
- A reconciler re-checks payments still pending near expiry, for webhooks that never arrive.

## Fake mode and tests

- Tests never reach Pey: use `Pey::fake()` and the SDK's `WebhookSigner`.
- `PEY_MODE=fake` runs the whole app on the fake. `jale:simulate-payment` signs with the SDK's signer and posts to the local endpoint.
- Fake mode is built in the app on the packages' public API only (the maintainer decided on 2026-12-04 that no bridge release will add it): `App\Pey\Fake\FakePeyAccounts` keeps one `FakePeyClient` per worker in the cache with `snapshot()` and `fromSnapshot()`, under a lock. It is refused in production, and any `PEY_MODE` other than `live` or `fake` stops the app.
- Try the real API only with amounts of a peso or two.
