# Architecture

Jale is one Laravel application that renders its pages on the server. There is no single-page app, no API for other clients and no mobile app: a worker and their client both use a web page on a phone.

This document explains how the application is put together and why. [security.md](security.md) covers the security rules, [components.md](components.md) lists what Jale is built on, and [deploy.md](deploy.md) covers production.

## The idea that shapes everything

**Money never goes through Jale.** Each worker connects their own [Pey](https://pey.mx) account. Every charge is created with that worker's API key and lands in that worker's bank account. Jale has no Pey account of its own, takes no commission and pays nobody out.

Three things follow from this:

- Every call to Pey needs to know which worker it is for. One class, `App\Pey\WorkerPey`, hands out a Pey client for a worker, and a test fails if any other code in `app/` reaches Pey another way.
- Each worker has their own webhook address and their own webhook secret.
- Pey has no sandbox and no idempotency keys. A request to `api.pey.mx` moves real money, and a repeated POST is a second charge. Most of the payment code exists to send each charge exactly once and to count each payment exactly once.

## The pieces

| Piece | What it is |
| --- | --- |
| Web | Laravel 13 on PHP 8.4, served by FrankenPHP (Caddy). Blade views, Alpine.js for small behaviour, Tailwind CSS. |
| Database | PostgreSQL 17. |
| Redis | Cache, sessions, queues and locks. It runs with `noeviction`, because webhook ids and idempotency records must not be dropped. |
| Queue worker | Sends email, asks Pey about a payment a webhook reported, and checks pending charges. |
| Scheduler | Runs `jale:reconcile-payments` every minute. |
| Pey | Reached through `dev1/pey-laravel`, which is built on `dev1/pey-php-sdk`. |

In development and in production these run as Docker Compose services (`compose.yaml` and `compose.prod.yaml`). Development adds Mailpit, which catches every email.

## Pages and who opens them

| Address | Who | What it does |
| --- | --- | --- |
| `/t/{slug}` | Anyone | A worker's public page, with a form to ask for a quote. |
| `/q/{token}` | The client | The quote. The client accepts it and pays here. |
| `/r/{token}` | Anyone with the link | The receipt. It has its own token, shows no phone number, and nothing on it can change the quote. |
| `/privacidad` | Anyone | The privacy notice. |
| `/webhooks/pey/{worker}` | Pey | One address per worker, where Pey reports a paid charge. |
| `/dashboard`, `/quotes`, `/leads`, `/settings/pey`, `/profile` | The signed-in worker | Quotes, requests, the Pey connection and the profile. |

Clients never get an account. The quote and receipt tokens are ULIDs, which cannot be guessed. An unknown token answers 404, and so does a quote that was never sent. The public pages are rate-limited by IP address.

## Shape of the code

The code follows Laravel's conventions and adds little on top.

- **Controllers are thin.** A controller validates with a form request, authorizes with a policy, calls one action and returns a view or a redirect.
- **Actions hold the logic.** Each class in `app/Actions/` has one public method, `handle()`. Controllers, queued jobs and commands all call the same actions, so a payment is confirmed by the same code whether a webhook or the scheduler found it.
- **Enums name every closed set**: the trade, the quote status, the payment status, method and kind.
- **Policies deny with 404.** A worker who asks for another worker's quote gets the same answer as for one that does not exist.
- **Jobs and events carry ids only**, never a model that holds a secret and never a credential.

| Folder | Contents |
| --- | --- |
| `app/Actions/` | One class per thing that can happen: `CreateQuote`, `AcceptQuote`, `RequestPayment`, `SendPaymentToPey`, `ConfirmPayment`, `ReconcilePayment`, `ConnectPeyAccount` and others. |
| `app/Models/` | `User` (the worker), `Lead`, `Quote`, `QuoteItem`, `QuoteEvent`, `Payment`, `PeyConnection`. |
| `app/Pey/` | `WorkerPey`, the one door to Pey; `WorkerCredentialsResolver`, which tells the Pey packages whose key to use; `Fake/`, the made-up Pey accounts of fake mode. |
| `app/Jobs/`, `app/Listeners/` | Queued work: confirming a payment, checking a pending charge, sending email. |
| `app/Support/` | `Money`, `Phone`, `LocalTime`, `QrImage`. |
| `app/Console/Commands/` | `jale:reconcile-payments`, `jale:simulate-payment`, `jale:demo-seed`. |

## Data

| Table | What it holds |
| --- | --- |
| `users` | Workers: name, email, phone, trade, zone, the slug of their public page, and a ULID used as their public identifier. |
| `leads` | A request for a quote from a worker's public page: name, phone and message. |
| `quotes` | The quote: client name and phone, totals in centavos, the status, the token of its public page and the token of its receipt, and the name and phone the client typed when accepting. |
| `quote_items` | Labor and materials: quantity and unit price in centavos. |
| `quote_events` | The timeline of a quote. Rows are only ever added. |
| `payments` | One row per charge: kind (deposit or balance), attempt number, method, amount in centavos, status and the ids Pey gave it. |
| `pey_connections` | One row per worker: the API key, the webhook secret and the CLABE, each encrypted, with the last 4 characters of the key and the CLABE kept apart for display. |

Money is stored as an integer number of centavos in `bigInteger` columns. `App\Support\Money` is the only code that turns centavos into text and back, and it never uses a float. The server computes every total; the quote editor shows a total while the worker types, but that number is never saved.

Timestamps are stored in UTC and shown in the time of central Mexico.

## Life of a quote

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> sent: worker sends the link
    sent --> accepted: client accepts
    accepted --> deposit_paid: deposit confirmed with Pey
    deposit_paid --> balance_requested: worker asks for the balance
    balance_requested --> paid: balance confirmed with Pey
    draft --> cancelled
    sent --> cancelled
    accepted --> cancelled
    paid --> [*]
    cancelled --> [*]
```

A worker can edit a quote until the client accepts it, and can cancel it until money has been paid on it. A sent quote can no longer be accepted after its validity date.

Only a confirmation with Pey moves a quote to `deposit_paid` or `paid`. Each move happens inside a database transaction, with the quote and the payment locked, and the code checks the state again once it holds the lock.

## Life of a charge

A charge is a row in `payments`. It is `pending` until it becomes `paid`, `expired`, `failed` or `amount_mismatch`.

### Creating it

The client taps a button on `/q/{token}` and chooses only the method. The amount comes from the quote, never from the request.

1. `RequestPayment` creates the row, or returns the charge that is already open. A unique key on `(quote_id, kind, attempt)` means two taps at the same moment cannot create two rows.
2. `SendPaymentToPey` claims the row with one `UPDATE` that only one process can win. Only the winner sends.
3. The request goes through the SDK's `IdempotentRequests`, keyed by the row, as a second guard.
4. The request names no bank account. The charge goes to the account of the key that signed it.

There are three methods:

| Method | When | Time to pay |
| --- | --- | --- |
| CoDi notification to the client's phone (`push`) | The default on a phone. | 6 minutes |
| CoDi QR code (`qr`) | The default on a desktop: the client scans it with their bank's app. | 6 minutes |
| Payment link (`link`) | The fallback. | Offered for 30 minutes |

A payment link never expires at Pey and cannot be cancelled, so a link can still be paid after Jale stops offering it. That payment is still found and counted.

**A POST to Pey is never sent again**, by the code, by the queue or by hand. If Pey refuses the request, the charge fails and the client can ask again. If no answer comes back, the outcome is unknown: the charge may exist, and a notification may already be on the client's phone. The charge then stays pending and marked, and nobody can ask for a new one until the reconciler has settled it.

### Confirming it

```mermaid
sequenceDiagram
    participant Bank as Client's bank app
    participant Pey
    participant Jale
    participant Queue as Queue worker
    Bank->>Pey: client approves the charge
    Pey->>Jale: POST to that worker's webhook address
    Jale->>Jale: verify the signature with that worker's secret
    Jale->>Jale: skip if this webhook-id was seen before
    Jale->>Queue: queue the transaction id
    Jale-->>Pey: 200
    Queue->>Pey: GET the transaction, with that worker's key
    Pey-->>Queue: status, payable id, base amount
    Queue->>Queue: lock, check again, mark paid, advance the quote
```

A webhook is a notification, not proof. The only thing Jale takes from it is which transaction to ask about.

1. The bridge verifies the signature on the raw body with that worker's secret before anything parses it. An unknown worker answers 404 and a bad signature answers 400.
2. Each `webhook-id` is handled once per worker.
3. A queued job asks Pey for the transaction with that worker's key. The job holds ids, not the webhook's payload.
4. `ConfirmPayment` marks the charge paid only when Pey says the transaction is `PAID`, it belongs to that very charge, and its base amount equals the charge's amount to the centavo. The base amount leaves out tip and fee.
5. The charge is looked up among that worker's quotes only, so one worker's webhook cannot touch another worker's payment.
6. The change runs once: in a transaction, under a row lock, with a unique index on the Pey transaction id.

A payment of another amount sets `amount_mismatch` and tells the worker. It never advances the quote.

When a charge is paid, the quote moves on, the timeline records it, and the worker gets an email and a badge in the app. The client's page asks for the status every 4 seconds while a charge is waiting, and stops when the charge reaches a final state or the tab is hidden.

### When the webhook never arrives

Every minute the scheduler runs `jale:reconcile-payments`. It queues a check for each pending charge that is within three minutes of its time, or past it. The check only reads from Pey, with that worker's key.

- A payment it finds is confirmed by the same `ConfirmPayment` as one a webhook reported.
- A charge nobody paid becomes `expired` one minute after its time, and only once Pey has answered that nobody paid it. While Pey cannot be asked, the charge stays pending.
- A charge whose request never got an answer is looked for among the worker's latest transactions, by a reference Jale sent with it. If it is not there after about ten minutes, it expires, and the client can ask for another.
- If Pey rejects the worker's key, the connection is marked as rejected and the worker's home page says that Pey no longer accepts the key.

## Connecting a Pey account

A worker types their API key, webhook secret and CLABE in "Cobros con CoDi". Before anything is stored, the key is tried on one read-only call to Pey. The three values are then encrypted in the worker's `pey_connections` row and never shown again: the page shows "conectada ✓" and the last 4 characters.

The worker copies their webhook address, `/webhooks/pey/{worker}`, into their Pey account.

## Fake mode

Pey has no sandbox, so `PEY_MODE=fake` lets the whole application run without Pey and without money. `WorkerPey` then returns a made-up account for each worker instead of a real client.

The made-up account is the SDK's own `FakePeyClient`. `App\Pey\Fake\FakePeyAccounts` keeps one per worker in the cache, using the fake's `snapshot()` and `fromSnapshot()` under a lock, so the web server, the queue worker, the scheduler and the commands all see the same charges.

Only Pey's answers are made up. Charges are still created once, webhooks are still signed and verified, payments are still confirmed before they count, and the scheduler still expires what nobody paid. `jale:simulate-payment` plays the client's bank: it marks a charge paid at the made-up Pey, signs the webhook with the SDK's signer and posts it to the worker's address.

Fake mode refuses to start in production, every page says "Modo de prueba", and a `PEY_MODE` that is neither `live` nor `fake` stops the application.

## Front end

The people who use Jale have low-end Android phones and slow connections, so pages are built for a screen 360 px wide.

- Pages are Blade views rendered on the server. Alpine.js adds toggles, the quote editor, the countdown and the polling of a payment's status.
- The built JavaScript stays under 50 KB gzipped. CI measures it and fails above that.
- Nothing loads from another origin: no web font, no CDN, no analytics. The Content Security Policy allows no inline script and no `eval`, which is why the Alpine CSP build is used.
- A worker can install Jale from the browser. The service worker stores one page, shown when there is no connection. It never stores a quote, a payment status or a signed-in page.

## Tests and CI

Tests are written with Pest. Feature tests go through HTTP as a worker or a client would. Browser tests drive a real Chromium at 360 px wide. No test reaches Pey: every test starts on the packages' fake.

For payments, the tests count the calls to Pey. A double submit, a repeated job and a repeated webhook must each produce one charge and one transition.

CI runs eight jobs on every pull request:

| Job | What it checks |
| --- | --- |
| Tests | Pest on PostgreSQL, and the JavaScript budget. |
| Browser tests | The pages in Chromium on a phone-sized screen. |
| Larastan | Static analysis at level 9. A baseline or an ignored error fails the job. |
| Pint | Code style. |
| Dependency audit | `composer audit` and `npm audit`. |
| gitleaks | Secrets in the full git history. |
| Docker Compose | `make up` and `make test` from a clean checkout. |
| Production image | Builds the production image, starts the production stack, and makes a backup and restores it. |
