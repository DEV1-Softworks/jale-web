# Security

This document describes what Jale protects, how, and which tests check it. The rules that contributors follow are in [.claude/rules/security.md](../.claude/rules/security.md) and [.claude/rules/payments-and-pey.md](../.claude/rules/payments-and-pey.md). [architecture.md](architecture.md) explains the payment flow these rules protect.

To report a problem, write to the address shown on the privacy notice at `/privacidad`. Please do not open a public issue for it.

## What is at stake

- **A worker's Pey API key.** Whoever holds it can create charges on that worker's account and read their transactions.
- **A worker's webhook secret.** Whoever holds it can sign a webhook that looks like it came from Pey.
- **A worker's CLABE**, the account number where their charges land.
- **Clients' names and phone numbers.**
- **The truth about who paid.** A quote must never show as paid when it was not, and a client must never be charged twice.

Jale holds no money. There is no platform account, so there is no balance to steal and no payout to redirect.

## 1. Pey credentials and the CLABE

- The API key, the webhook secret and the CLABE are stored on the worker's `pey_connections` row with Laravel's `encrypted` cast, and are hidden when the model is turned into an array or JSON. The encryption key is `APP_KEY`.
- After saving, they are never displayed again. The settings page shows "conectada ✓" and the last 4 characters of the key and of the CLABE.
- They never appear in logs, queued jobs, events, exceptions or responses. The three field names are in the exception handler's `dontFlash` list, so a failed form never sends them back.
- In memory, the key and the secret travel inside the SDK's `Secret`, which prints as `[REDACTED]` and refuses to be serialized. Parameters that receive one are marked `#[\SensitiveParameter]`, which keeps them out of stack traces.
- The CLABE lives only in the database. It is never read from `.env` or from configuration, and `PEY_ALLOWED_CLABES` stays empty.
- The payer's bank account, which Pey returns with a transaction, is never stored, logged or shown.

**Tests:** `tests/Feature/PeyConnectionTest.php` asserts that the three values are encrypted in the database, absent from every response, from the log, from serialized jobs and events and from the error page and its stack trace, and that the settings page shows only the masked form. The payment, webhook and fake-mode tests repeat the leak checks for their own flows.

## 2. Charges

Pey has no sandbox and no idempotency keys: a repeated POST creates a second charge.

- **A POST to Pey is never retried**, in code, by the queue or by hand.
- A charge is a database row before it is a request. A unique key on `(quote_id, kind, attempt)` and an atomic claim of the row mean that only one process sends it. The SDK's `IdempotentRequests` is a second guard.
- A POST that gets no answer has an unknown outcome. The charge stays pending until the reconciler has asked Pey about it, and no new charge can be requested before that.
- The amount comes from the quote on the server. The client's request carries the payment method and nothing else.
- No request names a bank account, so nobody can send a charge to an account other than the one that belongs to the worker's key.

**Tests:** `tests/Feature/PaymentTest.php` counts the calls to Pey: a repeated request gets the charge that exists and sends nothing, and the same charge is never sent a second time.

## 3. Confirming a payment

- **A webhook is never proof of payment.** Jale asks Pey's API for the transaction, with that worker's own key, and marks the charge paid only when the status is `PAID`, the transaction belongs to that charge, and the base amount matches to the centavo.
- A payment of another amount is flagged as `amount_mismatch` for the worker and never advances the quote.
- The charge is looked up among that worker's quotes only. A webhook sent to one worker's address cannot settle another worker's payment.
- The transition runs once: in a transaction, under a row lock, re-checking the state, with a unique index on the Pey transaction id.

**Tests:** `tests/Feature/PaymentConfirmationTest.php` and `tests/Feature/PaymentReconciliationTest.php` cover a replayed webhook, an amount mismatch, a webhook for another worker's payment, a lost webhook and an expired charge paid late.

## 4. Webhooks

- Each worker has their own address, `/webhooks/pey/{worker}`, and their own secret.
- The signature is verified on the raw body before anything parses it. The check is the Pey packages' own; Jale has no signature code.
- An unknown worker answers 404 and a bad signature answers 400.
- Each `webhook-id` is handled once per worker.
- The webhook route is excluded from CSRF by that route alone, never by a wildcard. It has no session and no cookie, and it is rate-limited.

## 5. Authorization

- Quotes, leads and the Pey connection each have a policy, and every controller action calls it. Payments and quote items are reached only through their quote.
- A worker who asks for another worker's record gets 404, the same answer as for a record that does not exist.
- The public pages (`/q/{token}`, `/r/{token}`, `/t/{slug}`) answer 404 for an unknown token, never 403. Quote and receipt tokens are ULIDs. A quote that was never sent does not exist for a client.
- The receipt has its own token, so a receipt that is passed on does not give access to the quote's page, where the client accepts and pays.
- Clients never get accounts.

## 6. Personal data

- Jale stores only what the charge needs: from a client, a name and a phone number; from a worker, their profile and the CLABE of the account that receives their charges.
- A phone number is masked wherever the viewer did not type it: `55 •••• ••78`. This covers the public pages, the worker's lists and timelines, emails and logs. A worker reaches a client with the WhatsApp and call buttons, which carry the number without displaying it, and sees it in the quote form, where they enter or correct it.
- A receipt never shows a phone number.
- The privacy notice at `/privacidad` says what is stored, what it is used for, who sees it and how to ask for deletion.
- No analytics, no tracking and no third-party script.

## 7. HTTP

Every response carries these headers, including errors and the health check:

| Header | Value |
| --- | --- |
| `Content-Security-Policy` | `default-src 'self'`, with no inline script, no inline style and no `eval`. The one other origin is `https://wa.me` in `form-action`, for "Enviar por WhatsApp". It ends with `frame-ancestors 'none'`. |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains`, in production over HTTPS. |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `same-origin` |
| `Cross-Origin-Opener-Policy` | `same-origin` |
| `Permissions-Policy` | Camera, microphone and location off. |

- The session cookie is `HttpOnly` always and `Secure` in production, with `SameSite=Lax`.
- Every form carries a CSRF token.
- `APP_DEBUG` is false in production, because the debug page shows request input.

Rate limits, by IP address unless noted:

| What | Limit |
| --- | --- |
| Public pages (`/q`, `/r`, `/t`) | 60 a minute |
| Asking a worker for a quote | 3 a minute to one worker, 20 an hour in all |
| Accepting a quote | 5 a minute on one quote, 30 an hour in all |
| Asking for a charge | 6 a minute on one quote, 40 an hour in all |
| Payment status polling | 90 a minute |
| Registration | 10 an hour |
| Sign-in | 5 failed attempts per email and address |
| Connecting a Pey account | 5 a minute and 20 an hour, per worker |
| Pey webhooks | 120 a minute per address and worker |

A quote also allows at most 10 charges of each kind, because anyone with the link can ask for one and each notification lands on the client's phone.

**Tests:** `tests/Feature/SecurityHeadersTest.php`, and `tests/Feature/HomeTest.php`, which checks that pages refer to no font service or CDN.

## 8. Money

Every amount is an integer number of centavos from the form to the database to Pey. There are no floats and no decimal columns, and no number computed in JavaScript is saved.

## 9. Secrets and the supply chain

- `.env*` files are gitignored. Only `.env.example` is tracked, and it holds no real value.
- gitleaks scans the full git history in CI.
- GitHub Actions are pinned to commit SHAs. `composer audit` and `npm audit` run in CI.
- Docker images are pinned to exact versions.

## 10. Fake mode

`PEY_MODE=fake` replaces Pey with made-up accounts so the flow can be tried without money. It refuses to start in production, and every page says "Modo de prueba: los cobros no son reales". A `PEY_MODE` that is neither `live` nor `fake` stops the application, so a typo cannot pass for either. Tests never reach Pey: every test starts on the packages' fake.

## Known limits

- **No real payment has been made yet.** Everything above is tested against the Pey packages' fake. How the real API behaves in a few cases, such as whether a pending notification appears in a worker's transaction list, is still unconfirmed.
- A worker cannot yet act on a payment flagged as `amount_mismatch` from the app.
- A payment link that is paid after Jale stopped offering it is found by its webhook. If that webhook is also lost, the payment is not found.
- A client's request to delete their data arrives by email and is handled by hand.
- In fake mode, the made-up account keeps the phone number each notification was sent to, in the cache. `php artisan cache:clear` removes it.
- There is no two-factor sign-in for workers.
- The operational gaps of the production setup (backups kept on the same server, no outside monitoring) are listed in [deploy.md](deploy.md).
