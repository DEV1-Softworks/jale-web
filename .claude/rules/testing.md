# Testing

## Tools

- Pest 5. Feature tests in `tests/Feature` boot the app and use `RefreshDatabase`; unit tests in `tests/Unit` run without the framework.
- Browser tests use Pest's browser plugin (Playwright), falling back to Laravel Dusk if it is unavailable.
- `make test` runs on PostgreSQL in Docker, and so does CI. `composer test` on a machine without Docker runs on SQLite in memory. A test must pass on both, or be marked as PostgreSQL-only with the reason.

## What every feature tests

- The happy path, through HTTP, as a worker or a client would use it.
- Authorization: another worker gets 404 for a record that is not theirs (no IDOR), and a guest is sent to sign in.
- Validation, with the Spanish message the person sees.
- Unknown public tokens answer 404, and public pages are rate-limited.
- Money in centavos: assert exact integers, including rounding at half a centavo.

## Payments

- Tests never reach Pey. Use `Pey::fake()`, the fake's simulations and the SDK's `WebhookSigner`.
- Assert the count of calls to Pey: a double submit, a repeated job and a repeated webhook each produce **one** charge and **one** transition.
- Cover the bad paths: wrong signature, replayed webhook, amount mismatch, a webhook for another worker's payment, a POST with an unknown outcome, an expired payment paid late.
- Secret-leak tests: after the connect, charge and webhook flows, the API key and webhook secret are absent from the log, serialized jobs and events, responses and exception output.
- The same tests cover the worker's CLABE: the full 18 digits are absent from all of those and from the database in plain text, and the settings page shows only the masked form.

## Style

- Test names are sentences about behaviour: `it('answers 404 for an unknown token')`.
- Use datasets for tables of cases. Use factories with states (`->sent()`, `->depositPaid()`) rather than building rows by hand.
- Move time with `$this->travelTo()` and `$this->freezeTime()`; never `sleep()`.
- `Queue::fake()`, `Event::fake()` and `Mail::fake()` for what a test does not exercise; let the real listener run in the tests that cover a flow end to end.
- Tests pin their own configuration in `phpunit.xml`; they must not depend on a developer's `.env`.
- No skipped tests on `develop`. A test that cannot run says why in its name and is tracked in the PR body.
