# Laravel

## Shape of the code

- Laravel 13 conventions first: routes in `routes/web.php`, form requests for validation, policies for authorization, Eloquent models, queued listeners, the scheduler in `routes/console.php`. Do not add a repository layer or a service container abstraction that Laravel already provides.
- Controllers stay thin: validate (form request), authorize (policy), call one action or model method, return a view or redirect. Logic that a controller, a job and a command all need goes in a class under `app/Actions/` with one public method.
- Every PHP file starts with `declare(strict_types=1)` (Pint adds it). New classes are `final` unless something extends them.
- Read the signed-in worker with `Controller::currentUser($request)`, which returns a `User` or throws. `$request->user()` is nullable and fails static analysis.
- Read request input with typed accessors (`$request->string('x')->toString()`, `->integer()`, `->boolean()`), never magic properties.
- Enums for every closed set (trade, quote status, payment status, method, kind), backed by strings, cast in the model.
- Public identifiers are ULIDs or random tokens, never auto-increment ids. Route-model binding for public pages binds by token and answers 404.

## Data

- PostgreSQL in Docker and CI; SQLite only for running tests on a machine without Docker. Do not write SQL that only one of them accepts without a test that runs on PostgreSQL.
- Money columns are `bigInteger` centavos. Percentages are integers. No `decimal` or `float` columns for money.
- State changes that must happen once (a payment becoming paid, a quote advancing) run in a transaction with `lockForUpdate()` and re-check the state inside the lock. Add a unique index for the invariant as well.
- `quote_events` is append-only: no updates, no deletes.
- Timestamps are stored in UTC. Show them in `America/Mexico_City`.

## Queues, cache and scheduler

- Redis holds the cache, locks, sessions and queues. Listeners that call Pey or send mail implement `ShouldQueue` and are idempotent: a job can run twice.
- Jobs and events carry ids only, never models with secrets and never a credential.
- Redis runs with `noeviction`: idempotency records and webhook ids must not be dropped.

## Quality gates

- `make check` (or `composer check`) must pass before a commit: Pint, Larastan level 9, Pest.
- Fix static analysis errors at the cause. No baseline, no `ignoreErrors`, no `@phpstan-ignore`, no `assert()` or inline `@var` to override an inferred type. CI refuses them.
- User-facing strings go through `__()` with a Spanish line in `lang/es_MX.json`, or are written in Spanish directly in a Blade view. Validation attribute names go in `lang/es_MX/validation.php` (`attributes`), lowercase with their article ("el teléfono").
