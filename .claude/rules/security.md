# Security

These rules are not negotiable. A change that cannot keep one of them stops and asks.

## 1. Pey credentials

- A worker's API key and webhook secret are stored with Laravel's `encrypted` cast and are `hidden` on the model.
- After saving they are never displayed again: the UI shows "conectada ✓" and the last 4 characters of the key.
- They never appear in logs, queued job payloads, events, exceptions, validation error flashes, or any response. Add both field names to the exception handler's `dontFlash` list.
- In memory they travel inside the SDK's `Secret`, which prints as `[REDACTED]` and refuses to be serialized. Mark every parameter that receives one with `#[\SensitiveParameter]`.
- Tests assert each of these: the values are absent from the log, from serialized jobs and events, from responses and from the database in plain text.

## 2. Charges

- Never retry a POST to Pey.
- Never fulfil from a webhook payload alone. Confirm with the API and match ids and amount.

## 3. Webhooks

- Verify the signature on the raw body before anything parses it. Deduplicate by `webhook-id`.
- Webhook routes are excluded from CSRF explicitly, by route, never by a wildcard.

## 4. Authorization

- Every worker resource (quotes, items, payments, leads, the Pey connection) has a policy, and every controller action calls it. A worker can only ever see their own records: write a test that another worker gets 404.
- Public pages (`/q/{token}`, `/r/{token}`, `/t/{slug}`) use unguessable tokens, are rate-limited, and answer **404 for an unknown token, never 403**.
- Clients never get accounts.

## 5. Personal data

- Phone numbers are masked in logs and in any UI the viewer did not type themselves. Receipts never show a full phone number.
- A worker's own CLABE is stored in the database, on their `pey_connections` row, with the `encrypted` cast and `hidden` on the model. It never comes from `.env`, `config/` or any other setting: `PEY_ALLOWED_CLABES` stays empty.
- That column is the only place a full CLABE exists. Logs, responses, queued jobs, events, exceptions and validation flashes carry at most `Clabe::mask()` from the SDK (the last 4 digits), and after saving the UI shows only the masked form. Add the field name to `dontFlash`.
- Nobody else's CLABE is kept: the payer's CLABE that Pey returns with a transaction is never stored, logged or shown.
- Store only what the charge needs: from a client, the name and phone; from a worker, the CLABE of the account that receives their charges. The privacy notice at `/privacidad` says so and explains how to ask for deletion.

## 6. HTTP

- Security headers on every response: a Content Security Policy, HSTS in production, `frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, a strict `Referrer-Policy`.
- Cookies are `Secure` in production and `HttpOnly` always.
- CSRF protection on every form.
- Rate limits on sign-in, registration, the lead form, the public token pages and the Pey connection form.

## 7. Money

- Integer centavos end to end. No floats, no `decimal` casts, no arithmetic in JavaScript that is saved.

## 8. Secrets and supply chain

- `.env*` is gitignored; only `.env.example` is tracked, and it holds no real value.
- gitleaks scans the full history in CI. A fixture that looks like a secret is built at runtime or allowlisted in `.gitleaks.toml` by file **and** value.
- GitHub Actions are pinned to commit SHAs. `composer audit` and `npm audit` run in CI.
- `APP_DEBUG` is false in production: the debug page shows request input.
